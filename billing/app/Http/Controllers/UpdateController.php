<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\LicenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

class UpdateController extends Controller
{
    private const DEFAULT_GITHUB_REPO = 'https://github.com/rglprnm/skynet-billing.git';

    private string $versionFile;

    public function __construct()
    {
        $this->versionFile = base_path('version.txt');
    }

    // -------------------------------------------------------------------------
    // Mode "host-managed" (deployment Docker Compose)
    //
    // Di Docker, kode billing & myasistant di-bake ke dalam image saat build dan
    // filesystem container ter-reset tiap recreate. Jadi menyalin file ke dalam
    // container TIDAK bertahan dan tidak bisa menyentuh myasistant (container Go
    // terpisah). Maka update sebenarnya (git pull + docker compose up -d --build)
    // dijalankan oleh updater di HOST (update.sh). Tombol di UI cukup menitipkan
    // permintaan lewat folder penghubung yang di-bind-mount: ./docker/update-signal.
    //
    // Mode ini aktif otomatis bila folder penghubung itu ada (hanya ada di Docker).

    private function signalDir(): ?string
    {
        $dir = storage_path('app/update-signal');
        return is_dir($dir) ? $dir : null;
    }

    private function hostMode(): bool
    {
        return $this->signalDir() !== null;
    }

    private function githubRepoRaw(): string
    {
        return trim((string) Setting::get(
            'update_github_repo',
            env('UPDATE_GITHUB_REPO', self::DEFAULT_GITHUB_REPO)
        ));
    }

    private function githubRepo(): string
    {
        $repo = $this->githubRepoRaw();

        if (preg_match('~github\.com[:/]+([^/]+)/([^/]+?)(?:\.git)?/?$~i', $repo, $m)) {
            return "{$m[1]}/{$m[2]}";
        }

        return trim(preg_replace('~\.git$~i', '', $repo), '/');
    }

    private function repoUrl(): string
    {
        return 'https://github.com/' . $this->githubRepo();
    }

    private function branch(): string
    {
        return 'main';
    }

    private function githubToken(): ?string
    {
        $token = trim((string) Setting::getSecret(
            'update_github_token',
            env('UPDATE_GITHUB_TOKEN', '')
        ));

        return $token !== '' ? $token : null;
    }

    private function githubHeaders(): array
    {
        $headers = [
            'Accept'     => 'application/vnd.github+json',
            'User-Agent' => 'billing-isp-app',
        ];
        if ($token = $this->githubToken()) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        return $headers;
    }

    /**
     * Samakan format versi sebelum dibandingkan: buang awalan 'v' pada tag
     * (v1.0.5 → 1.0.5) supaya "versi terpasang" (ditulis update.sh sbg 'v1.0.5')
     * cocok dengan versi dari GitHub API ('1.0.5'). Nilai 'dev-<sha>' dibiarkan.
     */
    private function normalizeVersion(string $v): string
    {
        $v = trim($v);
        if (preg_match('/^v\d/i', $v)) {
            $v = ltrim($v, 'vV');
        }
        return $v;
    }

    private function hasUpdate(string $current, string $latest): bool
    {
        $current = $this->normalizeVersion($current);
        $latest  = $this->normalizeVersion($latest);

        if ($current === '' || $latest === '') {
            return false;
        }

        // Branch fallback uses versions like dev-abcdef0; compare by equality.
        if (str_starts_with($current, 'dev-') || str_starts_with($latest, 'dev-')) {
            return $current !== $latest;
        }

        // Hanya "ada update" bila versi GitHub BENAR-BENAR lebih baru.
        // Kalau sama (sudah terpasang) → false → UI tandai "sudah terbaru".
        return version_compare($latest, $current, '>');
    }

    // -------------------------------------------------------------------------
    // Progress tracking

    private function progressFile(): string
    {
        // Mode host: progress ditulis & dibaca lewat folder penghubung (bind mount),
        // sehingga tetap terbaca UI walau container app/web di-recreate saat rebuild.
        if ($dir = $this->signalDir()) {
            return $dir . '/progress.json';
        }
        return storage_path('app/update_progress.json');
    }

