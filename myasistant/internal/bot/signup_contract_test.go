package bot

import (
	"context"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/ai"
)

func alatBernama(names ...string) []ai.Tool {
	out := make([]ai.Tool, 0, len(names))
	for _, n := range names {
		out = append(out, ai.Tool{Type: "function", Function: ai.ToolFunction{Name: n}})
	}
	return out
}

func namaDari(tools []ai.Tool) map[string]bool {
	out := map[string]bool{}
	for _, t := range tools {
		out[t.Function.Name] = true
	}
	return out
}

// Nomor yang belum pelanggan mendapat alat pendaftaran (itulah gunanya), tapi
// tetap tidak mendapat alat data pelanggan — termasuk kontrak.
func TestCalonPelangganDitawariAlatPendaftaranBukanKontrak(t *testing.T) {
	all := alatBernama("get_customer", "tagihan_saya", "kontrak_saya", "list_packages", "link_pendaftaran", "status_pendaftaran")

	asing := namaDari(offeredTools(all, false, false, false))
	for _, want := range []string{"list_packages", "link_pendaftaran", "status_pendaftaran", verifyToolName} {
		if !asing[want] {
			t.Errorf("nomor belum terdaftar tidak ditawari %q", want)
		}
	}
	for _, no := range []string{"get_customer", "tagihan_saya", "kontrak_saya"} {
		if asing[no] {
			t.Errorf("nomor belum terdaftar ditawari alat data pelanggan %q", no)
		}
	}

	kenal := namaDari(offeredTools(all, true, false, false))
	for _, want := range []string{"kontrak_saya", "link_pendaftaran", "status_pendaftaran"} {
		if !kenal[want] {
			t.Errorf("pelanggan terverifikasi tidak ditawari %q", want)
		}
	}

	if grup := offeredTools(all, false, true, false); len(grup) != 0 {
		t.Errorf("grup ditawari %d alat", len(grup))
	}
}

// Panduan di prompt mengikuti alat yang benar-benar ditawarkan billing: tanpa
// fitur pendaftaran/kontrak, bot tidak menjanjikan link yang tidak bisa ia ambil.
func TestPanduanPendaftaranDanKontrakMengikutiAlat(t *testing.T) {
	got := intentPrompt(alatBernama("link_pendaftaran", "status_pendaftaran", "kontrak_saya"))
	for _, want := range []string{"Pendaftaran pemasangan baru", "Status pendaftaran", "Kontrak berlangganan", "link tanda tangan"} {
		if !strings.Contains(got, want) {
			t.Errorf("panduan %q tidak ada:\n%s", want, got)
		}
	}
	tanpa := intentPrompt(alatBernama("tagihan_saya"))
	for _, no := range []string{"Pendaftaran pemasangan baru", "Kontrak berlangganan"} {
		if strings.Contains(tanpa, no) {
			t.Errorf("panduan %q muncul padahal alatnya tidak ditawarkan", no)
		}
	}
	if !strings.Contains(unknownCustomerPrompt, "CALON pelanggan") {
		t.Error("prompt nomor belum terdaftar tidak lagi membedakan calon pelanggan")
	}
}

// Ujung ke ujung: calon pelanggan meminta link, model memanggil
// link_pendaftaran, billing dipanggil di jalur pelanggan (tanpa X-Peran), dan
// linknya sampai ke WhatsApp tanpa sisa mesin.
func TestCalonPelangganMendapatLinkPendaftaran(t *testing.T) {
	const link = "https://billing.test/daftar"
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if _, adaAlat := body["tools"]; !adaAlat {
			// Panggilan latar (ringkasan, analisis) tidak ikut diuji di sini.
			return textReply("{}")
		}
		msgs, _ := body["messages"].([]any)
		if len(msgs) > 0 {
			if last, _ := msgs[len(msgs)-1].(map[string]any); last["role"] == "tool" {
				return textReply("Silakan isi formulir pendaftarannya di " + link + " ya kak. Paket mulai Rp150.000 per bulan.")
			}
		}
		return toolCallReply("d1", "link_pendaftaran", `{}`)
	}
	bill := &billingStub{
		catalog: `{"tools":[
			{"type":"function","function":{"name":"get_customer","description":"Detail","parameters":{"type":"object","properties":{"customer_id":{"type":"string"}}}}},
			{"type":"function","function":{"name":"kontrak_saya","description":"Kontrak","parameters":{"type":"object","properties":{"customer_id":{"type":"string"}}}}},
			{"type":"function","function":{"name":"link_pendaftaran","description":"Link daftar","parameters":{"type":"object","properties":{}}}},
			{"type":"function","function":{"name":"status_pendaftaran","description":"Status daftar","parameters":{"type":"object","properties":{}}}}
		]}`,
		result: `{"ok":true,"name":"link_pendaftaran","company":null,"customer_id":null,"result":{"link_pendaftaran":"` + link + `","jumlah_paket":1,"paket":[{"nama":"Home 20","harga":150000,"harga_teks":"Rp 150.000"}]}}`,
	}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "D1", "halo kak, boleh minta link formulirnya?"))
	eng.WaitBackground()

	var first map[string]any
	for i := 0; i < model.rounds(); i++ {
		if b := model.body(i); b != nil {
			if _, ok := b["tools"]; ok {
				first = b
				break
			}
		}
	}
	if first == nil {
		t.Fatal("model tidak pernah dipanggil dengan alat")
	}
	offered := toolNames(t, first)
	if !offered["link_pendaftaran"] || !offered["status_pendaftaran"] {
		t.Errorf("alat pendaftaran tidak ditawarkan ke calon pelanggan: %v", offered)
	}
	if offered["get_customer"] || offered["kontrak_saya"] {
		t.Errorf("alat data pelanggan ditawarkan ke nomor yang belum terdaftar: %v", offered)
	}

	if got := bill.calls(); len(got) != 1 || got[0] != "link_pendaftaran" {
		t.Fatalf("panggilan billing = %v", got)
	}
	if r := bill.lastRole(); r != "" {
		t.Errorf("alat calon pelanggan dikirim dengan X-Peran %q", r)
	}
	text, _ := sender.last()
	if !strings.Contains(text, link) {
		t.Errorf("link pendaftaran tidak sampai: %q", text)
	}
	if strings.Contains(text, "link_pendaftaran") {
		t.Errorf("nama alat bocor: %q", text)
	}
}
