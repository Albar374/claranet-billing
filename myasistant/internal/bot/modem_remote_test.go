package bot

import (
	"context"
	"encoding/json"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

// techRemoteFixture is a registered technician, a modem profile, and a
// billing stub answering status_koneksi_pelanggan with whatever the test needs.
func techRemoteFixture(t *testing.T, model *stubModel, radius string) (*Engine, *fakeSender, *store.Device, *store.Chat) {
	t.Helper()
	bill := &billingStub{result: radius}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Andi Lapangan", Phone: "628111222", Area: "Cibinong", Enabled: true}); err != nil {
		t.Fatal(err)
	}
	if err := eng.db.CreateModemProfile(ctx, &store.ModemProfile{
		Name: "ZTE F609", Vendor: "ZTE", Username: "admin", Password: "rahasia",
		Scheme: "http", LoginPath: "/", IsDefault: true, CreatedBy: "uji"}); err != nil {
		t.Fatal(err)
	}
	return eng, sender, dev, chat
}

// toolResultOf returns the content of the tool message in a recorded request.
func toolResultOf(t *testing.T, body map[string]any, name string) map[string]any {
	t.Helper()
	if body == nil {
		t.Fatal("model tidak dipanggil lagi, jadi tidak ada hasil alat")
	}
	msgs, _ := body["messages"].([]any)
	for i := len(msgs) - 1; i >= 0; i-- {
		m, _ := msgs[i].(map[string]any)
		if m["role"] != "tool" || (name != "" && m["name"] != name) {
			continue
		}
		raw, _ := m["content"].(string)
		var out map[string]any
		if err := json.Unmarshal([]byte(raw), &out); err != nil {
			t.Fatalf("hasil alat bukan JSON: %s", raw)
		}
		return out
	}
	t.Fatalf("tidak ada hasil alat %q", name)
	return nil
}

// The precondition the owner stated: the IP has to be in RADIUS. A session
// that is offline has no address, and guessing one would mean logging into
// whatever else happens to answer at the customer's old IP.
func TestRemoteModemRefusesWhenTheSessionIsOffline(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", remoteModemToolName, `{"pelanggan":"PLG-007"}`)
		}
		return textReply("Sesi PLG-007 masih offline, jadi modemnya belum bisa diremote.")
	}}
	eng, _, dev, chat := techRemoteFixture(t, model,
		`{"pelanggan":{"customer_id":"PLG-007","name":"Budi","olt_sn":"ZTEGC8A1","ip_address":""},`+
			`"radius":{"status":"offline","bisa_dicek":true,"ip":null,"penyebab_putus":"Kabel terputus"}}`)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "R1", "remote modem PLG-007 dong"))
	eng.WaitBackground()

	got := toolResultOf(t, model.body(1), remoteModemToolName)
	msg, _ := got["error"].(string)
	if !strings.Contains(strings.ToLower(msg), "offline") {
		t.Fatalf("penolakan tidak menyebut sesi offline: %v", got)
	}
	// The reason billing gave travels with it, because that is the next thing
	// the technician acts on.
	if !strings.Contains(msg, "Kabel terputus") {
		t.Errorf("penyebab putus tidak diteruskan: %q", msg)
	}
	// And nothing was attempted against any modem.
	if _, ok := got["ip"]; ok {
		t.Errorf("tidak boleh ada alamat yang dipakai: %v", got)
	}
}

// RADIUS unreachable is not the same as offline: the address on file is then
// the only thing left, and the answer has to say that is where it came from.
func TestRemoteModemSaysWhereTheAddressCameFrom(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", remoteModemToolName, `{"pelanggan":"PLG-007"}`)
		}
		return textReply("Saya coba masuk ke modemnya.")
	}}
	eng, _, dev, chat := techRemoteFixture(t, model,
		`{"pelanggan":{"customer_id":"PLG-007","name":"Budi","olt_sn":"ZTEGC8A1","ip_address":"127.0.0.1:9"},`+
			`"radius":{"status":"tidak_diketahui","bisa_dicek":false,"ip":null,`+
			`"alasan":"server RADIUS sedang tidak bisa dihubungi dari sistem billing"}}`)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "R2", "remote modem PLG-007"))
	eng.WaitBackground()

	got := toolResultOf(t, model.body(1), remoteModemToolName)
	if got["ip"] != "127.0.0.1:9" {
		t.Fatalf("alamat yang dipakai = %v, mau IP statis di data pelanggan", got["ip"])
	}
	src, _ := got["sumber_ip"].(string)
	if !strings.Contains(src, "statis") || !strings.Contains(src, "RADIUS") {
		t.Errorf("sumber alamat harus jujur bahwa RADIUS tidak terbaca: %q", src)
	}
	// Whatever happened next (no Chrome on this machine, or a port that
	// refuses), the failure is reported rather than swallowed. The address is
	// a closed local port on purpose: an unroutable one would make every run
	// of this test wait out the whole probe budget.
	if got["login"] == true {
		t.Error("tidak mungkin login ke port yang tertutup")
	}
}

