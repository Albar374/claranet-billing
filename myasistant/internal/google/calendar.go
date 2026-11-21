package google

import (
	"context"
	"errors"
	"fmt"
	"net/url"
	"strconv"
	"strings"
	"time"
)

// Kalender dipakai untuk satu hal: jadwal kunjungan teknisi.
//
// Yang bisa dilakukan hanya MEMBACA dan MENAMBAH. Tidak ada mengubah dan
// tidak ada menghapus, dan itu bukan karena belum sempat: satu kalimat yang
// salah paham di WhatsApp tidak boleh bisa menghapus jadwal kunjungan yang
// sudah disepakati dengan pelanggan. Membatalkan dilakukan dari Google
// Calendar, tempat orangnya melihat apa yang dibatalkan sebelum menekan.

// EventMax membatasi jumlah acara yang dibaca sekali jalan. Petugas yang
// membaca WhatsApp tidak bisa menindaklanjuti lima puluh baris.
const EventMax = 20

// Event adalah satu acara kalender, disederhanakan sampai yang dipakai saja.
type Event struct {
	ID            string    `json:"id"`
	Judul         string    `json:"judul"`
	Mulai         time.Time `json:"mulai"`
	Selesai       time.Time `json:"selesai"`
	Lokasi        string    `json:"lokasi,omitempty"`
	Keterangan    string    `json:"keterangan,omitempty"`
	Tautan        string    `json:"tautan,omitempty"`
	SeharianPenuh bool      `json:"seharian_penuh,omitempty"`
}

// ListEvents membaca acara dalam satu rentang waktu, terurut.
//
// q disaring oleh Google di judul, keterangan, dan lokasi sekaligus, jadi
// "PLG-007" menemukan kunjungan ke pelanggan itu di mana pun nomornya ditulis.
func (c *Client) ListEvents(ctx context.Context, calendarID string, from, to time.Time, q string, max int) ([]Event, error) {
	if strings.TrimSpace(calendarID) == "" {
		return nil, errors.New("google: id kalender belum diisi")
	}
	if max <= 0 || max > EventMax {
		max = EventMax
	}
	v := url.Values{
		"timeMin":      {from.Format(time.RFC3339)},
		"timeMax":      {to.Format(time.RFC3339)},
		"singleEvents": {"true"},
		"orderBy":      {"startTime"},
		"maxResults":   {strconv.Itoa(max)},
	}
	if s := strings.TrimSpace(q); s != "" {
		v.Set("q", s)
	}
	endpoint := c.CalendarBase + "/calendars/" + url.PathEscape(strings.TrimSpace(calendarID)) +
		"/events?" + v.Encode()

	var out struct {
		Items []struct {
			ID          string `json:"id"`
			Summary     string `json:"summary"`
			Description string `json:"description"`
			Location    string `json:"location"`
			HTMLLink    string `json:"htmlLink"`
			Status      string `json:"status"`
			Start       struct {
				DateTime string `json:"dateTime"`
				Date     string `json:"date"`
			} `json:"start"`
			End struct {
				DateTime string `json:"dateTime"`
				Date     string `json:"date"`
			} `json:"end"`
		} `json:"items"`
	}
	if err := c.do(ctx, "GET", endpoint, nil, &out); err != nil {
		return nil, err
	}
	events := make([]Event, 0, len(out.Items))
	for _, it := range out.Items {
		// Acara yang dibatalkan tetap dikirim Google pada beberapa kueri.
		// Menampilkannya sebagai jadwal yang berlaku akan mengirim teknisi
		// ke kunjungan yang sudah dibatalkan.
		if strings.EqualFold(it.Status, "cancelled") {
			continue
		}
		mulai, penuhA := waktuAcara(it.Start.DateTime, it.Start.Date)
		selesai, _ := waktuAcara(it.End.DateTime, it.End.Date)
		events = append(events, Event{
			ID: it.ID, Judul: strings.TrimSpace(it.Summary),
			Mulai: mulai, Selesai: selesai,
			Lokasi: strings.TrimSpace(it.Location), Keterangan: strings.TrimSpace(it.Description),
			Tautan: it.HTMLLink, SeharianPenuh: penuhA,
		})
	}
	return events, nil
}

