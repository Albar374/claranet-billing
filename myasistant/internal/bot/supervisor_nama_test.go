package bot

import (
	"context"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// Nama dan ID pelanggan di pesan supervisor mengikuti aturan yang sama persis
// dengan daftar Tindak Lanjut. Yang paling mudah salah adalah masa berlaku:
// tautan yang verifikasinya sudah lewat tidak lagi menjamin namanya, dan
// memakainya berarti supervisor membaca identitas yang sudah tidak dipercaya
// sistem mana pun.
func TestNamaPelangganIkutAturanTindakLanjut(t *testing.T) {
	model := &stubModel{}
	eng, _, _, _ := toolFixture(t, model, &billingStub{})
	ctx := context.Background()
	lalu := time.Now().Add(-1 * time.Hour)
	nanti := time.Now().Add(1 * time.Hour)

	simpan := func(phone, nama, id string, exp *time.Time) {
		t.Helper()
		if err := eng.db.UpsertCustomerLink(ctx, &store.CustomerLink{
			Phone: phone, Name: nama, CustomerID: id, Verifikasi: "nomor_hp", ExpiresAt: exp,
		}); err != nil {
			t.Fatalf("UpsertCustomerLink: %v", err)
		}
	}

	// 1. Nomor tanpa tautan sama sekali.
	if n, id := eng.pelangganTerdaftar(ctx, "628000000001"); n != "" || id != "" {
		t.Errorf("nomor tanpa tautan = %q/%q, mau kosong", n, id)
	}

	// 2. Tautan tanpa kedaluwarsa, yaitu nomor yang memang terdaftar di akun.
	simpan("628000000002", "Budi Santoso", "PLG-007", nil)
	if n, id := eng.pelangganTerdaftar(ctx, "628000000002"); n != "Budi Santoso" || id != "PLG-007" {
		t.Errorf("tautan tetap = %q/%q", n, id)
	}

	// 3. Tautan yang masih berlaku.
	simpan("628000000003", "Sari Dewi", "PLG-100", &nanti)
	if n, id := eng.pelangganTerdaftar(ctx, "628000000003"); n != "Sari Dewi" || id != "PLG-100" {
		t.Errorf("tautan berlaku = %q/%q", n, id)
	}

	// 4. Tautan yang sudah lewat masa berlakunya: diperlakukan seperti tidak ada.
	simpan("628000000004", "Nama Lama", "PLG-999", &lalu)
	if n, id := eng.pelangganTerdaftar(ctx, "628000000004"); n != "" || id != "" {
		t.Errorf("tautan kedaluwarsa masih dipakai = %q/%q", n, id)
	}

	// 5. Nomor kosong tidak menyentuh database sama sekali.
	if n, id := eng.pelangganTerdaftar(ctx, "   "); n != "" || id != "" {
		t.Errorf("nomor kosong = %q/%q", n, id)
	}
}