    private function writeProgress(int $percent, string $message, string $status = 'running'): void
    {
        // JANGAN pernah melempar exception dari sini. File progress berada di
        // bind mount yang bisa milik root (www-data gagal tulis) — tanpa @,
        // warning file_put_contents diubah Laravel jadi ErrorException → 500
        // saat tombol Update diklik. Gagal tulis progress bukan hal fatal.
        @file_put_contents($this->progressFile(), json_encode([
            'percent' => $percent,
            'message' => $message,
            'status'  => $status,
        ]));
    }

    public function progress()
    {
        $file = $this->progressFile();
        if (!is_file($file)) {
            return response()->json(['percent' => 0, 'message' => 'Idle', 'status' => 'idle']);
        }
        $raw  = @file_get_contents($file);
        $data = $raw ? json_decode($raw, true) : null;
        return response()->json($data ?: ['percent' => 0, 'message' => '', 'status' => 'idle']);
    }

    // -------------------------------------------------------------------------

    /**
     * Halaman flowchart sistem — menampilkan alur seluruh fitur aplikasi
     * (login → multi-company → semua portal & modul) dengan diagram Mermaid.
     */
    public function flowchart()
    {
        return view('update.flowchart');
    }

    public function index()
    {
        $licenseStatus  = app(LicenseService::class)->status();
        $currentVersion = $this->currentVersion();
        $repo           = $this->githubRepo();
        $repoInput      = $this->githubRepoRaw();
        $branch         = $this->branch();
        // Token TIDAK pernah dikirim ke browser — view hanya tahu "tersimpan" + 4 karakter akhir.
        $tokenPlain     = $this->githubToken() ?? '';
        $hasToken       = $tokenPlain !== '';
        $tokenInput     = $hasToken ? '••••' . mb_substr($tokenPlain, -4) : '';
        unset($tokenPlain);
        $repoUrl        = $this->repoUrl();

        return view('update.index', compact(
            'currentVersion',
            'repo',
            'repoInput',
            'branch',
            'tokenInput',
            'hasToken',
            'repoUrl',
            'licenseStatus'
        ));
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'update_github_repo'   => 'required|string|max:255',
            'update_github_token'  => 'nullable|string|max:255',
            'license_github_repo'  => 'nullable|string|max:255',
        ]);

        Setting::set(
            'update_github_repo',
            trim($data['update_github_repo']),
            'Update GitHub Repository',
            'text',
            'update'
        );

        // Hanya ditulis bila field ada di form, agar form lain tidak mengosongkannya.
        if ($request->has('license_github_repo')) {
            Setting::set('license_github_repo', trim((string) ($data['license_github_repo'] ?? '')), 'Repository Lisensi GitHub', 'text', 'update');
        }

        // Token rahasia: kolom kosong = pertahankan token lama (token tak pernah ditampilkan
        // ulang di form). Disimpan terenkripsi.
        $newToken = trim((string) ($data['update_github_token'] ?? ''));
        if ($newToken !== '') {
            Setting::setSecret('update_github_token', $newToken, 'Update GitHub Token', 'update');
        }

        app(LicenseService::class)->clearCache();

        return redirect()->route('update.index')->with('success', 'Pengaturan sumber update berhasil disimpan.');
    }

    public function saveLicenseCode(Request $request)
    {
        $data = $request->validate([
            'license_code' => 'required|string|max:255',
        ]);

        Setting::setSecret('update_github_token', $data['license_code'], 'Update GitHub Token', 'update');

        app(LicenseService::class)->clearCache();

        return redirect()->route('update.index')->with('success', 'License Code berhasil disimpan.');
    }

    public function check()
    {
        if ($this->githubRepo() === '') {
            return response()->json([
                'error'   => 'Repository GitHub belum dikonfigurasi dengan benar di UPDATE_GITHUB_REPO.',
                'current' => $this->currentVersion(),
                'latest'  => null,
                'has_update' => false,
            ]);
        }

        $current = $this->currentVersion();
        $latest  = $this->fetchLatestRelease();

        if (!$latest || !empty($latest['error'])) {
            return response()->json([
                'error'      => $latest['error'] ?? 'Tidak dapat mengambil informasi versi dari GitHub. Periksa token dan koneksi internet server.',
                'current'    => $current,
                'latest'     => null,
                'has_update' => false,
            ]);
        }

        return response()->json([
            'current'      => $current,
            'latest'       => $latest['version'],
            'has_update'   => $this->hasUpdate($current, $latest['version']),
            'changelog'    => $latest['changelog'] ?? null,
            'download_url' => $latest['zip_url']   ?? null,
            'published'    => $latest['published']  ?? null,
        ]);
    }

    public function update(Request $request)
    {
        set_time_limit(300);

        $this->writeProgress(5, 'Mengambil informasi update dari GitHub...');

        $latest = $this->fetchLatestRelease();

        if (!$latest || !empty($latest['error'])) {
            $message = $latest['error'] ?? 'Tidak dapat mengambil informasi update terbaru dari GitHub.';
            $this->writeProgress(0, $message, 'error');
            return response()->json(['success' => false, 'message' => $message]);
        }

        $current = $this->currentVersion();
        if (!$this->hasUpdate($current, $latest['version'])) {
            $this->writeProgress(100, 'Aplikasi sudah versi terbaru (' . $current . ').', 'done');
            return response()->json(['success' => false, 'message' => 'Aplikasi sudah menggunakan versi terbaru (' . $current . ').']);
        }

        // Mode Docker: tidak menyalin file di dalam container (tidak bertahan +
        // tidak menyentuh myasistant). Titipkan permintaan ke updater host; ia
        // yang menjalankan git pull + docker compose up -d --build (billing &
        // myasistant). UI lanjut memantau progress.json yang ditulis host updater.
        if ($this->hostMode()) {
            return $this->requestHostUpdate($latest['version']);
        }

        $zipUrl  = $latest['zip_url'];
        $tmpZip  = storage_path('app/update_tmp.zip');
        $tmpDir  = storage_path('app/update_tmp_extract');

        // Step: Download
        $this->writeProgress(10, 'Mengunduh file update dari GitHub...');
        try {
            $this->downloadFile($zipUrl, $tmpZip);
        } catch (\Throwable $e) {
            $this->writeProgress(0, 'Gagal mengunduh: ' . $e->getMessage(), 'error');
            return response()->json(['success' => false, 'message' => 'Gagal mengunduh file update: ' . $e->getMessage()]);
        }

        // Step: Extract
        $this->writeProgress(40, 'Mengekstrak file zip...');
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip) !== true) {
            @unlink($tmpZip);
            $this->writeProgress(0, 'Gagal membuka file zip.', 'error');
            return response()->json(['success' => false, 'message' => 'Gagal membuka file zip update.']);
        }

        if (is_dir($tmpDir)) {
            $this->deleteDirectory($tmpDir);
        }
        $zip->extractTo($tmpDir);
        $zip->close();
        @unlink($tmpZip);

        // GitHub zips extract into a subfolder like "repo-tag/"
        $extractedDirs = glob($tmpDir . '/*', GLOB_ONLYDIR);
        $sourceDir = count($extractedDirs) === 1 ? $extractedDirs[0] : $tmpDir;

        // Step: Copy files
        $this->writeProgress(60, 'Menyalin file ke direktori aplikasi...');
        $protected = ['.env', 'storage', 'vendor', 'public/storage', 'public/hot'];
        try {
            $this->copyDirectory($sourceDir, base_path(), $protected);
        } catch (\Throwable $e) {
            $this->deleteDirectory($tmpDir);
            $this->writeProgress(0, 'Gagal menyalin file: ' . $e->getMessage(), 'error');
            return response()->json(['success' => false, 'message' => 'Gagal menyalin file: ' . $e->getMessage()]);
        }

        // Step: Cleanup
        $this->writeProgress(80, 'Membersihkan file sementara...');
        $this->deleteDirectory($tmpDir);

        // Update version file
        file_put_contents($this->versionFile, $latest['version']);

        // Remove migration lock so autoMigrate runs on next request
        foreach (glob(storage_path('app/.migrated_*')) as $lock) {
            @unlink($lock);
        }

        // Step: Clear caches
        $this->writeProgress(90, 'Membersihkan cache aplikasi...');
        try {
            Artisan::call('config:clear');
            Artisan::call('view:clear');
            Artisan::call('route:clear');
        } catch (\Throwable $e) {}

        $this->writeProgress(100, 'Update ke versi ' . $latest['version'] . ' berhasil!', 'done');

        return response()->json([
            'success' => true,
            'message' => 'Aplikasi berhasil diperbarui ke versi ' . $latest['version'] . '. Migrasi database akan berjalan otomatis.',
            'version' => $latest['version'],
        ]);
    }

    /**
     * Mode Docker: titipkan permintaan update ke updater host (update.sh).
     *
     * Menulis file penanda request.json ke folder penghubung. Updater host
     * (cron `update.sh --watch-once`, tiap menit) mendeteksinya lalu menjalankan
     * git pull + docker compose up -d --build untuk billing & myasistant, sambil
     * menulis progress.json yang terus dipantau UI. Respons di sini bersifat
     * async: UI tidak reload sekarang, melainkan menunggu progress "done".
     */
    private function requestHostUpdate(string $version)
    {
        $dir = $this->signalDir();

        $payload = json_encode([
            'version'      => $version,
            'requested_at' => now()->toIso8601String(),
            'requested_by' => request()->user()?->id,
        ], JSON_PRETTY_PRINT);

        $ok = @file_put_contents($dir . '/request.json', $payload) !== false;
        if (!$ok) {
            $this->writeProgress(0, 'Gagal menulis permintaan update ke folder penghubung (cek izin ./docker/update-signal).', 'error');
            return response()->json([
                'success' => false,
                'message' => 'Gagal menitipkan permintaan update ke updater host. Pastikan folder ./docker/update-signal dapat ditulis.',
            ]);
        }

        $this->writeProgress(8, 'Permintaan update dikirim. Menunggu updater host menjalankan git pull + build...');

        return response()->json([
            'success' => true,
            'async'   => true,   // UI: jangan reload sekarang; pantau progress sampai "done".
            'message' => 'Permintaan update ke versi ' . $version . ' dikirim ke updater host. '
                       . 'Proses berjalan di latar belakang (maks ~1 menit untuk mulai), '
                       . 'billing & myasistant akan dibangun ulang. Progres tampil di bawah.',
            'version' => $version,
        ]);
    }

    // -------------------------------------------------------------------------

    private function currentVersion(): string
    {
        // Mode host: versi terpasang = hasil pull terakhir (ditulis update.sh).
        // Ini menutup "loop versi": setelah update, currentVersion == versi GitHub
        // sehingga tombol kembali menampilkan "sudah terbaru".
        // Bila kode di-deploy langsung dari branch (tanpa update.sh), current_version bisa
        // tertinggal → ambil yang lebih baru dari keduanya agar UI tidak menawarkan "update"
        // yang sebenarnya downgrade ke rilis lama.
        $code = $this->normalizeVersion(
            file_exists($this->versionFile)
                ? trim((string) @file_get_contents($this->versionFile))
                : '0.0.0'
        );

        if ($dir = $this->signalDir()) {
            $vf = $dir . '/current_version';
            if (is_file($vf)) {
                $v = $this->normalizeVersion(trim((string) @file_get_contents($vf)));
                if ($v !== '' && (str_starts_with($v, 'dev-') || str_starts_with($code, 'dev-')
                    || version_compare($v, $code, '>='))) {
                    return $v;
                }
            }
        }

        return $code;
    }

    private function fetchLatestRelease(): ?array
    {
        $repoStatus = $this->fetchRepoStatus();
        if (!$repoStatus['ok']) {
            // Repo privat tanpa token: updater host membaca tag lewat git (deploy key SSH)
            // dan menitipkan hasilnya di latest.json — pakai itu bila ada.
            return $this->hostLatestRelease() ?? [
                'error' => $repoStatus['error'],
            ];
        }

        try {
            $response = Http::withHeaders($this->githubHeaders())
                ->timeout(10)
                ->get("https://api.github.com/repos/{$this->githubRepo()}/releases/latest");

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'version'   => ltrim($data['tag_name'] ?? '', 'v'),
                    'tag'       => $data['tag_name'] ?? '',
                    'changelog' => $data['body'] ?? null,
                    'zip_url'   => $data['zipball_url'] ?? null,
                    'published' => $data['published_at'] ?? null,
                ];
            }

            // Belum ada GitHub Release — coba RILIS berupa tag biasa dulu,
            // baru jatuh ke commit terakhir branch (dev-<sha>).
            if ($response->status() === 404) {
                return $this->fetchLatestTag() ?? $this->fetchBranchInfo();
            }

            return [
                'error' => $this->githubApiError($response, 'Tidak dapat mengambil release terbaru dari GitHub.'),
            ];
        } catch (\Throwable $e) {
            return [
                'error' => 'Tidak dapat menghubungi GitHub: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Rilis terbaru menurut updater host (update.sh menulis update-signal/latest.json dari
     * `git ls-remote --tags`, memakai kredensial git host mis. deploy key). Dipakai bila
     * GitHub API tidak bisa dibaca (repo privat tanpa token). Data > 1 hari dianggap basi.
     * Sekaligus menitipkan check.json agar host menyegarkan data di menit berikutnya.
     */
    private function hostLatestRelease(): ?array
    {
        $dir = $this->signalDir();
        if (!$dir) return null;

        @file_put_contents($dir . '/check.json', json_encode(['requested_at' => now()->toIso8601String()]));

        $file = $dir . '/latest.json';
        if (!is_file($file) || filemtime($file) < time() - 86400) return null;

        $data = json_decode((string) @file_get_contents($file), true);
        $tag  = is_array($data) ? (string) ($data['tag'] ?? '') : '';
        if ($tag === '') return null;

        return [
            'version'   => ltrim($tag, 'v'),
            'tag'       => $tag,
            'changelog' => 'Rilis ' . $tag,
            'zip_url'   => null,   // host mode: update via git di host, bukan zip
            'published' => $data['checked_at'] ?? null,
        ];
    }

    /**
     * Ambil RILIS terbaru berupa tag biasa (bukan GitHub Release object).
     * Dipakai ketika repo belum punya "Release" tapi sudah diberi tag versi
     * (mis. v1.0.4) — sejalan dengan update.sh yang checkout tag terakhir.
     */
    private function fetchLatestTag(): ?array
    {
        try {
            $response = Http::withHeaders($this->githubHeaders())
                ->timeout(10)
                ->get("https://api.github.com/repos/{$this->githubRepo()}/tags", ['per_page' => 1]);

            if ($response->successful()) {
                $tags = $response->json();
                if (is_array($tags) && !empty($tags[0]['name'])) {
                    $tag = $tags[0]['name'];
                    return [
                        'version'   => ltrim($tag, 'v'),
                        'tag'       => $tag,
                        'changelog' => 'Rilis ' . $tag,
                        'zip_url'   => "https://api.github.com/repos/{$this->githubRepo()}/zipball/{$tag}",
                        'published' => null,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Diamkan — pemanggil akan fallback ke commit branch.
        }

        return null;
    }

    private function fetchBranchInfo(): ?array
    {
        try {
            $response = Http::withHeaders($this->githubHeaders())
                ->timeout(10)
                ->get("https://api.github.com/repos/{$this->githubRepo()}/commits/{$this->branch()}");

            if ($response->successful()) {
                $data = $response->json();
                $sha  = substr($data['sha'] ?? '', 0, 7);
                return [
                    'version'   => 'dev-' . $sha,
                    'tag'       => $sha,
                    'changelog' => $data['commit']['message'] ?? null,
                    'zip_url'   => "https://api.github.com/repos/{$this->githubRepo()}/zipball/{$this->branch()}",
                    'published' => $data['commit']['committer']['date'] ?? null,
                ];
            }

            if ($response->status() === 404) {
                return [
                    'error' => "Branch '{$this->branch()}' tidak ditemukan di repo {$this->githubRepo()}.",
                ];
            }
        } catch (\Throwable $e) {}

        return [
            'error' => 'Tidak dapat mengambil commit terbaru dari GitHub.',
        ];
    }

    private function fetchRepoStatus(): array
    {
        try {
            $response = Http::withHeaders($this->githubHeaders())
                ->timeout(10)
                ->get("https://api.github.com/repos/{$this->githubRepo()}");

            if ($response->successful()) {
                return ['ok' => true, 'data' => $response->json()];
            }

            if ($response->status() === 404) {
                return [
                    'ok'    => false,
                    'error' => "Repo GitHub {$this->githubRepo()} tidak ditemukan atau token belum memiliki akses ke repo tersebut.",
                ];
            }

            return [
                'ok'    => false,
                'error' => $this->githubApiError($response, 'Tidak dapat membaca informasi repository dari GitHub.'),
            ];
        } catch (\Throwable $e) {
            return [
                'ok'    => false,
                'error' => 'Tidak dapat menghubungi GitHub: ' . $e->getMessage(),
            ];
        }
    }

    private function githubApiError($response, string $fallback): string
    {
        $message = $response->json('message');

        if ($response->status() === 401) {
            return 'Token GitHub tidak valid atau sudah kedaluwarsa.';
        }

        if ($response->status() === 403 && is_string($message) && str_contains(strtolower($message), 'rate limit')) {
            return 'Batas akses GitHub API tercapai. Gunakan token GitHub atau coba lagi beberapa saat.';
        }

        if ($response->status() === 403) {
            return 'GitHub menolak permintaan ini. Pastikan token memiliki izin membaca repository.';
        }

        return is_string($message) && $message !== '' ? $message : $fallback;
    }

    private function downloadFile(string $url, string $destination): void
    {
        $fp = fopen($destination, 'w');
        if (!$fp) {
            throw new \RuntimeException("Tidak dapat membuat file: {$destination}");
        }

        $headers = ['User-Agent: billing-isp-app', 'Accept: application/vnd.github+json'];
        if ($token = $this->githubToken()) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE            => $fp,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 5,
            CURLOPT_TIMEOUT         => 120,
            CURLOPT_USERAGENT       => 'billing-isp-app',
            CURLOPT_SSL_VERIFYPEER  => false,
            CURLOPT_HTTPHEADER      => $headers,
        ]);

        $ok = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if (!$ok || $httpCode >= 400) {
            @unlink($destination);
            throw new \RuntimeException("Download gagal, HTTP {$httpCode}");
        }
    }

    private function copyDirectory(string $src, string $dst, array $protected): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $relativePath = str_replace($src . DIRECTORY_SEPARATOR, '', $item->getPathname());
            $relativePath = str_replace('\\', '/', $relativePath);

            // Skip protected paths
            foreach ($protected as $prot) {
                if ($relativePath === $prot || str_starts_with($relativePath, $prot . '/')) {
                    continue 2;
                }
            }

            $target = $dst . DIRECTORY_SEPARATOR . $relativePath;

            if ($item->isDir()) {
                if (!is_dir($target)) {
                    mkdir($target, 0755, true);
                }
            } else {
                $dir = dirname($target);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                copy($item->getPathname(), $target);
            }
        }
    }

    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) return;
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
