package store

import "context"

// CountKnowledge is how many entries the base holds, for the cap check and
// for the page.
func (db *DB) CountKnowledge(ctx context.Context) (int, error) {
	var n int
	err := db.QueryRowContext(ctx, `SELECT COUNT(*) FROM knowledge`).Scan(&n)
	return n, err
}
