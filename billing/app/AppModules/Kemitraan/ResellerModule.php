<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\CommissionDeduction;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\ResellerWithdrawal;
use App\Models\User;
use App\Support\ResellerRevenue;
use App\Support\ResellerSetoran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kemitraan → Reseller (KemitraanController::resellers/resellerShow/resellerSaldo/reseller-form).
 * CRUD lewat kemitraan.reseller.store/update/destroy (hapus paksa otomatis bila masih punya
 * pelanggan, seperti konfirmasi web), aksi atur beban biaya & buat pencairan.
 * Paket reseller (pivot) dipertahankan saat ubah; atur paket, gateway & template WA tetap di web.
 * Mode pendapatan: Bagi Hasil (default) <-> Setoran ke ISP — aksi switch (kemitraan.reseller.mode, berlaku
 * sejak klik), pengaturan setoran (basis/persen/flat/jatuh tempo) di form ubah, ringkasan kewajiban di detail.
 */
class ResellerModule extends KemitraanModule
{
    public const MODES = [Reseller::MODE_BAGI_HASIL => 'Bagi Hasil', Reseller::MODE_SETORAN => 'Setoran ke ISP'];
    public const BASES = [Reseller::BASIS_PERCENT => 'Persentase pendapatan', Reseller::BASIS_PER_INVOICE => 'Nominal per invoice lunas'];
    public const PERIOD_STATUS = ['lunas' => 'Lunas', 'belum' => 'Belum disetor', 'terlambat' => 'Terlambat', 'nihil' => 'Nihil'];

    public function key(): string { return 'kemitraan-resellers'; }
    public function menuRoutes(): array { return ['kemitraan.resellers']; }
    public function title(): string { return 'Reseller'; }
    public function icon(): string { return 'fa-handshake'; }