// waktuAcara membaca waktu acara, yang bisa berupa jam atau tanggal saja.
func waktuAcara(dateTime, date string) (time.Time, bool) {
	if s := strings.TrimSpace(dateTime); s != "" {
		if t, err := time.Parse(time.RFC3339, s); err == nil {
			return t, false
		}
	}
	if s := strings.TrimSpace(date); s != "" {
		if t, err := time.Parse("2006-01-02", s); err == nil {
			return t, true
		}
	}
	return time.Time{}, false
}

// BuatEvent membuat satu acara baru dan mengembalikan bentuk jadinya.
func (c *Client) BuatEvent(ctx context.Context, calendarID string, ev Event, zona *time.Location) (*Event, error) {
	if strings.TrimSpace(calendarID) == "" {
		return nil, errors.New("google: id kalender belum diisi")
	}
	if strings.TrimSpace(ev.Judul) == "" {
		return nil, errors.New("google: judul acara masih kosong")
	}
	if ev.Mulai.IsZero() {
		return nil, errors.New("google: waktu mulai acara belum diisi")
	}
	if ev.Selesai.IsZero() || !ev.Selesai.After(ev.Mulai) {
		// Kunjungan tanpa jam selesai adalah hal yang wajar diucapkan
		// ("besok jam 9"), jadi ditutup sendiri satu jam kemudian daripada
		// ditolak dan memaksa supervisor mengulang kalimatnya.
		ev.Selesai = ev.Mulai.Add(time.Hour)
	}
	if zona == nil {
		zona = time.Local
	}
	body := map[string]any{
		"summary":     ev.Judul,
		"description": ev.Keterangan,
		"location":    ev.Lokasi,
		"start":       map[string]string{"dateTime": ev.Mulai.In(zona).Format(time.RFC3339), "timeZone": zona.String()},
		"end":         map[string]string{"dateTime": ev.Selesai.In(zona).Format(time.RFC3339), "timeZone": zona.String()},
	}
	endpoint := c.CalendarBase + "/calendars/" + url.PathEscape(strings.TrimSpace(calendarID)) + "/events"

	var out struct {
		ID       string `json:"id"`
		HTMLLink string `json:"htmlLink"`
		Summary  string `json:"summary"`
		Start    struct {
			DateTime string `json:"dateTime"`
		} `json:"start"`
		End struct {
			DateTime string `json:"dateTime"`
		} `json:"end"`
	}
	if err := c.do(ctx, "POST", endpoint, body, &out); err != nil {
		return nil, err
	}
	jadi := Event{ID: out.ID, Judul: out.Summary, Tautan: out.HTMLLink,
		Lokasi: ev.Lokasi, Keterangan: ev.Keterangan}
	jadi.Mulai, _ = waktuAcara(out.Start.DateTime, "")
	jadi.Selesai, _ = waktuAcara(out.End.DateTime, "")
	// Google biasanya memantulkan waktunya kembali; kalau tidak, yang kita
	// kirim tetap benar dan lebih baik daripada waktu kosong.
	if jadi.Mulai.IsZero() {
		jadi.Mulai, jadi.Selesai = ev.Mulai, ev.Selesai
	}
	if strings.TrimSpace(jadi.Judul) == "" {
		jadi.Judul = ev.Judul
	}
	return &jadi, nil
}

// PeriksaKalender memastikan kalendernya ada dan sudah di-share ke service
// account. Dipakai tombol tes di halaman pengaturan, supaya pemilik tahu
// sambungannya benar SEBELUM ada supervisor yang mengandalkannya.
func (c *Client) PeriksaKalender(ctx context.Context, calendarID string) (string, error) {
	if strings.TrimSpace(calendarID) == "" {
		return "", errors.New("google: id kalender belum diisi")
	}
	var out struct {
		Summary  string `json:"summary"`
		TimeZone string `json:"timeZone"`
	}
	endpoint := c.CalendarBase + "/calendars/" + url.PathEscape(strings.TrimSpace(calendarID))
	if err := c.do(ctx, "GET", endpoint, nil, &out); err != nil {
		if Ditolak(err) {
			return "", fmt.Errorf("kalender tidak terbaca. Bagikan kalender itu ke %s dengan izin \"Membuat perubahan pada acara\"", c.creds.Email())
		}
		return "", err
	}
	nama := strings.TrimSpace(out.Summary)
	if nama == "" {
		nama = strings.TrimSpace(calendarID)
	}
	return nama, nil
}
