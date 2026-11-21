package scheduler

import (
	"context"
	"testing"
)

// Mode owner mati, ringkasan harian dimatikan, atau tanpa mesin bot: tik
// tidak mengirim apa pun dan tidak menulis waktu kirim.
func TestRunDueOwnerDigestDiamBilaTidakSiap(t *testing.T) {
	s, send, _ := fastScheduler(t)
	ctx := context.Background()
	_ = s.db.SetSetting(ctx, settingOwnerDigestTimes, "00:00, 12:00, 23:59")

	s.runDueOwnerDigest(ctx) // owner.enabled belum diisi = mati
	_ = s.db.SetSetting(ctx, settingOwnerEnabled, "true")
	_ = s.db.SetSetting(ctx, settingOwnerDigestEnabled, "false")
	s.runDueOwnerDigest(ctx) // ringkasan dimatikan
	_ = s.db.SetSetting(ctx, settingOwnerDigestEnabled, "true")
	s.runDueOwnerDigest(ctx) // fastScheduler tidak punya mesin bot

	if len(send.texts) != 0 || s.db.GetSetting(ctx, settingOwnerDigestLastRun, "") != "" {
		t.Fatal("ringkasan owner berjalan padahal belum siap")
	}
}
