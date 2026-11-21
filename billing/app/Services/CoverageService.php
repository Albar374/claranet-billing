<?php

namespace App\Services;

use App\Models\Odp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cek coverage untuk portal sales: dari satu titik (GPS / pin / link Maps / koordinat)
 * cari ODP terdekat (infrastruktur SHARED, pin mysql) dan pelanggan terdekat (tabel
 * customers terpisah per DB → digabung A+B untuk shared staff).
 *
 * Privasi: nama pelanggan DISENSOR di server (nama asli tak pernah dikirim ke browser);
 * yang dikirim hanya nama tersensor, jarak, redaman, ODP, status layanan, dan koordinat
 * untuk penanda peta (dibulatkan 4 desimal ≈ 11 m).
 */
class CoverageService
{
    public const ODP_LIMIT      = 5;
    public const CUSTOMER_LIMIT = 10;

    /** Ambang jarak (meter) ke ODP terdekat yang masih punya port kosong. */
    public const COVERED_METERS  = 250;
    public const NEARBY_METERS   = 500;

    /** Ambang redaman (dBm) — sama dengan warna redaman di tiket/laporan. */
    public const RX_GOOD = -24;
    public const RX_WARN = -26;
    public const RX_BAD  = -28;

    /**
     * @param string[] $connections koneksi DB pelanggan yang boleh dibaca
     */
    public function check(float $lat, float $lng, array $connections): array
    {
        $odps      = $this->nearestOdps($lat, $lng, $connections);
        $customers = $this->nearestCustomers($lat, $lng, $connections);

        $status = $this->verdict($odps);

        return [
            'titik'       => ['lat' => round($lat, 7), 'lng' => round($lng, 7)],
            'status'      => $status,
            // Kesimpulan yang sudah dirangkai beserta buktinya. Ada karena
            // pemakai kedua layanan ini adalah bot WhatsApp, yang harus
            // menjawab "tercover atau tidak" dalam satu kalimat — dan
            // kesimpulan yang disusun model sendiri dari 15 baris angka
            // adalah kesimpulan yang bisa salah tanpa ketahuan. Portal sales
            // tetap memakai `status`; kunci ini tambahan, bukan pengganti.
            'rekomendasi' => $this->rekomendasi($status, $odps, $customers),
            'odps'        => $odps,
            'customers'   => $customers,
        ];
    }

    /**
     * Kesimpulan satu kalimat + bukti yang mendasarinya.
     *
     * Bukti dipisah dari kesimpulan dengan sengaja: yang menentukan tercover
     * atau tidak adalah ODP berport kosong terdekat (itu `status`), sementara
     * pelanggan di sekitar dan redamannya menjawab pertanyaan lain yang
     * selalu menyusul — "di sana sudah ada pelanggan belum, dan sinyalnya
     * bagus tidak". Keduanya sering bertolak belakang: ODP dekat tetapi
     * redaman tetangganya buruk berarti pemasangan bisa, hasilnya belum tentu
     * bagus, dan itu harus terbaca.
     */
    private function rekomendasi(array $status, array $odps, array $customers): array
    {
        $terdekat  = $odps[0] ?? null;
        $berpori   = collect($odps)->first(fn ($o) => $o['sisa'] === null || $o['sisa'] > 0);

        // Hanya pelanggan yang benar-benar di sekitar titik yang jadi bukti;
        // pelanggan 3 km jauhnya tidak mengatakan apa pun tentang titik ini.
        $sekitar = collect($customers)->filter(fn ($c) => $c['jarak'] <= self::NEARBY_METERS);
        $rx      = $sekitar->pluck('rx')->filter(fn ($v) => $v !== null)->values();

        $bukti = [];
        if ($terdekat) {
            $bukti[] = "ODP terdekat {$terdekat['nama']} ±{$terdekat['jarak']} m"
                     . ($terdekat['sisa'] === null ? ' (kapasitas tidak tercatat)'
                        : ($terdekat['sisa'] > 0 ? ", sisa {$terdekat['sisa']} port" : ', port penuh'));
        }
        if ($berpori && $terdekat && $berpori['id'] !== $terdekat['id']) {
            $bukti[] = "ODP berport kosong terdekat {$berpori['nama']} ±{$berpori['jarak']} m, sisa {$berpori['sisa']} port";
        }
        if ($sekitar->isNotEmpty()) {
            $aktif = $sekitar->where('status', 'Aktif')->count();
            $bukti[] = $sekitar->count() . ' pelanggan dalam ' . self::NEARBY_METERS . ' m'
                     . ($aktif === $sekitar->count() ? ' (semuanya aktif)' : " ({$aktif} aktif)");
        } else {
            $bukti[] = 'Belum ada pelanggan terdaftar dalam ' . self::NEARBY_METERS . ' m dari titik ini';
        }
        if ($rx->isNotEmpty()) {
            $avg = round($rx->avg(), 2);
            // "Terburuk/terbaik", bukan "terendah/tertinggi". Redaman makin
            // negatif makin jelek, jadi "terendah -25.5 dBm" terbaca sebagai
            // yang paling ringan padahal justru yang paling parah.
            $bukti[] = 'Redaman pelanggan sekitar rata-rata ' . $avg . ' dBm ('
                     . $this->rxLevel($avg) . '), terburuk ' . round($rx->min(), 2)
                     . ' dBm, terbaik ' . round($rx->max(), 2) . ' dBm';
        } else {
            $bukti[] = 'Redaman pelanggan sekitar belum tercatat';
        }

        // Tindakan menyusul kesimpulan, bukan menggantikannya: yang membaca
        // ini perlu tahu langkah berikutnya, bukan hanya vonisnya.
        $tindakan = match ($status['kode']) {
            'tercover' => 'Bisa dijadwalkan pemasangan.',
            'survei'   => 'Perlu survei teknisi dulu untuk memastikan jarak tarikan dan rute kabel.',
            'penuh'    => 'Port habis di sekitar sini — perlu penambahan ODP atau ODP lain yang lebih jauh.',
            default    => 'Belum bisa dipasang dari jaringan yang ada sekarang.',
        };

        return [
            'kode'     => $status['kode'],
            'label'    => $status['label'],
            'ringkas'  => $status['label'] . '. ' . $status['pesan'],
            'bukti'    => $bukti,
            'tindakan' => $tindakan,
        ];
    }

