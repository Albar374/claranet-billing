<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InfraUpdateRequest;
use App\Models\Odc;
use App\Models\OltDevice;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Infrastruktur → Request Update (InfraUpdateRequestController): permintaan teknisi tambah/ubah ODP/ODC.
 * Daftar + detail perbandingan data lama/baru, aksi setujui/tolak (catatan review), hapus.
 */
class InfraRequestModule extends JaringanModule
{
    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];
    public const TONES = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'infra-requests'; }
    public function menuRoutes(): array { return ['infra-requests.index']; }
    public function title(): string { return 'Request Update Infrastruktur'; }
    public function icon(): string { return 'fa-inbox'; }

    /** Sama dengan InfraUpdateRequestController::index (peminta & reviewer, terbaru dulu). */
    public function query(User $user, Request $request): Builder
    {
        return InfraUpdateRequest::with(['requester', 'reviewer']);
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Tanggal dikirim']; }
    public function searchable(): array { return ['new_data', 'requester.name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUSES),
            Field::make('type', 'Tipe')->type('select')->options(['odp' => 'ODP', 'odc' => 'ODC']),
        ];
    }

    private static function newName(Model $m): ?string
    {
        return $m->new_data['name'] ?? $m->old_data['name'] ?? null;
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => strtoupper($model->type) . ' · ' . (self::newName($model) ?? '-'),
            'subtitle' => $model->action_label . ' · ' . ($model->requester?->name ?? 'Teknisi'),
            'badge'    => ['label' => self::STATUSES[$model->status] ?? $model->status, 'tone' => self::TONES[$model->status] ?? 'neutral'],
            'meta'     => Field::formatDate($model->created_at),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('type', 'Tipe')->display(fn ($v) => strtoupper((string) $v)),
            Field::make('action', 'Aksi')->value(fn ($m) => $m->action_label),
            Field::make('name', 'Nama (Baru)')->value(fn ($m) => self::newName($m)),
            Field::make('requester', 'Teknisi')->value(fn ($m) => $m->requester?->name),
            Field::make('created_at', 'Dikirim')->type('datetime'),
            Field::make('status', 'Status')->type('select')->options(self::STATUSES)->badge(self::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('type', 'Tipe')->display(fn ($v) => strtoupper((string) $v)),
            Field::make('action', 'Aksi')->value(fn ($m) => $m->action_label),
            Field::make('status', 'Status')->type('select')->options(self::STATUSES)->badge(self::TONES),
            Field::make('requester', 'Diminta oleh')->value(fn ($m) => $m->requester?->name),
            Field::make('created_at', 'Dikirim')->type('datetime'),
            Field::make('reviewer', 'Direview oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Waktu Review')->type('datetime'),
            Field::make('review_notes', 'Catatan Review')->type('textarea'),
        ];
    }

    /** Nilai field data infra siap tampil (ODC/zona/OLT → nama, status aktif → Ya/Tidak). */
    private static function displayValue(string $key, mixed $v): string
    {
        if ($v === null || $v === '') return '-';
        return match ($key) {
            'odc_id'        => Odc::find($v)?->name ?? (string) $v,
            'zone_id'       => Zone::find($v)?->name ?? (string) $v,
            'olt_device_id' => OltDevice::find($v)?->name ?? (string) $v,
            'is_active'     => $v ? 'Ya' : 'Tidak',
            default         => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE),
        };
    }

    /** Sama dengan show.blade.php: tabel perbandingan data lama vs usulan baru. */
    public function detail(Model $model): array
    {
        $labels = InfraUpdateRequest::fieldLabels();
        $old = (array) ($model->old_data ?? []);
        $new = (array) ($model->new_data ?? []);
        $fields = [];
        foreach (array_unique(array_merge(array_keys($labels), array_keys($new))) as $k) {
            if (!array_key_exists($k, $new) && !array_key_exists($k, $old)) continue;
            $nv = $new[$k] ?? null;
            $ov = $old[$k] ?? null;
            $changed = $model->action !== 'create' && (string) json_encode($ov) !== (string) json_encode($nv);
            $display = self::displayValue($k, $nv);
            if ($model->action !== 'create') {
                $display = $changed ? self::displayValue($k, $ov) . ' → ' . $display : $display;
            }
            $fields[] = ['label' => ($labels[$k] ?? $k) . ($changed ? ' (diubah)' : ''), 'value' => $nv, 'display' => $display];
        }

        return [
            'fields'   => $this->resolveFields($this->detailFields(), $model),
            'sections' => [['title' => $model->action === 'create' ? 'Data Usulan' : 'Perubahan Data', 'fields' => $fields]],
        ];
    }

    public function routes(): array
    {
        return ['destroy' => 'infra-requests.destroy', 'show' => 'infra-requests.show'];
    }

    public function actions(): array
    {
        $pending = fn ($m) => !$m || $m->status === 'pending';
        $notes = [Field::make('review_notes', 'Catatan Review')->type('textarea')->placeholder('Opsional')];
        return [
            Action::make('approve', 'Setujui')->route('infra-requests.approve')->icon('fa-check')->tone('success')
                ->fields($notes)->visible($pending)
                ->confirm('Setujui request ini? Data ODP/ODC akan langsung dibuat/diperbarui.'),
            Action::make('reject', 'Tolak')->route('infra-requests.reject')->icon('fa-xmark')->tone('danger')
                ->fields($notes)->visible($pending)->confirm('Tolak request ini?'),
        ];
    }
}
