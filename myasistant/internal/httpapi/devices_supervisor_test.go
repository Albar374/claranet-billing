package httpapi

import (
	"context"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// TestDeviceSupervisorNumbers covers the per-device escalation list: it is
// validated and normalised exactly like the global one, because a number
// stored in the shape an operator typed it rather than the shape WhatsApp
// dials fails without a single error anywhere.
func TestDeviceSupervisorNumbers(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	ctx := context.Background()
	sess, err := db.CreateSession(ctx, 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	dev := &store.Device{Name: "CS", Status: store.DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	path := "/api/devices/" + dev.ID

	// A new device starts with no list of its own, which is what makes it
	// fall back to the global one.
	if got := mustDevice(t, db, dev.ID).SupervisorNumbers; got != "" {
		t.Errorf("perangkat baru punya nomor supervisor %q, mau kosong", got)
	}

	bad := map[string]string{
		"nomor berisi huruf":   `{"supervisor_numbers":"08123456789, halo"}`,
		"nomor terlalu pendek": `{"supervisor_numbers":"1234"}`,
		"nomor grup":           `{"supervisor_numbers":"120363021234567890@g.us"}`,
	}
	for name, body := range bad {
		code, resp := apiCall(t, ts, cookie, http.MethodPatch, path, body)
		if code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", name, code, resp)
		}
	}

	// The rejection names the entry at fault, otherwise an operator with
	// several numbers in the box has nothing to go on.
	code, resp := apiCall(t, ts, cookie, http.MethodPatch, path, `{"supervisor_numbers":"08123456789,08xx"}`)
	if code != http.StatusBadRequest {
		t.Fatalf("status = %d (%s), mau 400", code, resp)
	}
	if !strings.Contains(resp, "08xx") {
		t.Errorf("pesan kesalahan tidak menyebut entri yang salah: %s", resp)
	}
	// A rejected PATCH must leave the stored list alone.
	if got := mustDevice(t, db, dev.ID).SupervisorNumbers; got != "" {
		t.Errorf("nomor tersimpan setelah PATCH ditolak = %q, mau kosong", got)
	}

	// A valid list round-trips normalised, with the duplicate collapsed so
	// the supervisor is paged once.
	ok := `{"supervisor_numbers":"08123456789, +62 812 3456 780, 628123456789"}`
	if code, resp = apiCall(t, ts, cookie, http.MethodPatch, path, ok); code != http.StatusOK {
		t.Fatalf("PATCH = %d (%s), mau 200", code, resp)
	}
	const want = "628123456789,628123456780"
	if got := mustDevice(t, db, dev.ID).SupervisorNumbers; got != want {
		t.Errorf("nomor tersimpan = %q, mau %q", got, want)
	}
	if !strings.Contains(resp, `"supervisor_numbers":"`+want+`"`) {
		t.Errorf("respons tidak memuat nomor yang tersimpan: %s", resp)
	}

	// An absent field leaves the list untouched, so editing the device name
	// does not quietly unset who gets paged.
	if code, resp = apiCall(t, ts, cookie, http.MethodPatch, path, `{"name":"CS Pagi"}`); code != http.StatusOK {
		t.Fatalf("PATCH nama = %d (%s), mau 200", code, resp)
	}
	if got := mustDevice(t, db, dev.ID).SupervisorNumbers; got != want {
		t.Errorf("nomor hilang setelah mengganti nama: %q", got)
	}

	// An explicit empty string clears it and hands the device back to the
	// global list. Without this there is no way to undo a per-device number.
	if code, resp = apiCall(t, ts, cookie, http.MethodPatch, path, `{"supervisor_numbers":""}`); code != http.StatusOK {
		t.Fatalf("PATCH kosong = %d (%s), mau 200", code, resp)
	}
	if got := mustDevice(t, db, dev.ID).SupervisorNumbers; got != "" {
		t.Errorf("nomor setelah dikosongkan = %q, mau kosong", got)
	}
}

// TestSupervisorEnableAcceptsDeviceOnlyNumbers locks the rule that a fleet
// configured entirely per device may switch escalation on. The global field
// being blank is not a misconfiguration when a device names somebody.
func TestSupervisorEnableAcceptsDeviceOnlyNumbers(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	ctx := context.Background()
	sess, err := db.CreateSession(ctx, 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	// With nobody named anywhere, enabling is still refused: the feature
	// would be on with no way to reach a human.
	code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"supervisor.enabled":"true","supervisor.numbers":""}`)
	if code != http.StatusBadRequest {
		t.Fatalf("aktif tanpa nomor sama sekali: status = %d (%s), mau 400", code, resp)
	}

	// Name a supervisor on a device, and the same payload is accepted.
	dev := &store.Device{Name: "CS", Status: store.DeviceConnected, SupervisorNumbers: "628777111"}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"supervisor.enabled":"true","supervisor.numbers":""}`)
	if code != http.StatusOK {
		t.Fatalf("aktif dengan nomor di perangkat: status = %d (%s), mau 200", code, resp)
	}
	if got := db.GetSetting(ctx, "supervisor.enabled", ""); got != "true" {
		t.Errorf("supervisor.enabled = %q, mau true", got)
	}
}

func mustDevice(t *testing.T, db *store.DB, id string) *store.Device {
	t.Helper()
	d, err := db.DeviceByID(context.Background(), id)
	if err != nil {
		t.Fatalf("DeviceByID: %v", err)
	}
	return d
}
