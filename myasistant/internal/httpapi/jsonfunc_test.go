package httpapi

import (
	"strings"
	"testing"
)

// The dashboard embeds chat names and message bodies into an inline <script>.
// Those strings come from a customer's phone, so a payload that can close the
// script element is remote code execution in the operator's browser. Nothing
// in jsonFunc does the escaping any more — encoding/json does — so this test
// is what keeps that true.
func TestJSONFuncEscaping(t *testing.T) {
	// A customer controls this text: it arrives in a WhatsApp message and is
	// embedded into an inline <script> on the operator's dashboard.
	for _, in := range []string{
		`</script><script>alert(1)</script>`,
		"a & b",
		"baris dua tiga",
	} {
		got := string(jsonFunc(map[string]string{"v": in}))
		for _, bad := range []string{"<", ">", "&", " ", " "} {
			if strings.Contains(got, bad) {
				t.Errorf("payload %q leaves %q unescaped: %s", in, bad, got)
			}
		}
	}
}
