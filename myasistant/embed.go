// Package myasistant embeds the dashboard assets so the server ships as one binary.
package myasistant

import (
	"embed"
	"io/fs"
)

//go:embed all:web
var webFS embed.FS

// Version is stamped at build time with -ldflags "-X github.com/ragil/myasistant.Version=…".
var Version = "1.0.0"

// Web returns the dashboard asset tree rooted at the web directory, so callers
// see templates/… and static/… at the top level.
func Web() fs.FS {
	sub, err := fs.Sub(webFS, "web")
	if err != nil {
		panic(err)
	}
	return sub
}
