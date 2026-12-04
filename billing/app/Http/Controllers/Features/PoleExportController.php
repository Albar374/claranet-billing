<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Exports\Operasional\SheetsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\PoleLease;
use App\Support\Features\Poles\PoleLeasePayment;
use App\Support\Features\Poles\PolePermit;
use App\Support\Features\Poles\Poles;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ekspor Excel Sewa Tiang & Izin (izin poles.index lewat menu.access; nama *.export → GuardNominalExport memblokir akun
 * bersensor nominal — kontrak & pembayaran memuat rupiah). Filter = filter halaman masing-masing:
 *  - poles.poles.export   : daftar tiang (status, pemilik, zona, tanpa GPS, cari)
 *  - poles.leases.export  : kontrak sewa (status / jatuh tempo, cari) + sheet pembayaran sewa kontrak tersebut
 *  - poles.permits.export : izin jaringan (status berlaku, jenis, cari)
 * Data = koneksi default (perusahaan aktif), sama dengan halaman.
 */
class PoleExportController extends Controller
{
    public const MAX_ROWS = 50000;

    private function download(string $base, array $sheets)
    {
        @set_time_limit(300);
        return Excel::download(new SheetsExport($sheets), $base . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    private static function coord(?float $v): ?string
    {
        return $v === null ? null : rtrim(rtrim(number_format($v, 7, '.', ''), '0'), '.');
    }

    public function poles(Request $request)
    {
        if (!Poles::ready()) return PoleAdminController::notReady();
        // Sama dengan PoleAdminController::poles().
        $q = Pole::query()->with(['zone:id,name', 'odp:id,name', 'odc:id,name'])->withCount(['leases', 'permits']);
        $regionals = Poles::regionalOptions(); // tabel regionals opsional
        $status = (string) $request->input('status', '');
        $owner = (string) $request->input('owner_type', '');
        $zoneId = (int) $request->input('zone_id');
        if (array_key_exists($status, Poles::POLE_STATUSES)) $q->where('status', $status);
        if (array_key_exists($owner, Poles::OWNER_TYPES)) $q->where('owner_type', $owner);
        if ($zoneId) $q->where('zone_id', $zoneId);
        if ($request->input('gps') === 'none') $q->where(fn ($w) => $w->whereNull('latitude')->orWhereNull('longitude'));
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('address', 'like', $like)->orWhere('owner_name', 'like', $like));
        }
        $rows = $q->orderBy('code')->limit(self::MAX_ROWS)->get()->map(fn (Pole $p) => [
            $p->code, $p->ownerLabel(), $p->owner_name, self::coord($p->latitude), self::coord($p->longitude), $p->address,
            $p->zone?->name, $regionals[$p->regional_id] ?? null, $p->odp?->name, $p->odc?->name, $p->statusLabel(),
            (int) $p->leases_count, (int) $p->permits_count, (bool) $p->photo, $p->notes, $p->created_at,
        ]);
        return $this->download('tiang', [new RowsExport('Tiang', [
            'Kode', 'Pemilik', 'Nama Pemilik', 'Latitude', 'Longitude', 'Alamat', 'Zona', 'Regional', 'ODP', 'ODC', 'Status',
            'Jumlah Kontrak Sewa', 'Jumlah Izin', 'Ada Foto', 'Catatan', 'Dibuat',
        ], $rows)]);
    }

