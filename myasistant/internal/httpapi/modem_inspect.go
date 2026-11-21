package httpapi

import (
	"context"
	"encoding/json"
	"fmt"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/go-chi/chi/v5"

	"github.com/ragil/myasistant/internal/modemsvc"
)

// One click, one IP: the bot logs in, walks the modem's menu, and comes back
// with the configuration a technician would otherwise read page by page:
// PPPoE account, WiFi names, keys and channels, attached devices, optical
// power. Form values are taken literally; the model only fills what the
// forms did not show, and says so.

type modemInspectRequest struct {
	Target      string `json:"target"`
	ProfileID   int64  `json:"profile_id"`
	CustomerRef string `json:"customer_ref"`
	// Serial is the ONT serial when the operator knows it; its vendor prefix
	// is what puts the right profile first during detection.
	Serial string `json:"serial"`
}

// apiModemInspect answers POST /api/modem/inspect.
//
// Leaving profile_id out now means "work out which profile fits": the shared
// service tries the one the ONT serial points at, then the one that worked at
// this address last time, then the default. Before, it silently used whichever
// profile happened to be first in the list, which only ever worked in a
// single-brand installation.
func (s *Server) apiModemInspect(w http.ResponseWriter, r *http.Request) {
	var req modemInspectRequest
	if !decodeBody(w, r, &req) {
		return
	}
	host := modemsvc.NormalizeHost(req.Target)
	if host == "" || !hostRe.MatchString(host) || len(host) > 100 {
		writeErr(w, http.StatusBadRequest, "alamat modem tidak valid, isi IP atau host (boleh dengan :port)")
		return
	}
	ctx, cancel := context.WithTimeout(context.WithoutCancel(r.Context()), 5*time.Minute)
	defer cancel()
	res, err := s.modemService().Inspect(ctx, modemsvc.Request{
		Host: host, Serial: strings.TrimSpace(req.Serial), ProfileID: req.ProfileID,
		CustomerRef: req.CustomerRef, Actor: actor(r),
	})
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	name := "deteksi otomatis"
	if res.Profile != nil {
		name = res.Profile.Name
	}
	s.audit(r, "modem.inspect", host+" via "+name+" (ok="+strconv.FormatBool(res.Check.OK)+")")
	writeJSON(w, http.StatusOK, map[string]any{
		"check": res.Check, "config": res.Config, "pages": res.Pages,
		"attempts": res.Attempts, "note": res.Note,
	})
}

// apiModemShotN serves one of a configuration check's screenshots:
// GET /api/modem/checks/{id}/shots/{n}.
func (s *Server) apiModemShotN(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	c, err := s.db.ModemCheckByID(r.Context(), id)
	if err != nil {
		writeErr(w, http.StatusNotFound, "pengecekan tidak ditemukan")
		return
	}
	var m struct {
		Shots []string `json:"shots"`
	}
	_ = json.Unmarshal(c.Metrics, &m)
	n, _ := strconv.Atoi(chi.URLParam(r, "n"))
	if n < 0 || n >= len(m.Shots) {
		writeErr(w, http.StatusNotFound, "tangkapan layar tidak ditemukan")
		return
	}
	s.serveMediaFile(w, r, id, m.Shots[n], fmt.Sprintf("modem-%d-%d.png", id, n), "image/png", true)
}
