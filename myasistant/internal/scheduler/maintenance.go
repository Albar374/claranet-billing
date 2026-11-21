package scheduler

import (
	"context"
	"time"
)

// maintenanceRecheckEvery is how often the audience recheck runs. The outage is
// already over by the time this matters, so a customer coming back online is
// told within a few minutes, not instantly — which is plenty, and keeps the
// billing status calls (one per still-offline customer) to a gentle trickle
// rather than every 15-second tick.
const maintenanceRecheckEvery = 5 * time.Minute

// runMaintenanceRecheck rides the shared tick but self-gates to its own slow
// cadence. It asks the bot to revisit recently-closed repairs and notify the
// affected customers who were still offline at close time but have since come
// back online. All the WhatsApp-send and online-check logic lives in the bot
// layer; the scheduler only decides when to look.
func (s *Scheduler) runMaintenanceRecheck(ctx context.Context) {
	if s.engine == nil {
		return
	}
	now := time.Now()
	s.mu.Lock()
	due := s.lastMaintRecheck.IsZero() || now.Sub(s.lastMaintRecheck) >= maintenanceRecheckEvery
	if due {
		s.lastMaintRecheck = now
	}
	s.mu.Unlock()
	if !due {
		return
	}
	s.engine.RecheckMaintenanceAudiences(ctx)
}
