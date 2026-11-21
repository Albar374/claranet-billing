package google

import (
	"context"
	"errors"
	"fmt"
	"net/url"
	"strconv"
	"strings"
)

// Spreadsheet dipakai sebagai buku catatan: satu baris per kejadian, dan
// pembacaan baris-baris terakhir.
//
// Sama dengan kalender, yang bisa dilakukan hanya MEMBACA dan MENAMBAH.
// Append tidak pernah menimpa apa pun — Google menaruh barisnya setelah baris
// terakhir yang terisi. Tidak ada update sel dan tidak ada hapus baris, karena
// sel yang tertimpa karena satu kalimat yang salah paham tidak bisa
// dikembalikan dari WhatsApp, sementara baris yang terlanjur ditambahkan
// hanya perlu dihapus sekali di Google Sheets.

const (
	// RowMax membatasi jumlah baris yang dibaca sekali jalan.
	RowMax = 30

	// ColMax membatasi lebar satu baris yang ditulis. Model yang salah paham
	// bisa menyusun ratusan kolom, dan spreadsheet yang melebar seperti itu
	// tidak bisa dirapikan lagi dengan nyaman.
	ColMax = 20

	// CellMax membatasi panjang satu sel.
	CellMax = 500
)

// Baris adalah satu baris spreadsheet.
type Baris []string

// TambahBaris menambahkan satu baris di bawah data yang sudah ada.
//
// rentang adalah nama tab (mis. "Log") atau rentang A1 (mis. "Log!A:E").
// Google sendiri yang mencari baris kosong pertama, jadi dua penulisan yang
// datang bersamaan tidak saling menimpa.
func (c *Client) TambahBaris(ctx context.Context, sheetID, rentang string, baris Baris) (string, error) {
	if strings.TrimSpace(sheetID) == "" {
		return "", errors.New("google: id spreadsheet belum diisi")
	}
	if len(baris) == 0 {
		return "", errors.New("google: barisnya kosong")
	}
	if len(baris) > ColMax {
		return "", fmt.Errorf("google: satu baris paling banyak %d kolom", ColMax)
	}
	isi := make([]any, 0, len(baris))
	for _, sel := range baris {
		isi = append(isi, potong(sel, CellMax))
	}
	r := strings.TrimSpace(rentang)
	if r == "" {
		r = "Sheet1"
	}
	// valueInputOption RAW, bukan USER_ENTERED: USER_ENTERED membuat Google
	// menafsirkan isi sel, dan teks yang diawali "=" akan berubah menjadi
	// rumus. Isi yang datang dari percakapan tidak boleh bisa menanam rumus
	// di spreadsheet orang.
	endpoint := c.SheetsBase + "/spreadsheets/" + url.PathEscape(strings.TrimSpace(sheetID)) +
		"/values/" + url.PathEscape(r) + ":append?valueInputOption=RAW&insertDataOption=INSERT_ROWS"

	var out struct {
		Updates struct {
			UpdatedRange string `json:"updatedRange"`
			UpdatedRows  int    `json:"updatedRows"`
		} `json:"updates"`
	}
	body := map[string]any{"values": [][]any{isi}}
	if err := c.do(ctx, "POST", endpoint, body, &out); err != nil {
		return "", err
	}
	if out.Updates.UpdatedRows == 0 {
		return "", errors.New("google: barisnya tidak tercatat")
	}
	return out.Updates.UpdatedRange, nil
}

// BacaBaris membaca sampai `max` baris TERAKHIR dari satu tab.
//
// Yang diminta orang hampir selalu "yang terbaru", sementara Sheets
// mengembalikan dari atas. Jadi seluruh rentang dibaca lalu diambil ekornya —
// satu panggilan, dan tetap benar untuk sheet yang barisnya bertambah terus.
func (c *Client) BacaBaris(ctx context.Context, sheetID, rentang string, max int) ([]Baris, error) {
	if strings.TrimSpace(sheetID) == "" {
		return nil, errors.New("google: id spreadsheet belum diisi")
	}
	if max <= 0 || max > RowMax {
		max = RowMax
	}
	r := strings.TrimSpace(rentang)
	if r == "" {
		r = "Sheet1"
	}
	endpoint := c.SheetsBase + "/spreadsheets/" + url.PathEscape(strings.TrimSpace(sheetID)) +
		"/values/" + url.PathEscape(r) + "?majorDimension=ROWS"

	var out struct {
		Values [][]any `json:"values"`
	}
	if err := c.do(ctx, "GET", endpoint, nil, &out); err != nil {
		return nil, err
	}
	semua := make([]Baris, 0, len(out.Values))
	for _, row := range out.Values {
		b := make(Baris, 0, len(row))
		for i, sel := range row {
			if i >= ColMax {
				break
			}
			b = append(b, potong(selTeks(sel), CellMax))
		}
		semua = append(semua, b)
	}
	if len(semua) > max {
		semua = semua[len(semua)-max:]
	}
	return semua, nil
}

// selTeks mengubah satu sel menjadi teks. Sheets mengembalikan angka sebagai
// float64, dan 7 yang tercetak "7" jauh lebih berguna daripada "7.000000".
func selTeks(v any) string {
	switch t := v.(type) {
	case string:
		return t
	case float64:
		if t == float64(int64(t)) {
			return strconv.FormatInt(int64(t), 10)
		}
		return strconv.FormatFloat(t, 'f', -1, 64)
	case bool:
		return strconv.FormatBool(t)
	case nil:
		return ""
	}
	return fmt.Sprint(v)
}

// PeriksaSheet memastikan spreadsheet-nya ada dan sudah di-share, lalu
// mengembalikan judul dan nama tab-nya supaya pemilik bisa memastikan ia
// menunjuk berkas yang benar.
func (c *Client) PeriksaSheet(ctx context.Context, sheetID string) (string, []string, error) {
	if strings.TrimSpace(sheetID) == "" {
		return "", nil, errors.New("google: id spreadsheet belum diisi")
	}
	var out struct {
		Properties struct {
			Title string `json:"title"`
		} `json:"properties"`
		Sheets []struct {
			Properties struct {
				Title string `json:"title"`
			} `json:"properties"`
		} `json:"sheets"`
	}
	endpoint := c.SheetsBase + "/spreadsheets/" + url.PathEscape(strings.TrimSpace(sheetID)) +
		"?fields=properties.title,sheets.properties.title"
	if err := c.do(ctx, "GET", endpoint, nil, &out); err != nil {
		if Ditolak(err) {
			return "", nil, fmt.Errorf("spreadsheet tidak terbaca. Bagikan berkas itu ke %s sebagai Editor", c.creds.Email())
		}
		return "", nil, err
	}
	var tab []string
	for _, s := range out.Sheets {
		if t := strings.TrimSpace(s.Properties.Title); t != "" {
			tab = append(tab, t)
		}
	}
	return strings.TrimSpace(out.Properties.Title), tab, nil
}