    public function leases(Request $request)
    {
        if (!Poles::ready()) return PoleAdminController::notReady();
        // Sama dengan PoleLeaseController::index().
        $q = PoleLease::query()->withCount('poles')->withSum('payments as paid_total', 'amount');
        $status = (string) $request->input('status', '');
        $today = now()->toDateString();
        $limit = now()->addDays(Poles::remindDays())->toDateString();
        match ($status) {
            'overdue'  => $q->where('status', 'active')->whereDate('next_due_date', '<', $today),
            'due_soon' => $q->where('status', 'active')->whereDate('next_due_date', '>=', $today)->whereDate('next_due_date', '<=', $limit),
            'active', 'ended', 'cancelled' => $q->where('status', $status),
            default    => null,
        };
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('lessor_name', 'like', $like)->orWhere('contract_number', 'like', $like));
        }
        $leases = $q->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderBy('next_due_date')->orderBy('id')
            ->limit(self::MAX_ROWS)->get();
        $days = Poles::remindDays();

        $rows = $leases->map(fn (PoleLease $l) => [
            $l->id, $l->name, $l->contract_number, $l->lessorLabel(), $l->lessor_name, $l->lessor_contact, $l->billedPoles(),
            (int) $l->poles_count, (float) $l->price_per_pole, $l->periodLabel(), $l->periodAmount(), $l->monthlyCost(),
            $l->start_date, $l->end_date, $l->next_due_date, $l->daysToDue(), $l->statusLabel(),
            Poles::STATE_LABELS[$l->dueState(null, $days)] ?? $l->dueState(null, $days), (float) ($l->paid_total ?? 0), $l->notes,
        ]);

        $names = $leases->pluck('name', 'id');
        $payments = [];
        foreach ($leases->pluck('id')->chunk(1000) as $ids) {
            foreach (PoleLeasePayment::with('creator:id,name')->whereIn('lease_id', $ids->all())->orderBy('lease_id')->orderBy('period_start')->orderBy('id')->get() as $p) {
                if (count($payments) >= self::MAX_ROWS) break 2;
                $payments[] = [
                    $p->lease_id, $names[$p->lease_id] ?? null, $p->period_start, $p->period_end, (float) $p->amount, $p->paid_at,
                    Poles::PAYMENT_METHODS[$p->method] ?? $p->method, $p->reference, (bool) $p->proof_path,
                    $p->finance_transaction_id ? 'ya' : 'tidak', $p->creator?->name, $p->notes,
                ];
            }
        }

        return $this->download('kontrak-sewa-tiang', [
            new RowsExport('Kontrak Sewa', [
                'ID', 'Nama Kontrak', 'No. Kontrak', 'Jenis Pemilik', 'Pemilik', 'Kontak', 'Tiang Ditagih', 'Tiang Terdaftar',
                'Harga per Tiang', 'Periode', 'Tagihan per Periode', 'Perkiraan Biaya per Bulan', 'Mulai', 'Berakhir',
                'Jatuh Tempo Berikutnya', 'Sisa Hari', 'Status', 'Keterangan Jatuh Tempo', 'Total Dibayar', 'Catatan',
            ], $rows),
            new RowsExport('Pembayaran Sewa', [
                'ID Kontrak', 'Nama Kontrak', 'Periode Mulai', 'Periode Akhir', 'Jumlah', 'Tanggal Bayar', 'Metode', 'Referensi',
                'Ada Bukti', 'Dicatat di Transaksi Kas', 'Dicatat Oleh', 'Catatan',
            ], $payments),
        ]);
    }

    public function permits(Request $request)
    {
        if (!Poles::ready()) return PoleAdminController::notReady();
        // Sama dengan PolePermitController::index().
        $q = PolePermit::query()->with(['zone:id,name', 'regional:id,name', 'poles' => fn ($p) => $p->select('poles.id', 'poles.code')])->withCount('poles');
        $state = (string) $request->input('state', '');
        $type = (string) $request->input('permit_type', '');
        $today = now()->toDateString();
        $limit = now()->addDays(Poles::remindDays())->toDateString();
        match ($state) {
            'expired'  => $q->where('status', 'active')->whereNotNull('valid_until')->whereDate('valid_until', '<', $today),
            'expiring' => $q->where('status', 'active')->whereNotNull('valid_until')->whereDate('valid_until', '>=', $today)->whereDate('valid_until', '<=', $limit),
            'valid'    => $q->where('status', 'active')->where(fn ($w) => $w->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today)),
            'revoked'  => $q->where('status', 'revoked'),
            default    => null,
        };
        if (array_key_exists($type, Poles::PERMIT_TYPES)) $q->where('permit_type', $type);
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('issuer', 'like', $like)->orWhere('permit_number', 'like', $like));
        }
        $days = Poles::remindDays();
        $rows = $q->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByRaw('CASE WHEN valid_until IS NULL THEN 1 ELSE 0 END')->orderBy('valid_until')->orderBy('id')
            ->limit(self::MAX_ROWS)->get()->map(function (PolePermit $p) use ($days) {
                $state = $p->validityState(null, $days);
                return [
                    $p->id, $p->typeLabel(), $p->title, $p->issuer, $p->permit_number, $p->valid_from, $p->valid_until,
                    $p->daysToExpiry(), Poles::STATE_LABELS[$state] ?? $state, $p->scopeLabel(),
                    $p->scope_type === 'poles' ? $p->poles->pluck('code')->sort()->implode(', ') : null,
                    (bool) $p->document_path, $p->notes,
                ];
            });
        return $this->download('izin-jaringan', [new RowsExport('Izin Jaringan', [
            'ID', 'Jenis Izin', 'Nama Izin', 'Penerbit', 'Nomor Izin', 'Berlaku Dari', 'Berlaku Sampai', 'Sisa Hari', 'Status Berlaku',
            'Cakupan', 'Kode Tiang', 'Ada Dokumen', 'Catatan',
        ], $rows)]);
    }
}
