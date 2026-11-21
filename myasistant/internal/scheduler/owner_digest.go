package scheduler

import (
	"context"
	"strings"
	"time"
)

// Ringkasan harian owner: pada jam yang dipilih (bawaan 07:00), nomor owner
// menerima ringkasan bisnis kemarin dan analitik dari billing. Polanya sama
// dengan laporan berkala supervisor: setelan dibaca ulang setiap tik, jam yang
// terlewat masih dikirim dalam masa tenggang digestGrace, dan waktu kirim
// dicatat SEBELUM mengirim supaya gateway yang tidak bisa menjangkau WhatsApp
// tidak mengulang ringkasan yang sama tiap menit.
const (
	settingOwnerEnabled       = "owner.enabled"            // saklar mode owner, bawaan false
	settingOwnerDigestEnabled = "owner.digest_enabled"     // bawaan true: ikut owner.enabled
	settingOwnerDigestTimes   = "owner.digest_times"       // "07:00"
	settingOwnerDigestLastRun = "owner.digest_last_run"    // RFC3339, ditulis penjadwal
	defaultOwnerDigestTimes   = "07:00"
)

// runDueOwnerDigest adalah pemeriksaan per tik.
func (s *Scheduler) runDueOwnerDigest(ctx context.Context) {
	if s.engine == nil || s.db.GetSetting(ctx, settingOwnerEnabled, "false") != "true" {
		return
	}
	if s.db.GetSetting(ctx, settingOwnerDigestEnabled, "true") != "true" {
		return
	}
	times, err := ParseDigestTimes(s.db.GetSetting(ctx, settingOwnerDigestTimes, defaultOwnerDigestTimes))
	if err != nil || len(times) == 0 {
		return
	}
	var last time.Time
	if raw := strings.TrimSpace(s.db.GetSetting(ctx, settingOwnerDigestLastRun, "")); raw != "" {
		if t, err := time.Parse(time.RFC3339, raw); err == nil {
			last = t
		}
	}
	at, ok := digestDue(times, time.Now(), last, s.loc)
	if !ok {
		return
	}
	if err := s.db.SetSetting(ctx, settingOwnerDigestLastRun, at.Format(time.RFC3339)); err != nil {
		s.log.Error("ringkasan owner: gagal mencatat waktu kirim", "err", err)
		return
	}
	res, err := s.engine.SendOwnerDigest(ctx)
	if err != nil {
		s.log.Error("ringkasan owner: gagal", "at", at, "err", err)
		return
	}
	s.log.Info("ringkasan owner: terkirim", "at", at, "to", len(res.Sent), "ai", res.AI)
}
