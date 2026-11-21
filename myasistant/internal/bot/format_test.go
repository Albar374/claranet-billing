package bot

import (
	"context"
	"strings"
	"testing"
)

func TestPlainWhatsAppRemovesMarkdown(t *testing.T) {
	cases := []struct {
		name, in, want string
	}{
		{"bold", "Pastikan lampu **PON/Internet** menyala.", "Pastikan lampu PON/Internet menyala."},
		{"bold heading line", "1. **Restart modem:** Matikan 30 detik.", "1. Restart modem: Matikan 30 detik."},
		{"italic", "Mohon *ditunggu* ya.", "Mohon ditunggu ya."},
		{"triple", "Ini ***sangat*** penting.", "Ini sangat penting."},
		{"unclosed", "Tagihan **Rp150.000 belum lunas.", "Tagihan Rp150.000 belum lunas."},
		{"heading", "### Langkah awal\nRestart modem.", "Langkah awal\nRestart modem."},
		{"bullet star", "* Cek lampu\n* Cek kabel", "- Cek lampu\n- Cek kabel"},
		{"underscore bold", "Status __aktif__ ya.", "Status aktif ya."},
		{"strike", "Harga ~~200rb~~ 150rb.", "Harga 200rb 150rb."},
		{"inline code", "Ketik `12345` di aplikasi.", "Ketik 12345 di aplikasi."},
		{"blockquote", "> Catatan dari tim\nSudah dijadwalkan.", "Catatan dari tim\nSudah dijadwalkan."},
		{"horizontal rule", "Terima kasih.\n---\nSalam.", "Terima kasih.\n\nSalam."},
		{"empty", "   ", ""},
		{"nothing to do", "Halo kak, ada yang bisa dibantu?", "Halo kak, ada yang bisa dibantu?"},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			if got := plainWhatsApp(tc.in); got != tc.want {
				t.Errorf("plainWhatsApp(%q) = %q, want %q", tc.in, got, tc.want)
			}
		})
	}
}

func TestPlainWhatsAppKeepsLinksIntact(t *testing.T) {
	cases := []struct{ in, want string }{
		{"Bayar di sini: https://billing.test/inv/Ab12/pay",
			"Bayar di sini: https://billing.test/inv/Ab12/pay"},
		{"Silakan [bayar di sini](https://billing.test/inv/Ab12/pay).",
			"Silakan bayar di sini: https://billing.test/inv/Ab12/pay."},
		{"[https://billing.test/x](https://billing.test/x)", "https://billing.test/x"},
		{"Tautan: [](https://billing.test/x)", "Tautan: https://billing.test/x"},
		{"**[Bayar sekarang](https://billing.test/pay)**", "Bayar sekarang: https://billing.test/pay"},
	}
	for _, tc := range cases {
		if got := plainWhatsApp(tc.in); got != tc.want {
			t.Errorf("plainWhatsApp(%q) = %q, want %q", tc.in, got, tc.want)
		}
	}
}

// The message the customer actually received, asterisks and all.
func TestPlainWhatsAppOnTheRealComplaint(t *testing.T) {
	in := `Halo kak, mohon maaf banget ya atas ketidaknyamanannya.

Untuk langkah awal penanganan dari sisi perangkat, boleh dicoba langkah-langkah ini dulu kak:

1. **Restart modem/router:** Matikan modem selama sekitar 30 detik sampai 1 menit, lalu nyalakan kembali.
2. **Cek lampu indikator modem:** Pastikan lampu indikator **PON/Internet** menyala hijau normal dan lampu **LOS** tidak menyala merah/berkedip.
3. **Cek penggunaan perangkat:** Pastikan tidak ada perangkat lain yang sedang melakukan unduhan besar.

Mohon maaf saat ini data status layanan kakaknya belum bisa kami buka langsung dari sistem.`

	got := plainWhatsApp(in)
	if strings.Contains(got, "*") {
		t.Errorf("an asterisk still reached the customer:\n%s", got)
	}
	// Nothing may be lost along with the formatting.
	for _, keep := range []string{"Restart modem/router:", "PON/Internet", "LOS", "30 detik", "1.", "2.", "3.",
		"data status layanan kakaknya belum bisa kami buka"} {
		if !strings.Contains(got, keep) {
			t.Errorf("formatting cleanup ate %q:\n%s", keep, got)
		}
	}
	if strings.Count(got, "\n\n") < 2 {
		t.Errorf("paragraph breaks were lost:\n%s", got)
	}
}

// The formatter has to be wired into the send path, not merely exist. This is
// the whole pipeline: a model that writes markdown, and a customer who must
// not see it.
func TestSentReplyNeverCarriesMarkdown(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return textReply("Halo kak, mohon maaf ya.\n\n" +
			"1. **Restart modem:** matikan 30 detik.\n" +
			"2. Cek lampu **PON** dan **LOS**.\n\n" +
			"Link bayar: [klik di sini](https://billing.test/inv/Ab12/pay)")
	}}
	eng, sender, dev, chat := toolFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "F1", "internet saya mati"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	text, _ := sender.last()
	if strings.Contains(text, "*") {
		t.Errorf("markdown reached the customer: %q", text)
	}
	for _, keep := range []string{"Restart modem:", "PON", "LOS", "https://billing.test/inv/Ab12/pay"} {
		if !strings.Contains(text, keep) {
			t.Errorf("cleanup lost %q: %q", keep, text)
		}
	}

	// And the model is asked not to produce it in the first place.
	system := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	if !strings.Contains(system, "tanpa markdown") {
		t.Errorf("the prompt does not ask for plain text:\n%s", system)
	}
}