    /** Ekspresi jarak haversine (meter) di MySQL; binding: lat, lat, lng. */
    private function distanceSql(string $latCol = 'latitude', string $lngCol = 'longitude'): string
    {
        return "6371000 * 2 * ASIN(SQRT(POW(SIN(RADIANS({$latCol} - ?) / 2), 2)"
             . " + COS(RADIANS(?)) * COS(RADIANS({$latCol})) * POW(SIN(RADIANS({$lngCol} - ?) / 2), 2)))";
    }

    private function nearestOdps(float $lat, float $lng, array $connections): array
    {
        $odps = Odp::query()
            ->where('is_active', true)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->select(['id', 'name', 'address', 'latitude', 'longitude', 'capacity'])
            ->selectRaw($this->distanceSql() . ' AS distance', [$lat, $lat, $lng])
            ->orderBy('distance')
            ->limit(self::ODP_LIMIT)
            ->get();
        if ($odps->isEmpty()) return [];

        // Port terpakai & rata-rata redaman pelanggan per ODP, dijumlah lintas DB.
        $ids = $odps->pluck('id')->all();
        $used = []; $rxSum = []; $rxCount = [];
        foreach ($connections as $conn) {
            try {
                $rows = DB::connection($conn)->table('customers')
                    ->whereIn('odp_id', $ids)
                    ->where('status', '!=', 'inactive') // off permanen tidak memakai port
                    ->groupBy('odp_id')
                    ->selectRaw('odp_id, COUNT(*) AS used, SUM(COALESCE(rx_last, rx_initial)) AS rx_sum, COUNT(COALESCE(rx_last, rx_initial)) AS rx_count')
                    ->get();
            } catch (\Throwable $e) {
                Log::warning("Cek coverage: hitung port ODP di {$conn} gagal: " . $e->getMessage());
                continue;
            }
            foreach ($rows as $r) {
                $used[$r->odp_id]    = ($used[$r->odp_id] ?? 0) + (int) $r->used;
                $rxSum[$r->odp_id]   = ($rxSum[$r->odp_id] ?? 0) + (float) $r->rx_sum;
                $rxCount[$r->odp_id] = ($rxCount[$r->odp_id] ?? 0) + (int) $r->rx_count;
            }
        }

        return $odps->map(function ($o) use ($used, $rxSum, $rxCount) {
            $u   = $used[$o->id] ?? 0;
            $cap = (int) $o->capacity;
            $avg = !empty($rxCount[$o->id]) ? round($rxSum[$o->id] / $rxCount[$o->id], 2) : null;
            return [
                'id'        => $o->id,
                'nama'      => $o->name,
                'alamat'    => $o->address,
                'lat'       => (float) $o->latitude,
                'lng'       => (float) $o->longitude,
                'jarak'     => (int) round($o->distance),
                'kapasitas' => $cap ?: null,
                'terpakai'  => $u,
                'sisa'      => $cap ? max(0, $cap - $u) : null,
                'rx_rata'   => $avg,
                'rx_level'  => $this->rxLevel($avg),
            ];
        })->values()->all();
    }

