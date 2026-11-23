package billing

import (
	"context"
	"encoding/json"
	"net/http"
	"sync/atomic"
	"testing"
)

// Alat pendaftaran dan kontrak milik jalur pelanggan; kontrak_pelanggan milik
// petugas admin/helpdesk saja. Pembagian ini yang menentukan ke jalur mana
// pengarah alat di paket bot mengirim satu nama.
func TestIzinAlatPendaftaranDanKontrak(t *testing.T) {
	for _, name := range []string{"link_pendaftaran", "status_pendaftaran", "kontrak_saya"} {
		if !AllowedTool(name) {
			t.Errorf("%q seharusnya boleh di jalur pelanggan", name)
		}
		if AnyStaffTool(name) {
			t.Errorf("%q tidak boleh terdaftar sebagai alat petugas, nanti direbut jalur petugas", name)
		}
	}
	if AllowedTool("kontrak_pelanggan") {
		t.Error("kontrak_pelanggan (kontrak pelanggan yang DISEBUT) terbuka untuk pelanggan")
	}
	for role, want := range map[string]bool{
		RoleAdminStaf: true, RoleHelpdesk: true, RoleSales: false, RoleTechnician: false,
	} {
		if got := StaffTool(role, "kontrak_pelanggan"); got != want {
			t.Errorf("StaffTool(%s, kontrak_pelanggan) = %v, mau %v", role, got, want)
		}
	}
	if OwnerTool("kontrak_pelanggan") || SupervisorTool("kontrak_pelanggan") {
		t.Error("kontrak_pelanggan ikut ke owner/supervisor")
	}
}

// Katalog pelanggan meneruskan alat baru itu; yang tidak diizinkan tetap
// dibuang, apa pun yang ditawarkan billing.
func TestToolsMeneruskanAlatPendaftaranDanKontrak(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("X-Peran") != "" {
			t.Errorf("katalog pelanggan dikirimi X-Peran %q", r.Header.Get("X-Peran"))
		}
		_, _ = w.Write([]byte(`[
			{"type":"function","function":{"name":"link_pendaftaran","description":"Link daftar","parameters":{"type":"object","properties":{},"required":[]}}},
			{"type":"function","function":{"name":"status_pendaftaran","description":"Status daftar","parameters":{"type":"object","properties":{},"required":[]}}},
			{"type":"function","function":{"name":"kontrak_saya","description":"Kontrak","parameters":{"type":"object","properties":{"customer_id":{"type":"string"}},"required":[]}}},
			{"type":"function","function":{"name":"kontrak_pelanggan","description":"Kontrak petugas","parameters":{"type":"object"}}}
		]`))
	})
	tools, err := c.Tools(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	got := map[string]bool{}
	for _, tl := range tools {
		got[tl.Function.Name] = true
	}
	for _, want := range []string{"link_pendaftaran", "status_pendaftaran", "kontrak_saya"} {
		if !got[want] {
			t.Errorf("%q hilang dari katalog pelanggan", want)
		}
	}
	if got["kontrak_pelanggan"] {
		t.Error("alat petugas lolos ke katalog pelanggan")
	}
}

// status_pendaftaran berlingkup NOMOR PENGIRIM: nomor itu harus sampai di
// X-Pengirim, tanpa X-Peran, dan jawabannya sampai ke model tanpa amplop.
func TestExecuteStatusPendaftaranMembawaPengirim(t *testing.T) {
	var sender, peran string
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		sender, peran = r.Header.Get("X-Pengirim"), r.Header.Get("X-Peran")
		_, _ = w.Write([]byte(`{"ok":true,"name":"status_pendaftaran","company":null,"customer_id":null,
			"result":{"ditemukan":true,"tahap":"Survei lokasi","link_lacak":"https://billing.test/daftar/lacak/abc"}}`))
	})
	out, err := c.Execute(context.Background(), "0812 9999 7001", "status_pendaftaran", nil)
	if err != nil {
		t.Fatal(err)
	}
	if sender != "6281299997001" {
		t.Errorf("X-Pengirim = %q, mau nomor pengirim yang dinormalkan", sender)
	}
	if peran != "" {
		t.Errorf("alat calon pelanggan dikirim dengan X-Peran %q", peran)
	}
	var got map[string]any
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if got["tahap"] != "Survei lokasi" || got["link_lacak"] != "https://billing.test/daftar/lacak/abc" {
		t.Errorf("hasil = %s", out)
	}
}

// kontrak_pelanggan lewat ExecuteStaff membawa perannya; peran yang tidak
// punya alat itu ditolak sebelum ada permintaan jaringan.
func TestExecuteKontrakPelangganPerPeran(t *testing.T) {
	var peran string
	var hits int32
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&hits, 1)
		peran = r.Header.Get("X-Peran")
		_, _ = w.Write([]byte(`{"ok":true,"result":{"ada_kontrak":true,"status":"sent","link_tanda_tangan":"https://billing.test/k/1"}}`))
	})
	args := json.RawMessage(`{"pelanggan":"PLG-001"}`)
	if _, err := c.ExecuteStaff(context.Background(), "628111", RoleAdminStaf, "kontrak_pelanggan", args); err != nil {
		t.Fatal(err)
	}
	if peran != RoleAdminStaf {
		t.Errorf("X-Peran = %q, mau %q", peran, RoleAdminStaf)
	}
	if _, err := c.ExecuteStaff(context.Background(), "628111", RoleSales, "kontrak_pelanggan", args); err == nil {
		t.Error("sales boleh memanggil kontrak_pelanggan")
	}
	if n := atomic.LoadInt32(&hits); n != 1 {
		t.Errorf("billing dihubungi %d kali, mau 1 (penolakan sales harus lokal)", n)
	}
}
