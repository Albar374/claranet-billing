package scheduler

import (
	"context"
	"strconv"
	"time"
)

// The periodic learning pass.
//
// It rides on the same tick as everything else rather than on a cron of its
// own: one pass per period over the messages since the last watermark, which
// is one model call. The period is a setting (knowledge.interval_hours) and
// the engine owns the "is it due" bookkeeping, so the scheduler, the setting
// and a manual run from the dashboard cannot disagree about when the next run
// falls due.
func (s *Scheduler) runDueLearning(ctx context.Context) {
	if s.engine == nil || !s.engine.LearnDue(ctx, time.Now()) {
		return
	}
	res, err := s.engine.Learn(ctx, 0)
	if err != nil {
		// Not fatal and not retried before the next period: a model that
		// refused once will refuse again in a minute, and learning is never
		// urgent.
		s.log.Warn("knowledge: pembelajaran berkala gagal", "err", err)
		return
	}
	if res.Added == 0 && res.Bumped == 0 {
		s.log.Info("knowledge: pembelajaran berkala selesai tanpa entri baru",
			"pesan", res.Scanned, "catatan", res.Note)
		return
	}
	s.log.Info("knowledge: pembelajaran berkala selesai",
		"pesan", res.Scanned, "chat", res.Chats, "baru", res.Added, "diperkuat", res.Bumped)
	s.db.Log(ctx, "scheduler", "knowledge.learn",
		"Pembelajaran berkala: "+strconv.Itoa(res.Added)+" entri baru, "+strconv.Itoa(res.Bumped)+
			" diperkuat, dari "+strconv.Itoa(res.Scanned)+" pesan")
}
