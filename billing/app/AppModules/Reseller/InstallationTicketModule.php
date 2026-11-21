<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Odp;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Tiket Pemasangan (ResellerPortalController::installationIndex/installationShow).
 * Tiket pemasangan milik reseller (dari calon pelanggan); cari no. tiket / judul / nama calon, filter status.
 * Aksi: atur teknisi (PUT), data teknis calon (PUT), progress, tutup tiket.
 * Aksi: aktifkan pelanggan (setelah aktivasi layanan). Aktivasi layanan (provisioning OLT + MikroTik),
 * upload foto, BA PDF tetap di web.
 */
class InstallationTicketModule extends ComplaintTicketModule
{
    public function key(): string { return 'reseller-installation-tickets'; }
    public function menuRoutes(): array { return ['reseller.installation.index']; }
    public function title(): string { return 'Tiket Pemasangan'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }

    protected function ticketType(): string { return 'pemasangan'; }

    public function query(User $user, Request $request): Builder
    {
        $q = Ticket::where('reseller_id', $this->rid($user))->where('type', 'pemasangan')->with(['prospect.package', 'technicians']);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")->orWhere('title', 'like', "%{$s}%")
                ->orWhereHas('prospect', fn ($p) => $p->where('name', 'like', "%{$s}%")));
        }
        return $q->latest();
    }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS)];
    }

    protected function subject(Model $m): ?string
    {
        return collect([$m->prospect?->name, $m->prospect?->package?->name])->filter()->implode(' · ');
    }

    public function detailFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('title', 'Judul'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('prospect', 'Calon Pelanggan')->value(fn ($m) => $m->prospect?->name),
            Field::make('whatsapp', 'WhatsApp')->type('phone')->value(fn ($m) => $m->prospect?->whatsapp),
            Field::make('address', 'Alamat')->type('textarea')->value(fn ($m) => $m->prospect?->address),
            Field::make('package', 'Paket')->value(fn ($m) => $m->prospect?->package?->name),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => $m->technicians->pluck('name')->implode(', ')),
            Field::make('odp', 'ODP')->value(fn ($m) => $m->prospect?->odp?->name),
            Field::make('pppoe_username', 'PPPoE Username')->value(fn ($m) => $m->prospect?->pppoe_username),
            Field::make('olt_sn', 'SN ONT')->value(fn ($m) => $m->prospect?->modem_sn),
            Field::make('resolved_at', 'Selesai oleh Teknisi')->type('datetime'),
            Field::make('activated_at', 'Layanan Diaktivasi')->type('datetime'),
            Field::make('prospect_status', 'Pelanggan')->value(fn ($m) => $m->prospect ? ($m->prospect->status === 'activated' ? 'Sudah diaktifkan' : 'Belum diaktifkan') : null),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('closed_at', 'Ditutup')->type('datetime'),
        ];
    }

    public function formFields(): array { return []; }
    public function routes(): array { return []; }
    public function allows(string $ability, Model $m): bool { return true; }

    public function actions(): array
    {
        $tech = [
            Field::make('teknisi_ids', 'Teknisi')->type('multiselect')->options($this->teknisiOptions()),
        ];
        $technical = [
            Field::make('odp_id', 'ODP')->type('select')->options(fn () => Odp::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('olt_port', 'Port OLT')->max(50),
            Field::make('olt_ont_id', 'ONT ID')->max(50),
            Field::make('olt_sn', 'SN ONT')->max(100),
            Field::make('modem_sn', 'SN Modem')->max(100),
            Field::make('pppoe_username', 'PPPoE Username')->max(100),
            Field::make('pppoe_password', 'PPPoE Password')->max(100),
        ];
        $open = fn ($m) => $m && !$m->closed_at;

        return [
            Action::make('technicians', 'Atur Teknisi')->route('reseller.installation.technicians')->method('PUT')->icon('fa-user-gear')
                ->visible($open)
                ->fields($this->prefill($tech, fn ($m) => ['teknisi_ids' => $m->technicians->pluck('id')->map(fn ($v) => (int) $v)->all()]))
                // Kosongkan penugasan: web memakai input('teknisi_ids', []).
                ->input(fn ($m, $data) => array_key_exists('teknisi_ids', $data) ? [] : ['teknisi_ids' => []]),
            Action::make('technical', 'Data Teknis')->route('reseller.installation.technical')->method('PUT')->icon('fa-sliders')
                ->visible(fn ($m) => $open($m) && $m->prospect)
                ->fields($this->prefill($technical, function ($m) {
                    $p = $m->prospect;
                    return $p ? $p->only(['odp_id', 'olt_port', 'olt_ont_id', 'modem_sn', 'pppoe_username', 'pppoe_password']) + ['olt_sn' => $p->modem_sn] : [];
                })),
            // Setelah layanan diaktivasi (Aktivasi Layanan/OLT tetap di web): buat pelanggan mitra (installationConvertCustomer).
            Action::make('convert-customer', 'Aktifkan Pelanggan')->route('reseller.installation.convert-customer')->icon('fa-user-check')->tone('success')
                ->visible(fn ($m) => $open($m) && $m->activated_at && $m->prospect && $m->prospect->status !== 'activated')
                ->fields([Field::make('join_date', 'Tanggal Bergabung')->type('date')->required()->default(now()->format('Y-m-d'))]),
            Action::make('progress', 'Tambah Progress')->route('reseller.installation.progress')->icon('fa-comment-dots')
                ->visible($open)
                ->fields([Field::make('message', 'Isi Progress')->type('textarea')->required()->max(1000)]),
            Action::make('close', 'Tutup Tiket')->route('reseller.installation.close')->icon('fa-lock')->tone('danger')
                ->visible($open)->confirm('Tutup tiket pemasangan ini?'),
        ];
    }

    public function options(string $field, string $q): array { return []; }
}