    private function nearestCustomers(float $lat, float $lng, array $connections): array
    {
        $all = collect();
        foreach ($connections as $conn) {
            try {
                $rows = DB::connection($conn)->table('customers')
                    ->whereNotNull('latitude')->whereNotNull('longitude')
                    ->where('latitude', '!=', 0)
                    ->select(['name', 'latitude', 'longitude', 'rx_last', 'rx_initial', 'odp_id', 'status', 'service_status'])
                    ->selectRaw($this->distanceSql() . ' AS distance', [$lat, $lat, $lng])
                    ->orderBy('distance')
                    ->limit(self::CUSTOMER_LIMIT)
                    ->get();
            } catch (\Throwable $e) {
                Log::warning("Cek coverage: cari pelanggan di {$conn} gagal: " . $e->getMessage());
                continue;
            }
            $all = $all->merge($rows);
        }

        $nearest = $all->sortBy('distance')->take(self::CUSTOMER_LIMIT)->values();
        $odpNames = Odp::whereIn('id', $nearest->pluck('odp_id')->filter()->unique()->values())->pluck('name', 'id');

        return $nearest->map(function ($c) use ($odpNames) {
            $rx = $c->rx_last ?? $c->rx_initial;
            $rx = $rx === null ? null : round((float) $rx, 2);
            return [
                'nama'     => self::maskName($c->name),
                'lat'      => round((float) $c->latitude, 4),
                'lng'      => round((float) $c->longitude, 4),
                'jarak'    => (int) round($c->distance),
                'rx'       => $rx,
                'rx_level' => $this->rxLevel($rx),
                'odp'      => $c->odp_id ? ($odpNames[$c->odp_id] ?? null) : null,
                'status'   => match (true) {
                    $c->status === 'inactive'       => 'Off',
                    $c->status === 'off_sementara'  => 'Off Sementara',
                    $c->service_status === 'isolir' => 'Isolir',
                    default                         => 'Aktif',
                },
            ];
        })->all();
    }

    /** Kesimpulan coverage dari ODP terdekat yang masih punya port kosong (kapasitas kosong = dianggap ada). */
    private function verdict(array $odps): array
    {
        $available = collect($odps)->first(fn ($o) => $o['sisa'] === null || $o['sisa'] > 0);
        $nearest   = $odps[0] ?? null;

        if (!$nearest) {
            return ['kode' => 'tidak', 'label' => 'Belum ada ODP di sekitar', 'pesan' => 'Belum ada data ODP berkoordinat.'];
        }
        if ($available && $available['jarak'] <= self::COVERED_METERS) {
            return ['kode' => 'tercover', 'label' => 'Tercover',
                'pesan' => "ODP {$available['nama']} berjarak ±{$available['jarak']} m dan masih ada port kosong."];
        }
        if ($available && $available['jarak'] <= self::NEARBY_METERS) {
            return ['kode' => 'survei', 'label' => 'Perlu Survei',
                'pesan' => "ODP dengan port kosong terdekat ({$available['nama']}) berjarak ±{$available['jarak']} m — perlu dicek teknisi."];
        }
        if (!$available) {
            return ['kode' => 'penuh', 'label' => 'ODP Terdekat Penuh',
                'pesan' => 'Semua ODP terdekat tidak punya port kosong.'];
        }
        return ['kode' => 'tidak', 'label' => 'Belum Tercover',
            'pesan' => "ODP dengan port kosong terdekat berjarak ±{$available['jarak']} m."];
    }

    private function rxLevel(?float $rx): ?string
    {
        if ($rx === null) return null;
        return $rx >= self::RX_GOOD ? 'baik' : ($rx >= self::RX_WARN ? 'cukup' : ($rx >= self::RX_BAD ? 'lemah' : 'buruk'));
    }

    /**
     * Sensor sebagian huruf tiap kata: kata ≤3 huruf sisakan 1 huruf depan, kata lebih
     * panjang sisakan 2 huruf depan. "Budi Santoso" → "Bu** Sa*****".
     */
    public static function maskName(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) return '-';
        return implode(' ', array_map(function ($w) {
            $len  = mb_strlen($w);
            if ($len <= 1) return $w;
            $keep = $len <= 3 ? 1 : 2;
            return mb_substr($w, 0, $keep) . str_repeat('*', $len - $keep);
        }, $words));
    }
}
