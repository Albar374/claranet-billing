package scheduler

import (
	"context"
	"strconv"
	"strings"
	"time"
)

// Pemeriksaan status isolir berkala.
//
// Menumpang tick yang sama dengan pekerjaan berkala lain, bukan cron
// tersendiri: mesin bot yang memegang pembukuan "sudah waktunya belum", jadi
// penjadwal, pengaturan agen, dan pemanggilan manual tidak bisa berselisih
// soal kapan putaran berikutnya jatuh tempo.
//
// Tugas ini hanya berjalan kalau ada agen yang memegangnya. Tidak ada agen
// yang memegang berarti tidak ada putaran sama sekali, bukan putaran yang
// hasilnya dibuang.
func (s *Scheduler) runDueIsolir(ctx context.Context) {
	if s.engine == nil || !s.engine.IsolirDue(ctx, time.Now().In(s.loc)) {
		return
	}
	res, err := s.engine.RunIsolir(ctx)
	if err != nil {
		s.log.Warn("isolir: pemeriksaan berkala gagal", "err", err)
		return
	}
	if res == nil || res.Diperiksa == 0 {
		return
	}
	if res.MasihOn == 0 {
		s.log.Info("isolir: pemeriksaan selesai, semua sesuai",
			"diperiksa", strconv.Itoa(res.Diperiksa), "isolir", strconv.Itoa(res.Isolir))
		return
	}
	s.log.Warn("isolir: ada pelanggan isolir yang masih online",
		"jumlah", strconv.Itoa(res.MasihOn), "temuan", strings.Join(res.Temuan, "; "))
}
