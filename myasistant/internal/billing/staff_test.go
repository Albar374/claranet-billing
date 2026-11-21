package billing

import (
	"context"
	"net/http"
	"sort"
	"strings"
	"testing"
)

// Billing mengenali satu nomor sebagai petugas dan menyebut perannya; peran
// apa pun yang aneh tetap dinormalkan, dan nama/area ikut terbawa.
func TestLookupStaffMengenaliPetugas(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/integrasi/petugas/cari" {
			t.Errorf("path = %q", r.URL.Path)
		}
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"ditemukan":true,"peran":"Helpdesk ","nama":"Rina CS","area":"Cibinong"}`))
	})
	st, err := c.LookupStaff(context.Background(), "628111222")
	if err != nil {
		t.Fatal(err)
	}
	if !st.Found {
		t.Fatal("petugas tidak dikenali")
	}
	if st.Role != RoleHelpdesk {
		t.Errorf("peran = %q, mau %q", st.Role, RoleHelpdesk)
	}
	if st.Name != "Rina CS" || st.Area != "Cibinong" {
		t.Errorf("nama/area tidak terbawa: %+v", st)
	}
}

// Nomor yang bukan petugas: billing menjawab ditemukan=false atau sebuah
// pesan error. Keduanya berarti "bukan petugas", bukan kegagalan.
func TestLookupStaffBukanPetugas(t *testing.T) {
	for _, body := range []string{`{"ditemukan":false}`, `{"error":"Nomor ini tidak terdaftar sebagai petugas."}`} {
		c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
			w.Header().Set("Content-Type", "application/json")
			_, _ = w.Write([]byte(body))
		})
		st, err := c.LookupStaff(context.Background(), "628111222")
		if err != nil {
			t.Fatalf("body %s: %v", body, err)
		}
		if st.Found {
			t.Errorf("body %s malah dianggap petugas", body)
		}
	}
}

// Endpoint belum dipasang di billing: 404 bukan kegagalan, cuma "bukan
// petugas", supaya pemanggil jatuh ke tabel lokal tanpa ribut.
func TestLookupStaff404BukanError(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusNotFound)
		_, _ = w.Write([]byte(`Not Found`))
	})
	st, err := c.LookupStaff(context.Background(), "628111222")
	if err != nil {
		t.Fatalf("404 harus diperlakukan sebagai bukan-petugas, bukan error: %v", err)
	}
	if st.Found {
		t.Error("404 malah dianggap petugas")
	}
}

// Peran yang tidak dikenal harus jatuh ke peran paling sempit, bukan paling
// luas. Satu nilai rusak di database tidak boleh berarti kenaikan hak akses.
func TestPeranTidakDikenalJatuhKeTeknisi(t *testing.T) {
	for _, bad := range []string{"", "  ", "superadmin", "root", "ADMIN ", "teknisi senior", "owner"} {
		got := NormalizeStaffRole(bad)
		if bad == "ADMIN " {
			// Hanya beda huruf besar dan spasi: itu memang admin.
			if got != RoleAdminStaf {
				t.Errorf("NormalizeStaffRole(%q) = %q, mau %q", bad, got, RoleAdminStaf)
			}
			continue
		}
		if got != RoleTechnician {
			t.Errorf("NormalizeStaffRole(%q) = %q, mau %q", bad, got, RoleTechnician)
		}
	}
	// Dan daftar alatnya ikut yang sempit.
	if StaffTool("superadmin", "stats_tickets") {
		t.Error("peran tak dikenal mendapat alat admin")
	}
}

// Sales tidak boleh menyentuh data pelanggan yang sudah berlangganan.
func TestSalesTidakBisaDataPelanggan(t *testing.T) {
	terlarang := []string{"foto_pelanggan", "lokasi_pelanggan", "status_koneksi_pelanggan",
		"cek_pelanggan", "putus_sesi_pelanggan", "stats_tickets", "mikrotik_status", "list_olts"}
	for _, name := range terlarang {
		if StaffTool(RoleSales, name) {
			t.Errorf("sales diizinkan memanggil %q", name)
		}
	}
	for _, name := range []string{"cek_coverage", "list_packages", "tiket_petugas"} {
		if !StaffTool(RoleSales, name) {
			t.Errorf("sales seharusnya boleh memanggil %q", name)
		}
	}
}

// Helpdesk menangani keluhan, tapi tidak membuka foto lapangan pelanggan.
func TestHelpdeskTanpaFoto(t *testing.T) {
	if StaffTool(RoleHelpdesk, "foto_pelanggan") {
		t.Error("helpdesk diizinkan membuka foto pelanggan")
	}
	for _, name := range []string{"cek_pelanggan", "status_koneksi_pelanggan", "lokasi_pelanggan", "cek_coverage", "tiket_petugas"} {
		if !StaffTool(RoleHelpdesk, name) {
			t.Errorf("helpdesk seharusnya boleh memanggil %q", name)
		}
	}
}

// Tidak ada peran petugas yang boleh menyentuh keuangan perusahaan, mencari
// pelanggan bebas, atau menulis ke perangkat. Ini batas yang diminta eksplisit,
// jadi diuji sebagai satu daftar untuk semua peran sekaligus.
func TestTidakAdaPeranYangBolehDataSensitif(t *testing.T) {
	terlarang := []string{
		"search_customers", "search_invoices", "unpaid_aging", "outstanding_summary",
		"olt_register_ont", "olt_send_cli", "run_sql", "read_code_file", "generate_chart",
		"tagihan_saya", "riwayat_pembayaran", "link_pembayaran",
	}
	for _, role := range []string{RoleTechnician, RoleHelpdesk, RoleSales, RoleAdminStaf} {
		for _, name := range terlarang {
			if StaffTool(role, name) {
				t.Errorf("peran %s diizinkan memanggil %q", role, name)
			}
			if AnyStaffTool(name) {
				t.Errorf("%q masuk daftar gabungan petugas", name)
			}
		}
	}
}

// AnyStaffTool harus menangkap setiap nama milik peran mana pun, kalau tidak
// nama petugas akan jatuh ke jalur pelanggan di pengarah alat.
func TestAnyStaffToolMenangkapSemua(t *testing.T) {
	for _, role := range []string{RoleTechnician, RoleHelpdesk, RoleSales, RoleAdminStaf} {
		for _, name := range StaffToolNames(role) {
			if !AnyStaffTool(name) {
				t.Errorf("AnyStaffTool(%q) salah untuk peran %s", name, role)
			}
		}
	}
}

// Masuk ke modem pelanggan hanya untuk peran yang benar-benar ke lapangan.
func TestHanyaPeranLapanganBolehMasukModem(t *testing.T) {
	boleh := map[string]bool{RoleTechnician: true, RoleAdminStaf: true}
	for _, role := range []string{RoleTechnician, RoleHelpdesk, RoleSales, RoleAdminStaf, "ngawur"} {
		want := boleh[NormalizeStaffRole(role)]
		if got := StaffFieldRole(role); got != want {
			t.Errorf("StaffFieldRole(%q) = %v, mau %v", role, got, want)
		}
	}
}

// Admin adalah gabungan pandangan lapangan dan jaringan, jadi setiap alat
// teknisi dan setiap alat supervisor yang kita izinkan harus ada padanya.
// Uji ini yang menangkap kalau satu alat ditambahkan ke teknisi tapi lupa di
// admin, yang akan membuat admin tiba-tiba lebih sempit dari bawahannya.
func TestAdminMencakupLapanganDanJaringan(t *testing.T) {
	for _, name := range StaffToolNames(RoleTechnician) {
		if !StaffTool(RoleAdminStaf, name) {
			t.Errorf("admin kehilangan alat teknisi %q", name)
		}
	}
	for _, name := range SupervisorToolNames() {
		// Alat tulis tidak diwariskan: gerbang billing hanya mengenalinya
		// untuk peran supervisor, dan menawarkannya ke admin hanya berarti
		// menawarkan alat yang pasti ditolak di seberang.
		if SupervisorWriteTool(name) {
			if StaffTool(RoleAdminStaf, name) {
				t.Errorf("alat tulis %q ikut ke peran admin", name)
			}
			continue
		}
		if !StaffTool(RoleAdminStaf, name) {
			t.Errorf("admin kehilangan alat jaringan %q", name)
		}
	}
	// Dan daftar alat tulis itu sendiri harus memang ada di daftar supervisor;
	// nama yang salah tulis di sana akan melemahkan uji di atas tanpa suara.
	for name := range supervisorWriteTools {
		if !SupervisorTool(name) {
			t.Errorf("alat tulis %q tidak ada di daftar supervisor", name)
		}
	}
}

// Daftar nama harus urut dan tanpa duplikat, karena dipakai apa adanya di
// halaman pengaturan dan di prompt.
func TestStaffToolNamesUrut(t *testing.T) {
	for _, role := range []string{RoleTechnician, RoleHelpdesk, RoleSales, RoleAdminStaf} {
		got := StaffToolNames(role)
		if !sort.StringsAreSorted(got) {
			t.Errorf("peran %s: daftar tidak urut: %v", role, got)
		}
		seen := map[string]bool{}
		for _, n := range got {
			if seen[n] {
				t.Errorf("peran %s: nama ganda %q", role, n)
			}
			seen[n] = true
			if strings.TrimSpace(n) != n {
				t.Errorf("peran %s: nama ada spasi: %q", role, n)
			}
		}
	}
}
