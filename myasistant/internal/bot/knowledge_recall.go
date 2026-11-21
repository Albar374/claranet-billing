package bot

import (
	"context"
	"strings"

	"github.com/ragil/myasistant/internal/store"
)

// lastIncomingBody is the customer's last message in a chat.
//
// Suggest drafts a reply to that message, so when the operator gives no hint
// it is also the thing knowledge should be retrieved for. Without it a draft
// would be the only reply path that cannot see what the bot has learned.
func (e *Engine) lastIncomingBody(ctx context.Context, chat *store.Chat) string {
	if e.db == nil || chat == nil {
		return ""
	}
	rows, err := e.db.RecentContext(ctx, chat.ID, 6)
	if err != nil {
		return ""
	}
	for i := len(rows) - 1; i >= 0; i-- {
		if !rows[i].FromMe {
			if b := strings.TrimSpace(rows[i].Body); b != "" {
				return b
			}
		}
	}
	return ""
}
