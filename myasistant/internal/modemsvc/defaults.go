package modemsvc

import (
	"strings"

	"github.com/ragil/myasistant/internal/store"
)

// maxDefaultAttempts caps how many default-credential logins are tried against
// ONE host after every stored profile has already failed.
//
// Each attempt is a real login against somebody's modem and costs a browser
// session of up to probeBudget, and too many wrong passwords in a row can trip
// a modem's own lockout. Six covers a brand's well-known defaults plus a
// couple of generic ones without turning a configuration read into a
// brute-force. This budget is deliberately separate from maxCandidates (the
// stored-profile budget) so the two never add up by accident.
const maxDefaultAttempts = 6

// settingTryDefaults is the switch that turns the default-credential sweep on.
// Default off, read every time Inspect runs: sending a string of wrong
// passwords to a customer's modem is a real risk (lockout), so it stays an
// explicit operator choice rather than always-on behaviour.
const settingTryDefaults = "modem.try_default_logins"

// defaultCred is one well-known modem WEB-ADMIN login. These are PUBLISHED
// factory defaults for ONT/router admin pages — operational common knowledge an
// operator could read off a sticker or a manual, not customer secrets and not
// PPPoE credentials.
type defaultCred struct {
	User string
	Pass string
}

// brandDefaults holds the factory web-admin defaults worth trying first when the
// ONT serial names the brand. Kept small and well-known on purpose.
var brandDefaults = map[string][]defaultCred{
	"zte":       {{"admin", "admin"}, {"user", "user"}, {"root", "Zte521"}},
	"huawei":    {{"telecomadmin", "admintelecom"}, {"root", "admin"}, {"admin", "admin"}},
	"fiberhome": {{"admin", "admin"}, {"user", "user"}},
	"nokia":     {{"admin", "admin"}, {"AdminGPON", "ALC#FGU"}},
	"tp-link":   {{"admin", "admin"}},
}

// genericDefaults are tried after any brand-specific ones: the pairs that turn
// up across many vendors' consumer gear.
var genericDefaults = []defaultCred{
	{"admin", "admin"}, {"admin", "password"}, {"user", "user"},
	{"admin", "1234"}, {"support", "support"}, {"admin", ""},
}

// brandFromSerial names the vendor from the ONT serial's four-character prefix,
// the same prefixes store.ModemProfileForSerial understands. "" when unknown.
// The prefix is a vendor OUI code shared by every modem of that brand, so it
// identifies the hardware, never the customer.
func brandFromSerial(serial string) string {
	p := strings.ToUpper(strings.TrimSpace(serial))
	if len(p) >= 4 {
		p = p[:4]
	}
	switch p {
	case "ZTEG":
		return "zte"
	case "HWTC", "HWHW":
		return "huawei"
	case "FHTT":
		return "fiberhome"
	case "ALCL":
		return "nokia"
	case "TPLG":
		return "tp-link"
	}
	return ""
}

// defaultCredsFor orders the default logins to try for a modem: the brand's own
// first (when the serial names it), then the generic set, de-duplicated and
// capped at maxDefaultAttempts.
func defaultCredsFor(serial string) []defaultCred {
	out := make([]defaultCred, 0, maxDefaultAttempts)
	seen := map[string]bool{}
	add := func(c defaultCred) {
		key := c.User + "\x00" + c.Pass
		if seen[key] || len(out) >= maxDefaultAttempts {
			return
		}
		seen[key] = true
		out = append(out, c)
	}
	for _, c := range brandDefaults[brandFromSerial(serial)] {
		add(c)
	}
	for _, c := range genericDefaults {
		add(c)
	}
	return out
}

// defaultCandidates builds throwaway profiles that reuse the best-matching
// stored profile's PAGE layout (scheme, port, login path, form selectors) but
// swap in each default credential. They carry ID 0 so a win is recorded with no
// profile id, and a name that spells out the credential that worked. A pair a
// stored profile already tried is skipped so the same user/pass is never sent
// twice against the same host.
func defaultCandidates(base *store.ModemProfile, serial string, tried []*store.ModemProfile) ([]Attempt, []*store.ModemProfile) {
	if base == nil {
		return nil, nil
	}
	already := map[string]bool{}
	for _, p := range tried {
		already[p.Username+"\x00"+p.Password] = true
	}
	var plan []Attempt
	var profiles []*store.ModemProfile
	for _, c := range defaultCredsFor(serial) {
		if already[c.User+"\x00"+c.Pass] {
			continue
		}
		p := *base // copy the page layout; only the credentials change
		p.ID = 0
		p.IsDefault = false
		p.Username, p.Password = c.User, c.Pass
		p.Name = "default " + c.User + "/" + defaultPassLabel(c.Pass)
		profiles = append(profiles, &p)
		plan = append(plan, Attempt{ProfileID: 0, ProfileName: p.Name, Reason: "kredensial default"})
	}
	return plan, profiles
}

func defaultPassLabel(pass string) string {
	if pass == "" {
		return "(kosong)"
	}
	return pass
}