    public function query(User $user, Request $request): Builder
    {
        $q = Reseller::safeMode()->with('user')->withCount('customers');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")
                ->orWhere('email', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'phone', 'email', 'address']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'customers_count' => 'Jumlah pelanggan', 'created_at' => 'Tanggal dibuat']; }

    public function filters(): array
    {
        return [
            $this->statusFilter(),
            Field::make('revenue_mode', 'Mode')->type('select')->options(self::MODES),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->owner_name, $m->phone])->filter()->implode(' · ') ?: null,
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => number_format((int) $m->customers_count, 0, ',', '.') . ' pelanggan' . ($m->user ? ' · Login: ' . $m->user->username : '')
                . ' · ' . $m->modeLabel(),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Reseller'),
            Field::make('owner_name', 'Pemilik'),
            Field::make('phone', 'Telepon')->type('phone'),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Reseller'),
            Field::make('owner_name', 'Nama Pemilik'),
            Field::make('nik', 'NIK'),
            Field::make('npwp', 'NPWP'),
            Field::make('phone', 'Telepon')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('bank_name', 'Bank'),
            Field::make('bank_account', 'No. Rekening'),
            Field::make('login', 'Akun Login')->value(fn ($m) => $m->user?->username),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('revenue_mode', 'Mode Pendapatan')->type('select')->options(self::MODES)
                ->badge([Reseller::MODE_BAGI_HASIL => 'info', Reseller::MODE_SETORAN => 'warning']),
            Field::make('revenue_mode_changed_at', 'Mode Diubah')->type('datetime'),
            Field::make('setoran_rule', 'Aturan Setoran')->value(fn ($m) => self::setoranRule($m)),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('ktp_file', 'File KTP')->type('url')->value(fn ($m) => $m->ktp_file ? asset('storage/' . $m->ktp_file) : null),
            Field::make('npwp_file', 'File NPWP')->type('url')->value(fn ($m) => $m->npwp_file ? asset('storage/' . $m->npwp_file) : null),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Statistik (resellerShow) + saldo bagi hasil (resellerSaldo) + paket & beban biaya. */
    public function detail(Model $m): array
    {
        $m->loadMissing(['packages', 'deductions']);
        $inv = Invoice::whereHas('customer', fn ($q) => $q->where('reseller_id', $m->id));
        $cust = $m->customers();
        $seeRevenue = $this->seesMitraRevenue();
        $saldo = [self::line('Pemasukan mitra hanya dapat dilihat oleh Developer', null, self::HIDDEN_REVENUE)];
        if ($seeRevenue) {
            $all = CommissionDeduction::orderBy('sort_order')->orderBy('id')->get();
            // Saldo bagi hasil hanya dari invoice yang lunas saat mode Bagi Hasil berlaku.
            $revenue = (float) ResellerSetoran::scopePaidInMode((clone $inv)->where('status', 'paid'), $m, Reseller::MODE_BAGI_HASIL)
                ->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));
            $bd = ResellerRevenue::breakdown($revenue, $all->whereIn('id', $m->deductions->pluck('id')->all()));
            $withdrawn = (float) ResellerWithdrawal::where('reseller_id', $m->id)->where('status', 'completed')->sum('amount');
            $saldo = [
                self::money('Total pendapatan (lunas, mode bagi hasil)', $bd['revenue']),
                self::money('PPN', $bd['ppn']),
                self::money('Beban pemerintah', $bd['gov_total']),
                self::money('Beban reseller', $bd['beban_total']),
                self::money('Komisi bersih', $bd['net']),
                self::money('Sudah dicairkan', $withdrawn),
                self::money('Saldo', $bd['net'] - $withdrawn),
            ];
        }
        $amount = fn (string $label, \Closure $sum) => $seeRevenue ? self::money($label, $sum()) : self::line($label, null, self::HIDDEN_REVENUE);

        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [
                ['title' => 'Statistik', 'fields' => [
                    self::line('Total invoice', (clone $inv)->count()),
                    $amount('Nilai invoice', fn () => (clone $inv)->sum('total_amount')),
                    $amount('Lunas', fn () => (clone $inv)->where('status', 'paid')->sum('total_amount')),
                    $amount('Belum lunas', fn () => (clone $inv)->whereIn('status', ['unpaid', 'overdue'])->sum('total_amount')),
                    self::line('Pelanggan aktif', (clone $cust)->where('status', 'active')->count()),
                    self::line('Pelanggan isolir', (clone $cust)->where('service_status', 'isolir')->count()),
                    self::line('Off sementara', (clone $cust)->where('status', 'off_sementara')->count()),
                    self::line('Off permanen', (clone $cust)->where('status', 'inactive')->count()),
                ]],
                ...$this->setoranSections($m),
                ['title' => 'Saldo Bagi Hasil', 'fields' => $saldo],
                ['title' => 'Paket Reseller', 'fields' => $m->packages->map(fn ($p) => self::line($p->name,
                    $p->pivot->price, $p->pivot->price !== null ? Field::formatMoney($p->pivot->price) : 'Harga paket'))->values()->all()],
                ['title' => 'Beban Biaya', 'fields' => $m->deductions->map(fn ($d) => self::line($d->name,
                    $d->value_type === 'nominal' ? Field::formatMoney($d->nominal) : rtrim(rtrim((string) $d->percent, '0'), '.') . '%'))->values()->all()],
            ],
        ];
    }

    /** "10% pendapatan · jatuh tempo tgl 10 ..." / "Rp 5.000 per invoice lunas · ...". */
    public static function setoranRule(Model $m): string
    {
        $due = 'jatuh tempo tgl ' . ((int) ($m->setoran_due_day ?: 10)) . ' bulan berikutnya';
        if ($m->setoran_basis === Reseller::BASIS_PER_INVOICE) {
            return Field::formatMoney($m->setoran_flat_amount ?? 0) . ' per invoice lunas · ' . $due;
        }
        return Field::formatNumber($m->setoran_percent ?? 0) . '% pendapatan · ' . $due;
    }

    /** Ringkasan setoran (hanya bila sedang / pernah mode setoran). */
    protected function setoranSections(Model $m): array
    {
        $everSetoran = $m->isSetoran() || $m->modeHistories()->where('to_mode', Reseller::MODE_SETORAN)->exists();
        if (!$everSetoran) return [];

        $periods = ResellerSetoran::periods($m, 6);
        $outstanding = ResellerSetoran::outstandingTotal($m);
        $lines = [
            self::line('Mode aktif', $m->revenue_mode, $m->modeLabel()),
            self::line('Aturan', null, self::setoranRule($m)),
            self::money('Sisa kewajiban (semua periode)', $outstanding),
            self::money('Menunggu verifikasi', ResellerSetoran::pendingTotal($m)),
        ];
        if (!$m->isSetoran() && $outstanding > 0) {
            $lines[] = self::line('Catatan', null, 'Mode sudah Bagi Hasil, sisa setoran periode lama tetap wajib disetor.');
        }

        return [
            ['title' => 'Setoran ke ISP', 'fields' => $lines],
            ['title' => 'Kewajiban per Periode', 'fields' => array_map(fn ($p) => self::line(
                $p['label'] . ' · ' . (self::PERIOD_STATUS[$p['status']] ?? $p['status']),
                $p['outstanding'],
                'Wajib ' . Field::formatMoney($p['obligation']['amount']) . ' · disetor ' . Field::formatMoney($p['approved'])
                    . ' · sisa ' . Field::formatMoney($p['outstanding']) . ' · tempo ' . Field::formatDate($p['due_date'], 'date')
            ), $periods) ?: [self::line('Belum ada periode', null)]],
        ];
    }

    /** Input kemitraan/reseller-form.blade.php (validateResellerData). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Reseller')->required()->max(150),
            Field::make('owner_name', 'Nama Pemilik')->max(150),
            Field::make('nik', 'NIK')->max(20),
            Field::make('npwp', 'NPWP')->max(30),
            Field::make('phone', 'Telepon')->type('phone')->max(30),
            Field::make('email', 'Email')->type('email')->max(150),
            Field::make('address', 'Alamat')->type('textarea')->max(500),
            Field::make('bank_name', 'Nama Bank')->max(100),
            Field::make('bank_account', 'No. Rekening')->max(100),
            Field::make('ktp_file', 'File KTP')->type('file')->help('JPG/PNG/PDF maks 5 MB'),
            Field::make('npwp_file', 'File NPWP')->type('file')->help('JPG/PNG/PDF maks 5 MB'),
            Field::make('notes', 'Catatan')->type('textarea')->max(1000),
            // Pengaturan Setoran ke ISP (mode diubah lewat aksi switch, bukan form).
            Field::make('setoran_basis', 'Basis Setoran')->type('select')->options(self::BASES)->default(Reseller::BASIS_PERCENT)
                ->help('Dipakai saat mode Setoran ke ISP'),
            Field::make('setoran_percent', 'Persentase Setoran (%)')->type('number')->min(0)->max(100)
                ->showIf('setoran_basis', '=', Reseller::BASIS_PERCENT),
            Field::make('setoran_flat_amount', 'Nominal per Invoice')->money()->min(0)
                ->showIf('setoran_basis', '=', Reseller::BASIS_PER_INVOICE),
            Field::make('setoran_due_day', 'Jatuh Tempo (tanggal)')->type('number')->min(1)->max(28)->default(10)
                ->help('Tanggal jatuh tempo setoran di bulan berikutnya'),
            Field::make('login_username', 'Username Login')->max(100)->value(fn ($m) => $m->user?->username)
                ->help('Kosong saat tambah = akun dibuat otomatis'),
            Field::make('login_password', 'Password Login')->type('password')->min(6)->max(100)
                ->help('Kosongkan bila tidak diubah'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'kemitraan.reseller.store',
            'update'  => 'kemitraan.reseller.update',
            'destroy' => 'kemitraan.reseller.destroy',
            'show'    => 'kemitraan.reseller.show',
        ];
    }

    /**
     * Ubah: kirim paket pivot saat ini (resellerUpdate men-sync `packages`, kosong = terhapus).
     * Hapus: force=1 bila masih punya pelanggan (konfirmasi "Hapus Paksa" web).
     */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        if ($mode === 'edit' && $model) {
            return ['packages' => $model->packages()->get()->map(fn ($p) => ['id' => $p->id, 'price' => $p->pivot->price])->values()->all()];
        }
        if ($mode === 'delete' && $model) {
            return $model->customers()->count() > 0 ? ['force' => '1'] : [];
        }
        return [];
    }

    public function actions(): array
    {
        $note = fn () => Field::make('note', 'Catatan')->type('textarea')->max(255);
        return [
            Action::make('mode-setoran', 'Ubah ke Setoran ke ISP')->route('kemitraan.reseller.mode')->icon('fa-arrow-right-arrow-left')->tone('warning')
                ->visible(fn ($m) => $m && !$m->isSetoran())
                ->fields([$note()])
                ->input(fn ($m, $data) => ['mode' => Reseller::MODE_SETORAN])
                ->confirm('Ubah reseller ini ke mode SETORAN KE ISP? Mulai sekarang pembayaran pelanggan dipegang mitra dan mitra wajib menyetor bagian ISP tiap bulan. Saldo bagi hasil sebelumnya tetap bisa dicairkan.'),
            Action::make('mode-bagi-hasil', 'Ubah ke Bagi Hasil')->route('kemitraan.reseller.mode')->icon('fa-arrow-right-arrow-left')->tone('warning')
                ->visible(fn ($m) => $m && $m->isSetoran())
                ->fields([$note()])
                ->input(fn ($m, $data) => ['mode' => Reseller::MODE_BAGI_HASIL])
                ->confirm('Ubah reseller ini ke mode BAGI HASIL? Mulai sekarang pembayaran pelanggan masuk ke ISP dan mitra mendapat komisi. Sisa setoran yang belum lunas tetap wajib disetor.'),
            Action::make('record-setoran', 'Catat Setoran')->route('kemitraan.setoran.store')->icon('fa-hand-holding-dollar')->tone('success')
                ->params(fn () => [])
                ->visible(fn ($m) => $m && ($m->isSetoran() || ResellerSetoran::outstandingTotal($m) > 0))
                ->fields(SetoranModule::depositFields(false))
                ->input(fn ($m, $data) => ['reseller_id' => $m?->id])
                ->confirm('Catat setoran ini sebagai DITERIMA (langsung disetujui)?'),
            Action::make('deductions', 'Atur Beban Biaya')->route('kemitraan.reseller.deductions.sync')->icon('fa-sliders')
                ->fields($this->prefill([
                    Field::make('deduction_ids', 'Beban Biaya')->type('multiselect')
                        ->options(fn () => CommissionDeduction::orderBy('sort_order')->orderBy('id')->pluck('name', 'id')->all())
                        ->value(fn ($m) => $m->deductions()->pluck('commission_deductions.id')->all()),
                ]))
                ->input(fn ($m, $data) => array_key_exists('deduction_ids', $data) ? [] : ['deduction_ids' => []]),
            Action::make('withdrawal', 'Buat Pencairan')->route('kemitraan.reseller.withdrawal.store')->icon('fa-money-bill-transfer')->tone('success')
                ->fields([
                    Field::make('amount', 'Jumlah')->money()->required()->min(1),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ]),
        ];
    }
}
