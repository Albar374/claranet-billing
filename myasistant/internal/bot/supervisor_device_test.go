package bot

import (
	"context"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

// deviceSupervisorNumber is the number set on the device itself, deliberately
// different from supervisorNumber so a test can tell which list was used.
const deviceSupervisorNumber = "628777111"

// setDeviceNumbers writes the device's own recipient list and reloads the row,
// so a test works with the device exactly as the engine will read it.
func setDeviceNumbers(t *testing.T, eng *Engine, dev *store.Device, numbers string) *store.Device {
	t.Helper()
	dev.SupervisorNumbers = numbers
	if err := eng.db.UpdateDevice(context.Background(), dev); err != nil {
		t.Fatalf("update device: %v", err)
	}
	fresh, err := eng.db.DeviceByID(context.Background(), dev.ID)
	if err != nil {
		t.Fatalf("reload device: %v", err)
	}
	return fresh
}

// An escalation from a device with its own list goes to that list and nowhere
// else. This is the whole feature: the device's supervisor is paged and the
// global one is not, because the two are different people.
func TestEscalationUsesDeviceNumbersInsteadOfGlobal(t *testing.T) {
	model := answers("Baik kak, saya bantu dulu ya.", "Pelanggan minta ditangani orang.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	dev = setDeviceNumbers(t, eng, dev, deviceSupervisorNumber)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "D1", "tolong sambungkan saya ke cs manusia"))

	if got := sentTo(sender, deviceSupervisorNumber); len(got) != 1 {
		t.Fatalf("the device's own supervisor got %d messages, want 1", len(got))
	}
	if got := toSupervisor(sender); len(got) != 0 {
		t.Fatalf("the global supervisor was paged for a device that has its own list: %v", got)
	}
	// The row records who was actually written to, which is the only audit
	// trail of where an escalation went.
	got := rows(t, eng)
	if len(got) != 1 {
		t.Fatalf("escalation rows = %d, want 1", len(got))
	}
	if !strings.Contains(got[0].Recipients, deviceSupervisorNumber) {
		t.Errorf("recipients = %q, want the device's number", got[0].Recipients)
	}
	if strings.Contains(got[0].Recipients, supervisorNumber) {
		t.Errorf("recipients = %q, must not contain the global number", got[0].Recipients)
	}
}

// Clearing the device's list hands it back to the global one. Without this an
// owner who tries a per-device number and changes their mind has no way back.
func TestEscalationFallsBackToGlobalWhenDeviceListIsEmpty(t *testing.T) {
	model := answers("Baik kak.", "Pelanggan minta ditangani orang.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	dev = setDeviceNumbers(t, eng, dev, deviceSupervisorNumber)
	dev = setDeviceNumbers(t, eng, dev, "")

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "D2", "tolong sambungkan saya ke cs manusia"))

	if got := toSupervisor(sender); len(got) != 1 {
		t.Fatalf("the global supervisor got %d messages, want 1", len(got))
	}
	if got := sentTo(sender, deviceSupervisorNumber); len(got) != 0 {
		t.Fatalf("the cleared device number was still paged: %v", got)
	}
}

// A device with its own list escalates even when the global field is blank.
// A fleet configured entirely per device is a correctly configured fleet, and
// the usable() gate reads the device's list for exactly this reason.
func TestEscalationWorksWithDeviceNumbersAndNoGlobalList(t *testing.T) {
	model := answers("Baik kak.", "Pelanggan minta ditangani orang.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	set(t, eng, "supervisor.numbers", "")
	dev = setDeviceNumbers(t, eng, dev, deviceSupervisorNumber)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "D3", "tolong sambungkan saya ke cs manusia"))

	if got := sentTo(sender, deviceSupervisorNumber); len(got) != 1 {
		t.Fatalf("the device's supervisor got %d messages, want 1", len(got))
	}
	// And the customer still hears that somebody is coming, which only
	// happens when the incoming-message gate agreed the feature was usable.
	if !strings.Contains(systemOf(t, model, 0), handoverPrompt) {
		t.Error("the hand-over instruction was not added, so the gate read the empty global list")
	}
}

// The device list is normalised the same way the global one is, so a number
// typed the way a person writes it still reaches the gateway.
func TestDeviceNumbersAreNormalisedAndDeduplicated(t *testing.T) {
	model := answers("Baik kak.", "Pelanggan minta ditangani orang.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	set(t, eng, "supervisor.numbers", "")
	dev = setDeviceNumbers(t, eng, dev, " 0877 7111 ; +62 877 7111 ,, bukan-nomor ")

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "D4", "tolong sambungkan saya ke cs manusia"))

	if got := sentTo(sender, deviceSupervisorNumber); len(got) != 1 {
		t.Fatalf("the normalised number got %d messages, want exactly 1 (no duplicates)", len(got))
	}
}

