//go:build !linux

package httpapi

// readHostResources is a stub on non-Linux platforms (a developer's machine).
// The deploy target is Linux, where the real implementation in
// resource_linux.go runs; here it just reports that host metrics are
// unavailable so the build and tests stay green.
func readHostResources() hostResources {
	return hostResources{Available: false, Note: "Info resource hanya tersedia di server Linux."}
}
