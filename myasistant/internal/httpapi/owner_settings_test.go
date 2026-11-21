package httpapi

import (
	"strings"
	"testing"
)

// Nomor dan jam owner dinormalkan ke bentuk yang dibaca bot dan penjadwal;
// nilai keliru ditolak dengan pesan yang menyebut "owner".
func TestValidateOwner(t *testing.T) {
	values := map[string]string{
		"owner.enabled":        "true",
		"owner.numbers":        "08123456789, +62 812-9876-5432, 08123456789",
		"owner.digest_enabled": "true",
		"owner.digest_times":   "7:0",
	}
	if err := validateSettings(values); err != nil {
		t.Fatal(err)
	}
	if values["owner.numbers"] != "628123456789,6281298765432" {
		t.Errorf("nomor = %q", values["owner.numbers"])
	}
	if values["owner.digest_times"] != "07:00" {
		t.Errorf("jam = %q", values["owner.digest_times"])
	}

	bad := []map[string]string{
		{"owner.enabled": "ya"},
		{"owner.numbers": "bukan-nomor"},
		{"owner.enabled": "true", "owner.numbers": ""},
		{"owner.digest_times": "25:00"},
		{"owner.digest_times": "06:00, 07:00, 08:00, 09:00"},
		{"owner.digest_enabled": "true", "owner.digest_times": ""},
	}
	for _, v := range bad {
		if err := validateSettings(v); err == nil {
			t.Errorf("%v diterima, mau ditolak", v)
		}
	}
	err := validateSettings(map[string]string{"owner.numbers": "abc"})
	if err == nil || !strings.Contains(err.Error(), "nomor owner") {
		t.Errorf("galat nomor owner = %v", err)
	}
	for _, k := range []string{"owner.enabled", "owner.numbers", "owner.digest_enabled", "owner.digest_times"} {
		if !settingKeys[k] {
			t.Errorf("%s tidak boleh ditulis dashboard", k)
		}
	}
}
