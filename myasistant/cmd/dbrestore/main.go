// Command dbrestore copies one device's rows from a backup of the database
// into the live database: the device itself (logged out, so it is paired
// again), its chats, messages, contacts, memory, media queue, schedules and
// report jobs. Rows that already exist are left alone, so running it twice
// is harmless.
//
//	dbrestore -db /opt/myasistant/data/myasistant.db -backup /opt/myasistant/backup/x.db -device A-Er4aOGBn-c
//
// Stop the service first: SQLite would serialise the writes anyway, but a
// restore is not something to do under a live writer.
package main

import (
	"context"
	"database/sql"
	"flag"
	"fmt"
	"os"
	"strings"

	_ "modernc.org/sqlite"
)

func main() {
	var dbPath, bkPath, device string
	var dry bool
	flag.StringVar(&dbPath, "db", "", "database hidup")
	flag.StringVar(&bkPath, "backup", "", "berkas cadangan")
	flag.StringVar(&device, "device", "", "id perangkat yang dipulihkan")
	flag.BoolVar(&dry, "dry", false, "hanya hitung, jangan tulis")
	flag.Parse()
	if dbPath == "" || bkPath == "" || device == "" {
		flag.Usage()
		os.Exit(2)
	}
	if err := run(context.Background(), dbPath, bkPath, device, dry); err != nil {
		fmt.Fprintln(os.Stderr, "gagal:", err)
		os.Exit(1)
	}
}

func run(ctx context.Context, dbPath, bkPath, device string, dry bool) error {
	db, err := sql.Open("sqlite", "file:"+dbPath+"?_pragma=busy_timeout(10000)&_pragma=foreign_keys(0)")
	if err != nil {
		return err
	}
	defer db.Close()
	if _, err := db.ExecContext(ctx, `ATTACH DATABASE ? AS bk`, bkPath); err != nil {
		return fmt.Errorf("attach: %w", err)
	}

	// Each step: table, the WHERE that picks this device's rows in the backup.
	// Columns are copied by name so a column added since the backup keeps its
	// default instead of breaking the INSERT.
	chatsOf := `chat_id IN (SELECT id FROM bk.chats WHERE device_id = ?)`
	steps := []struct{ table, where string }{
		{"devices", `id = ?`},
		{"chats", `device_id = ?`},
		{"messages", `device_id = ?`},
		{"contacts", `device_id = ?`},
		{"chat_facts", chatsOf},
		{"chat_memory", chatsOf},
		{"media_retry", `device_id = ?`},
		{"schedules", `device_id = ?`},
		{"report_jobs", `device_id = ?`},
	}
	tx, err := db.BeginTx(ctx, nil)
	if err != nil {
		return err
	}
	defer func() { _ = tx.Rollback() }()
	for _, st := range steps {
		cols, err := commonColumns(ctx, tx, st.table)
		if err != nil {
			return err
		}
		if len(cols) == 0 {
			fmt.Printf("%-12s dilewati (tabel tidak ada di salah satu sisi)\n", st.table)
			continue
		}
		var n int
		if err := tx.QueryRowContext(ctx, `SELECT COUNT(*) FROM bk.`+st.table+` WHERE `+st.where, device).Scan(&n); err != nil {
			return fmt.Errorf("hitung %s: %w", st.table, err)
		}
		if dry {
			fmt.Printf("%-12s %d baris akan disalin\n", st.table, n)
			continue
		}
		list := strings.Join(cols, ", ")
		res, err := tx.ExecContext(ctx,
			`INSERT OR IGNORE INTO main.`+st.table+` (`+list+`) SELECT `+list+` FROM bk.`+st.table+` WHERE `+st.where, device)
		if err != nil {
			return fmt.Errorf("salin %s: %w", st.table, err)
		}
		a, _ := res.RowsAffected()
		fmt.Printf("%-12s %d dari %d baris disalin\n", st.table, a, n)
	}
	if !dry {
		// The WhatsApp session is gone with the old row, so the restored
		// device starts logged out and is paired again from the dashboard.
		if _, err := tx.ExecContext(ctx,
			`UPDATE main.devices SET jid = '', push_name = '', status = 'logged_out' WHERE id = ?`, device); err != nil {
			return fmt.Errorf("set ulang perangkat: %w", err)
		}
		if err := tx.Commit(); err != nil {
			return err
		}
		fmt.Println("selesai: perangkat dipulihkan dalam keadaan keluar, pindai QR lagi dari halaman Perangkat")
	}
	return nil
}

// commonColumns lists the columns a table has in both databases, or nothing
// when either side lacks the table.
func commonColumns(ctx context.Context, tx *sql.Tx, table string) ([]string, error) {
	get := func(schema string) (map[string]bool, error) {
		// The schema goes in as the function's second argument: the
		// "schema.pragma_table_info" spelling silently reads main.
		rows, err := tx.QueryContext(ctx, `SELECT name FROM pragma_table_info(?, ?)`, table, schema)
		if err != nil {
			return nil, err
		}
		defer rows.Close()
		out := map[string]bool{}
		for rows.Next() {
			var n string
			if err := rows.Scan(&n); err != nil {
				return nil, err
			}
			out[n] = true
		}
		return out, rows.Err()
	}
	live, err := get("main")
	if err != nil {
		return nil, err
	}
	bk, err := get("bk")
	if err != nil {
		return nil, err
	}
	if len(live) == 0 || len(bk) == 0 {
		return nil, nil
	}
	// Deterministic order: the backup's column order.
	rows, err := tx.QueryContext(ctx, `SELECT name FROM pragma_table_info(?, 'bk')`, table)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var cols []string
	for rows.Next() {
		var n string
		if err := rows.Scan(&n); err != nil {
			return nil, err
		}
		if live[n] {
			cols = append(cols, n)
		}
	}
	return cols, rows.Err()
}