// A live session with an IP gets as far as the modem reader, carrying the
// serial so the profile for that vendor is tried first.
func TestRemoteModemUsesTheRadiusIP(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", remoteModemToolName, `{"pelanggan":"628111222"}`)
		}
		return textReply("Sudah saya coba masuk ke modemnya.")
	}}
	eng, _, dev, chat := techRemoteFixture(t, model,
		`{"pelanggan":{"customer_id":"PLG-007","name":"Budi","olt_sn":"ZTEGC8A1B2","ip_address":"10.1.1.1"},`+
			`"radius":{"status":"online","bisa_dicek":true,"ip":"127.0.0.1:9","sejak":"08:00"}}`)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "R3", "remote modemnya"))
	eng.WaitBackground()

	got := toolResultOf(t, model.body(1), remoteModemToolName)
	// The live session's address wins over the static one on file.
	if got["ip"] != "127.0.0.1:9" {
		t.Fatalf("alamat = %v, mau IP sesi RADIUS", got["ip"])
	}
	if src, _ := got["sumber_ip"].(string); !strings.Contains(src, "RADIUS") {
		t.Errorf("sumber_ip = %q", src)
	}
	if got["customer_id"] != "PLG-007" {
		t.Errorf("hasil tidak menyebut pelanggan yang dimaksud: %v", got)
	}
}

// The security property, the same one the other roles have: the tool is
// dispatched on a flag the engine set after proving who is chatting, never on
// the tool name a model happened to emit.
func TestRemoteModemRefusedOutsideTechnicianChat(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", remoteModemToolName, `{"pelanggan":"PLG-007"}`)
		}
		return textReply("Maaf, ada yang bisa dibantu?")
	}}
	bill := &billingStub{customer: knownCustomer}
	eng, _, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateModemProfile(ctx, &store.ModemProfile{Name: "ZTE F609", Vendor: "ZTE",
		Username: "admin", Password: "rahasia", Scheme: "http", LoginPath: "/", IsDefault: true}); err != nil {
		t.Fatal(err)
	}

	// An ordinary customer chat: no technician registered for this number.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "R4", "remote modem saya dong"))
	eng.WaitBackground()

	got := toolResultOf(t, model.body(1), remoteModemToolName)
	if msg, _ := got["error"].(string); !strings.Contains(msg, "teknisi terdaftar") {
		t.Fatalf("percakapan pelanggan bisa menjangkau remote modem: %v", got)
	}
}

// The tool is only offered when it could actually run: without a modem
// profile there is nothing to log in with, and promising a remote session the
// bot cannot deliver is worse than not offering it.
func TestRemoteModemToolOfferedOnlyWhenUsable(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Siap.") }}
	eng, _, dev, chat := toolFixture(t, model, &billingStub{})
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Andi", Phone: "628111222", Enabled: true}); err != nil {
		t.Fatal(err)
	}

	// No profile yet.
	if tool := eng.remoteModemTool(ctx); tool != nil {
		t.Error("alat ditawarkan padahal belum ada profil modem")
	}
	if err := eng.db.CreateModemProfile(ctx, &store.ModemProfile{Name: "ZTE F609", Vendor: "ZTE",
		Username: "admin", Password: "rahasia", Scheme: "http", LoginPath: "/", IsDefault: true}); err != nil {
		t.Fatal(err)
	}
	// With a profile it depends only on Chrome being installed, which is a
	// property of the machine, not of this test.
	_ = eng.remoteModemTool(ctx)
	_ = dev
	_ = chat
}
