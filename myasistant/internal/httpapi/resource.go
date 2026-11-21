package httpapi

import (
	"math"
	"net/http"
	"os"
	"runtime"
)

// hostResources is one snapshot of the machine the server runs on. It is filled
// by readHostResources, which has a real Linux implementation (the deploy
// target) and a stub for every other platform (a developer's Mac) so the build
// and tests stay green everywhere. Available == false means this build cannot
// read host metrics, and the page says so instead of showing zeros as if real.
type hostResources struct {
	Available  bool
	Note       string
	CPUPercent float64
	MemTotal   uint64
	MemUsed    uint64
	DiskTotal  uint64
	DiskUsed   uint64
	Uptime     uint64 // seconds since boot
	Load1      float64
	Load5      float64
	Load15     float64
}

// apiResourceInfo answers GET /api/resource: the VPS's own CPU, memory, disk,
// uptime and load, plus this process's goroutine count and Go heap. Read-only;
// it inherits the session + read-only guard from its route group.
func (s *Server) apiResourceInfo(w http.ResponseWriter, r *http.Request) {
	hr := readHostResources()

	var ms runtime.MemStats
	runtime.ReadMemStats(&ms)
	host, _ := os.Hostname()

	writeJSON(w, http.StatusOK, map[string]any{
		"available":      hr.Available,
		"note":           hr.Note,
		"hostname":       host,
		"num_cpu":        runtime.NumCPU(),
		"goroutines":     runtime.NumGoroutine(),
		"go_heap_bytes":  ms.Alloc,
		"go_sys_bytes":   ms.Sys,
		"cpu_percent":    round1(hr.CPUPercent),
		"mem_total":      hr.MemTotal,
		"mem_used":       hr.MemUsed,
		"mem_percent":    round1(resPercent(hr.MemUsed, hr.MemTotal)),
		"disk_total":     hr.DiskTotal,
		"disk_used":      hr.DiskUsed,
		"disk_percent":   round1(resPercent(hr.DiskUsed, hr.DiskTotal)),
		"uptime_seconds": hr.Uptime,
		"load_1":         round2(hr.Load1),
		"load_5":         round2(hr.Load5),
		"load_15":        round2(hr.Load15),
	})
}

func resPercent(used, total uint64) float64 {
	if total == 0 {
		return 0
	}
	return float64(used) / float64(total) * 100
}

func round1(f float64) float64 { return math.Round(f*10) / 10 }
func round2(f float64) float64 { return math.Round(f*100) / 100 }
