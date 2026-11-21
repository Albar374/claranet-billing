package wa

import (
	"testing"

	"go.mau.fi/whatsmeow/types"
)

func TestResolveJID(t *testing.T) {
	m := &Manager{}

	cases := []struct {
		name    string
		input   string
		want    string
		wantErr bool
	}{
		{name: "local 08 number", input: "08123456789", want: "628123456789@s.whatsapp.net"},
		{name: "country code 62", input: "628123456789", want: "628123456789@s.whatsapp.net"},
		{name: "plus 62 with spaces", input: "+62 812 3456 789", want: "628123456789@s.whatsapp.net"},
		{name: "dashes and parens", input: "(0812) 3456-789", want: "628123456789@s.whatsapp.net"},
		{name: "surrounding whitespace", input: "  0812-3456-789  ", want: "628123456789@s.whatsapp.net"},
		{name: "double zero prefix", input: "00628123456789", want: "628123456789@s.whatsapp.net"},
		{name: "full user jid", input: "628123456789@s.whatsapp.net", want: "628123456789@s.whatsapp.net"},
		{name: "user jid with device", input: "628123456789:12@s.whatsapp.net", want: "628123456789@s.whatsapp.net"},
		{name: "legacy c.us jid", input: "628123456789@c.us", want: "628123456789@s.whatsapp.net"},
		{name: "lid jid", input: "123456789012345@lid", want: "123456789012345@lid"},
		{name: "group jid", input: "120363021234567890@g.us", want: "120363021234567890@g.us"},
		{name: "legacy group jid", input: "6281234567890-1616161616@g.us", want: "6281234567890-1616161616@g.us"},
		{name: "bare group id", input: "6281234567890-1616161616", want: "6281234567890-1616161616@g.us"},

		{name: "empty", input: "", wantErr: true},
		{name: "only spaces", input: "   ", wantErr: true},
		{name: "letters", input: "halo dunia", wantErr: true},
		{name: "too short", input: "1234", wantErr: true},
		{name: "too long", input: "12345678901234567890", wantErr: true},
		{name: "jid without user", input: "@s.whatsapp.net", wantErr: true},
		{name: "unsupported server", input: "628123456789@example.com", wantErr: true},
	}

	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			got, err := m.ResolveJID(tc.input)
			if tc.wantErr {
				if err == nil {
					t.Fatalf("ResolveJID(%q) = %q, want an error", tc.input, got)
				}
				if got != types.EmptyJID {
					t.Fatalf("ResolveJID(%q) returned %q alongside the error, want the empty JID", tc.input, got)
				}
				return
			}
			if err != nil {
				t.Fatalf("ResolveJID(%q) returned an unexpected error: %v", tc.input, err)
			}
			if got.String() != tc.want {
				t.Fatalf("ResolveJID(%q) = %q, want %q", tc.input, got.String(), tc.want)
			}
		})
	}
}