// A supervisor is recognised on the device they were assigned to, and is an
// ordinary customer on a device that names somebody else. Getting this wrong
// hands the operational tools to a stranger.
func TestSupervisorChatModeFollowsTheDeviceList(t *testing.T) {
	eng, _, dev, _ := supervisorFixture(t, answers("Halo."), nil)
	ctx := context.Background()

	supChat, err := eng.db.EnsureChat(ctx, dev.ID, deviceSupervisorNumber+"@s.whatsapp.net", "Pak Budi", false)
	if err != nil {
		t.Fatalf("chat: %v", err)
	}

	// With only the global list set, this number is not a supervisor.
	if eng.isSupervisorChat(ctx, dev, supChat) {
		t.Error("a number absent from every list was treated as a supervisor")
	}

	// Named on the device, it is one.
	dev = setDeviceNumbers(t, eng, dev, deviceSupervisorNumber)
	if !eng.isSupervisorChat(ctx, dev, supChat) {
		t.Error("the device's own supervisor was not recognised")
	}

	// And the global supervisor is no longer one on this device: the device's
	// list replaces the global list rather than extending it.
	globalChat, err := eng.db.EnsureChat(ctx, dev.ID, supervisorNumber+"@s.whatsapp.net", "Pak Global", false)
	if err != nil {
		t.Fatalf("chat: %v", err)
	}
	if eng.isSupervisorChat(ctx, dev, globalChat) {
		t.Error("the global supervisor kept the operational tools on a device that names somebody else")
	}
}

// Two devices watched by two different people produce two digests, each
// counting only its own device. A supervisor must never be handed another
// number's customers.
func TestDigestBucketsSplitByRecipientList(t *testing.T) {
	eng, _, devA, _ := supervisorFixture(t, answers("Halo."), nil)
	ctx := context.Background()
	devA = setDeviceNumbers(t, eng, devA, deviceSupervisorNumber)

	devB := &store.Device{Name: "Teknisi", Status: store.DeviceConnected, AutoReply: true, ReplyPrivate: true}
	if err := eng.db.CreateDevice(ctx, devB); err != nil {
		t.Fatalf("device: %v", err)
	}
	devC := &store.Device{Name: "Sales", Status: store.DeviceConnected, AutoReply: true, ReplyPrivate: true}
	if err := eng.db.CreateDevice(ctx, devC); err != nil {
		t.Fatalf("device: %v", err)
	}

	devs, err := eng.db.ListDevices(ctx)
	if err != nil {
		t.Fatalf("list devices: %v", err)
	}
	buckets := digestBuckets(devs, []string{supervisorNumber})
	if len(buckets) != 2 {
		t.Fatalf("buckets = %d, want 2 (one per distinct recipient list)", len(buckets))
	}

	byNumber := map[string][]string{}
	for _, b := range buckets {
		byNumber[strings.Join(b.numbers, ",")] = b.deviceIDs
	}
	own := byNumber[deviceSupervisorNumber]
	if len(own) != 1 || own[0] != devA.ID {
		t.Errorf("the device's own bucket covers %v, want only %s", own, devA.ID)
	}
	// The two devices without a list of their own share the global bucket, so
	// their supervisor gets one digest and not two.
	global := byNumber[supervisorNumber]
	if len(global) != 2 {
		t.Errorf("the global bucket covers %v, want the two devices with no list of their own", global)
	}
}

// Devices nobody supervises are left out entirely rather than silently
// folded into somebody else's report.
func TestDigestBucketsSkipUnsupervisedDevices(t *testing.T) {
	eng, _, dev, _ := supervisorFixture(t, answers("Halo."), nil)
	ctx := context.Background()
	dev = setDeviceNumbers(t, eng, dev, deviceSupervisorNumber)

	devs, err := eng.db.ListDevices(ctx)
	if err != nil {
		t.Fatalf("list devices: %v", err)
	}
	// No global list at all: only the device that names somebody is covered.
	buckets := digestBuckets(devs, nil)
	if len(buckets) != 1 {
		t.Fatalf("buckets = %d, want 1", len(buckets))
	}
	if len(buckets[0].deviceIDs) != 1 || buckets[0].deviceIDs[0] != dev.ID {
		t.Errorf("bucket covers %v, want only %s", buckets[0].deviceIDs, dev.ID)
	}
}
