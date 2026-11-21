package wa

import (
	"testing"

	waStore "go.mau.fi/whatsmeow/store"
	"go.mau.fi/whatsmeow/types"
)

func mustJID(t *testing.T, s string) types.JID {
	t.Helper()
	j, err := types.ParseJID(s)
	if err != nil {
		t.Fatalf("parse jid %q: %v", s, err)
	}
	return j
}

func deviceWith(t *testing.T, jid string) *waStore.Device {
	t.Helper()
	j := mustJID(t, jid)
	return &waStore.Device{ID: &j}
}

// TestPickDeviceForJIDIgnoresLinkedDeviceNumber guards a bug that made the app
// ask for a new QR scan on every restart: whatsmeow stores a session under the
// full address, which carries the linked-device number, while the dashboard
// stores the plain phone number for readability. An exact lookup never matched.
func TestPickDeviceForJIDIgnoresLinkedDeviceNumber(t *testing.T) {
	stored := []*waStore.Device{
		deviceWith(t, "6281111111111:3@s.whatsapp.net"),
		deviceWith(t, "6285117783721:17@s.whatsapp.net"),
	}

	got := pickDeviceForJID(stored, mustJID(t, "6285117783721@s.whatsapp.net"))
	if got == nil {
		t.Fatal("sesi tersimpan tidak ditemukan dari nomor telepon saja")
	}
	if got.ID.String() != "6285117783721:17@s.whatsapp.net" {
		t.Fatalf("sesi yang terpilih salah: %s", got.ID.String())
	}
}

func TestPickDeviceForJIDPrefersNewestPairing(t *testing.T) {
	// A number paired twice leaves two sessions; the later one is the one
	// WhatsApp accepted most recently.
	stored := []*waStore.Device{
		deviceWith(t, "6285117783721:17@s.whatsapp.net"),
		deviceWith(t, "6285117783721:18@s.whatsapp.net"),
	}
	got := pickDeviceForJID(stored, mustJID(t, "6285117783721@s.whatsapp.net"))
	if got == nil || got.ID.String() != "6285117783721:18@s.whatsapp.net" {
		t.Fatalf("pemasangan terbaru tidak dipilih: %v", got)
	}
}

func TestPickDeviceForJIDRejectsOtherNumbers(t *testing.T) {
	stored := []*waStore.Device{
		deviceWith(t, "6281111111111:3@s.whatsapp.net"),
		nil,
		{ID: nil},
	}
	if got := pickDeviceForJID(stored, mustJID(t, "6285117783721@s.whatsapp.net")); got != nil {
		t.Fatalf("nomor lain ikut terpilih: %s", got.ID.String())
	}
	if got := pickDeviceForJID(nil, mustJID(t, "6285117783721@s.whatsapp.net")); got != nil {
		t.Fatal("daftar kosong seharusnya tidak menghasilkan sesi")
	}
}
