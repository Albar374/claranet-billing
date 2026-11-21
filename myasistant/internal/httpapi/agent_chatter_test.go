package httpapi

import (
	"context"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"testing"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/store"
)

// Obrolan ruang kantor disusun otak AI dari keadaan nyata, dan di-cache: tanpa
// AI tidak crash (kosong), dan panggilan kedua dilayani cache tanpa memanggil
// LLM lagi.
func TestAgentChatterAICaching(t *testing.T) {
	srv, db := newTestServer(t)
	ctx := context.Background()

	// AI belum diatur → kolam kosong, tidak crash.
	if got := srv.agentChatter(ctx); len(got) != 0 {
		t.Fatalf("tanpa AI harus kosong, dapat %v", got)
	}

	// Satu entri pengetahuan disetujui → topik ada → obrolan boleh disusun.
	if err := db.CreateKnowledge(ctx, &store.Knowledge{
		Kind: store.KnowledgeFAQ, Title: "redaman tinggi", Body: "cek konektor",
		Status: store.KnowledgeApproved, Source: "operator",
	}); err != nil {
		t.Fatal(err)
	}

	calls := 0
	aiSrv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		calls++
		w.Header().Set("Content-Type", "application/json")
		_, _ = io.WriteString(w, `{"choices":[{"message":{"content":"ngopi dulu lah\nrame ya hari ini\nsinyal aman semua"}}]}`)
	}))
	defer aiSrv.Close()
	srv.ai = ai.New(aiSrv.URL, "kunci-uji", "model-uji", slog.New(slog.NewTextHandler(io.Discard, nil)))

	first := srv.agentChatter(ctx)
	if len(first) == 0 {
		t.Fatal("harus menghasilkan obrolan dari AI")
	}
	if calls != 1 {
		t.Fatalf("AI dipanggil %d kali, mau 1", calls)
	}

	// Panggilan kedua dengan topik sama → dari cache, AI tidak dipanggil lagi.
	second := srv.agentChatter(ctx)
	if calls != 1 {
		t.Fatalf("panggilan kedua harus dari cache, AI dipanggil %d kali", calls)
	}
	if len(second) != len(first) {
		t.Fatalf("cache harus mengembalikan kumpulan yang sama: %v vs %v", first, second)
	}
}
