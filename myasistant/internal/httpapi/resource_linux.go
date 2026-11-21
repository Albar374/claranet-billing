//go:build linux

package httpapi

import (
	"bufio"
	"os"
	"strconv"
	"strings"
	"syscall"
	"time"
)

// readHostResources reads real host metrics on Linux: memory, uptime and load
// from sysinfo(2), disk from statfs(2) on "/", and CPU% from two /proc/stat
// samples. Each read degrades on its own — a failure leaves that field zero
// rather than failing the whole snapshot.
func readHostResources() hostResources {
	hr := hostResources{Available: true}

	var si syscall.Sysinfo_t
	if err := syscall.Sysinfo(&si); err == nil {
		unit := uint64(si.Unit)
		if unit == 0 {
			unit = 1
		}
		hr.MemTotal = uint64(si.Totalram) * unit
		free := (uint64(si.Freeram) + uint64(si.Bufferram)) * unit
		if free > hr.MemTotal {
			free = hr.MemTotal
		}
		hr.MemUsed = hr.MemTotal - free
		hr.Uptime = uint64(si.Uptime)
		const scale = 65536.0 // sysinfo loads are fixed-point (1<<16)
		hr.Load1 = float64(si.Loads[0]) / scale
		hr.Load5 = float64(si.Loads[1]) / scale
		hr.Load15 = float64(si.Loads[2]) / scale
	}

	// MemAvailable from /proc/meminfo is a truer "free" than Freeram+Bufferram
	// (it accounts for reclaimable cache), so prefer it when present.
	if avail, total, ok := meminfoAvailable(); ok && total > 0 {
		hr.MemTotal = total
		if avail > total {
			avail = total
		}
		hr.MemUsed = total - avail
	}

	var st syscall.Statfs_t
	if err := syscall.Statfs("/", &st); err == nil {
		bs := uint64(st.Bsize)
		hr.DiskTotal = st.Blocks * bs
		hr.DiskUsed = (st.Blocks - st.Bavail) * bs
	}

	hr.CPUPercent = cpuPercent(200 * time.Millisecond)
	return hr
}

// meminfoAvailable returns MemAvailable and MemTotal in bytes from /proc/meminfo.
func meminfoAvailable() (avail, total uint64, ok bool) {
	f, err := os.Open("/proc/meminfo")
	if err != nil {
		return 0, 0, false
	}
	defer f.Close()
	sc := bufio.NewScanner(f)
	var haveA, haveT bool
	for sc.Scan() {
		line := sc.Text()
		if v, yes := meminfoKB(line, "MemAvailable:"); yes {
			avail, haveA = v, true
		} else if v, yes := meminfoKB(line, "MemTotal:"); yes {
			total, haveT = v, true
		}
		if haveA && haveT {
			break
		}
	}
	return avail, total, haveA && haveT
}

func meminfoKB(line, key string) (uint64, bool) {
	if !strings.HasPrefix(line, key) {
		return 0, false
	}
	fields := strings.Fields(strings.TrimPrefix(line, key))
	if len(fields) == 0 {
		return 0, false
	}
	n, err := strconv.ParseUint(fields[0], 10, 64)
	if err != nil {
		return 0, false
	}
	return n * 1024, true // /proc/meminfo is in kB
}

// cpuPercent samples /proc/stat twice dt apart and returns busy% across all CPUs.
func cpuPercent(dt time.Duration) float64 {
	idle1, total1, ok1 := cpuSample()
	if !ok1 {
		return 0
	}
	time.Sleep(dt)
	idle2, total2, ok2 := cpuSample()
	if !ok2 || total2 <= total1 {
		return 0
	}
	dTotal := float64(total2 - total1)
	dIdle := float64(idle2 - idle1)
	busy := (dTotal - dIdle) / dTotal * 100
	if busy < 0 {
		busy = 0
	}
	if busy > 100 {
		busy = 100
	}
	return busy
}

// cpuSample returns idle (idle+iowait) and total jiffies from the aggregate cpu line.
func cpuSample() (idle, total uint64, ok bool) {
	f, err := os.Open("/proc/stat")
	if err != nil {
		return 0, 0, false
	}
	defer f.Close()
	sc := bufio.NewScanner(f)
	for sc.Scan() {
		line := sc.Text()
		if !strings.HasPrefix(line, "cpu ") {
			continue
		}
		for i, fld := range strings.Fields(line)[1:] {
			v, err := strconv.ParseUint(fld, 10, 64)
			if err != nil {
				continue
			}
			total += v
			if i == 3 || i == 4 { // idle, iowait
				idle += v
			}
		}
		return idle, total, true
	}
	return 0, 0, false
}
