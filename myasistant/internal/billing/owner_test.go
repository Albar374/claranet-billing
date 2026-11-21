package billing

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"strings"
	"testing"
)

// Katalog owner diminta dengan X-Peran: owner, dan hanya alat owner yang
// lolos — termasuk bila billing (keliru) ikut menawarkan alat lain.
func TestOwnerToolsMemintaPeranOwnerDanMenyaring(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/integrasi/tools" {
			t.Errorf("path = %q", r.URL.Path)
		}
		if got := r.Header.Get("X-Peran"); got != RoleOwner {
			t.Errorf("X-Peran = %q, mau owner", got)
		}
		w.Header().Set("Content-Type", "application/json")
		_, _ = io.WriteString(w, `{"tools":[
			{"type":"function","function":{"name":"ringkasan_bisnis","description":"Ringkasan","parameters":{"type":"object","properties":{"periode":{"type":"string"}}}}},
			{"type":"function","function":{"name":"tunggakan_teratas","description":"Tunggakan","parameters":{"type":"object"}}},
			{"type":"function","function":{"name":"kondisi_jaringan","description":"Jaringan","parameters":{"type":"object"}}},
			{"type":"function","function":{"name":"analitik_bisnis","description":"Analitik","parameters":{"type":"object"}}},
			{"type":"function","function":{"name":"buat_tiket","description":"Tulis","parameters":{"type":"object"}}},
			{"type":"function","function":{"name":"search_customers","description":"Cari","parameters":{"type":"object"}}}
		]}`)
	})
	tools, err := c.OwnerTools(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	got := map[string]bool{}
	for _, tl := range tools {
		got[tl.Function.Name] = true
	}
	for _, want := range OwnerToolNames() {
		if !got[want] {
			t.Errorf("alat owner %q tidak lolos", want)
		}
	}
	for _, bad := range []string{"buat_tiket", "search_customers"} {
		if got[bad] {
			t.Errorf("alat %q lolos ke owner", bad)
		}
	}
}

// Saklar owner di billing mati: katalognya [] dan itu bukan galat.
func TestOwnerToolsKatalogKosong(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `[]`)
	})
	tools, err := c.OwnerTools(context.Background())
	if err != nil || len(tools) != 0 {
		t.Fatalf("tools=%v err=%v", tools, err)
	}
}

// ExecuteOwner membawa X-Peran: owner dan X-Pengirim, membuka amplop hasil,
// dan menolak nama di luar daftar owner tanpa menyentuh jaringan.
func TestExecuteOwner(t *testing.T) {
	calls := 0
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		calls++
		if r.Header.Get("X-Peran") != RoleOwner {
			t.Errorf("X-Peran = %q", r.Header.Get("X-Peran"))
		}
		if r.Header.Get("X-Pengirim") != "628555000" {
			t.Errorf("X-Pengirim = %q", r.Header.Get("X-Pengirim"))
		}
		var body struct {
			Name      string          `json:"name"`
			Arguments json.RawMessage `json:"arguments"`
		}
		raw, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(raw, &body)
		if body.Name != "ringkasan_bisnis" || !strings.Contains(string(body.Arguments), "kemarin") {
			t.Errorf("payload = %s", raw)
		}
		_, _ = io.WriteString(w, `{"ok":true,"name":"ringkasan_bisnis","company":null,"customer_id":null,"result":{"periode":"kemarin","total":{"pembayaran_masuk":{"nominal":1500000,"jumlah":3}}}}`)
	})
	out, err := c.ExecuteOwner(context.Background(), "0855-5000", "ringkasan_bisnis", json.RawMessage(`{"periode":"kemarin"}`))
	if err != nil {
		t.Fatal(err)
	}
	if !strings.HasPrefix(string(out), `{"periode":"kemarin"`) {
		t.Errorf("amplop tidak dibuka: %s", out)
	}

	for _, bad := range []string{"get_customer", "buat_tiket", "cek_pelanggan", "run_sql"} {
		if _, err := c.ExecuteOwner(context.Background(), "628555000", bad, nil); err == nil {
			t.Errorf("alat %q dijalankan sebagai owner", bad)
		}
	}
	if calls != 1 {
		t.Errorf("billing dipanggil %d kali, mau 1", calls)
	}
}

// Alat owner tidak bisa jalan lewat jalur pelanggan, petugas, atau
// supervisor, dan nilai peran rusak tidak pernah menjadi owner.
func TestOwnerToolTidakBocorKePeranLain(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		t.Errorf("billing tidak boleh dipanggil: %s", r.URL.Path)
	})
	ctx := context.Background()
	for _, name := range OwnerToolNames() {
		if _, err := c.Execute(ctx, "628111222", name, nil); err == nil {
			t.Errorf("%s lolos lewat jalur pelanggan", name)
		}
		if _, err := c.ExecuteSupervisor(ctx, "628111222", name, nil); err == nil {
			t.Errorf("%s lolos lewat jalur supervisor", name)
		}
		if _, err := c.ExecuteStaff(ctx, "628111222", RoleAdminStaf, name, nil); err == nil {
			t.Errorf("%s lolos lewat jalur admin", name)
		}
	}
	if NormalizeStaffRole("owner") == RoleOwner {
		t.Error("peran petugas \"owner\" dinormalkan menjadi owner")
	}
}
