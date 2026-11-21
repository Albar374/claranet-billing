package billing

import (
	"context"
	"errors"
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestAreasParsesAndReportsUnsupported(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/integrasi/areas" {
			http.NotFound(w, r)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"ok":true,"count":2,"areas":[
			{"kind":"zona","id":1,"name":"Cibinong","company":"a","zone":null,"customers":120},
			{"kind":"odp","id":7,"name":"ODP-CBN-07","company":"a","zone":"Cibinong","customers":8}]}`))
	}))
	defer srv.Close()
	c := New(srv.URL, "msk_uji", nil)
	areas, err := c.Areas(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(areas) != 2 || areas[0].Kind != "zona" || areas[0].Name != "Cibinong" || areas[1].Zone != "Cibinong" || areas[1].Customers != 8 {
		t.Fatalf("areas = %+v", areas)
	}

	old := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) { http.NotFound(w, r) }))
	defer old.Close()
	c2 := New(old.URL, "msk_uji", nil)
	if _, err := c2.Areas(context.Background()); !errors.Is(err, ErrAreasUnsupported) {
		t.Fatalf("billing lama: err = %v, mau ErrAreasUnsupported", err)
	}
}
