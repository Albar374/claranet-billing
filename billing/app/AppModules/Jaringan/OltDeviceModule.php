<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\OltDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * OLT → Daftar OLT (OltController). CRUD perangkat + tes koneksi (menghubungi OLT — POST olt.test).
 * Halaman detail web (kartu/port/ONT live, register ONU, terminal) tetap di WebView.
 * Aturan web: GPON = ZTE, EPON/Lainnya = HSGQ + Telnet (dinormalkan controller).
 */
class OltDeviceModule extends JaringanModule
{
    public const DEVICE_TYPES = ['olt' => 'GPON', 'lainnya' => 'EPON / Lainnya'];
    public const CONN_TYPES = ['telnet' => 'Telnet', 'snmp' => 'SNMP'];

    public function key(): string { return 'olt-devices'; }
    public function menuRoutes(): array { return ['olt.index']; }
    public function title(): string { return 'Daftar OLT'; }
    public function icon(): string { return 'fa-network-wired'; }

    /** Sama dengan OltController::index (reseller pemilik, urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return OltDevice::with(['reseller:id,name']);
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'host' => 'Host', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'host', 'brand', 'model']; }

    public function filters(): array
    {
        return [
            Field::make('device_type', 'Tipe')->type('select')->options(self::DEVICE_TYPES),
            $this->statusFilter(),
            Field::make('owner', 'Pemilik')->type('select')->options(['isp' => 'ISP', 'reseller' => 'Reseller'])
                ->apply(fn ($q, $v) => $v === 'isp' ? $q->whereNull('reseller_id') : $q->whereNotNull('reseller_id')),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => trim($model->brand . ' ' . $model->model) . ($model->host ? ' · ' . $model->host : ''),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => (self::DEVICE_TYPES[$model->device_type] ?? $model->device_type) . ' · '
                . (self::CONN_TYPES[$model->connection_type] ?? strtoupper((string) $model->connection_type))
                . ($model->reseller ? ' · ' . $model->reseller->name : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('device_type', 'Tipe')->type('select')->options(self::DEVICE_TYPES),
            Field::make('brand', 'Brand'),
            Field::make('model', 'Model'),
            Field::make('host', 'Host'),
            Field::make('is_active', 'Status')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama OLT'),
            Field::make('device_type', 'Tipe Perangkat')->type('select')->options(self::DEVICE_TYPES),
            Field::make('brand', 'Brand'),
            Field::make('model', 'Model'),
            Field::make('host', 'IP Address / Host'),
            Field::make('connection_type', 'Koneksi')->type('select')->options(self::CONN_TYPES),
            Field::make('port', 'Port Telnet')->type('number'),
            Field::make('username', 'Username'),
            Field::make('snmp_port', 'Port SNMP')->type('number'),
            Field::make('snmp_version', 'Versi SNMP'),
            Field::make('reseller', 'Pemilik')->value(fn ($m) => $m->reseller?->name ?? 'ISP'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('last_connected', 'Terakhir Terhubung')->type('datetime'),
        ];
    }

    /** Input sama dengan olt/create & edit.blade.php. Password kosong saat edit = tidak diubah. */
    public function formFields(): array
    {
        $snmp = fn (Field $f) => $f->showIf('connection_type', '=', 'snmp');
        return [
            Field::make('name', 'Nama OLT')->required()->placeholder('cth: OLT-Zona-Utara'),
            Field::make('device_type', 'Tipe Perangkat')->type('select')->required()->options(self::DEVICE_TYPES)->default('olt')
                ->help('GPON = ZTE, EPON / Lainnya = HSGQ (Telnet)'),
            Field::make('brand', 'Brand')->type('select')->required()->options(['ZTE' => 'ZTE', 'HSGQ' => 'HSGQ'])->default('ZTE'),
            Field::make('model', 'Model')->required()->placeholder('C320, C300, C600...'),
            Field::make('host', 'IP Address / Host')->placeholder('192.168.1.1'),
            Field::make('connection_type', 'Koneksi')->type('select')->options(self::CONN_TYPES)->default('telnet'),
            Field::make('port', 'Port Telnet')->type('number')->default(23),
            Field::make('username', 'Username')->default('admin'),
            Field::make('password', 'Password')->type('password')->on('create'),
            Field::make('new_password', 'Password')->type('password')->input('password')->on('edit')
                ->help('Kosongkan jika tidak ingin mengubah password'),
            Field::make('enable_password', 'Enable Password')->type('password')->help('Kosongkan bila tidak dipakai'),
            $snmp(Field::make('snmp_port', 'Port SNMP')->type('number')->default(161)),
            $snmp(Field::make('snmp_version', 'Versi SNMP')->type('select')->options(['v2c' => 'v2c (Disarankan)', 'v1' => 'v1', 'v3' => 'v3'])->default('v2c')),
            $snmp(Field::make('snmp_community', 'SNMP Community')->default('public')),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    /** Enable password tidak dikirim bila kosong saat edit (web menimpa dengan null bila dikirim kosong). */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = parent::toWebInput($data, $mode, $model);
        if ($mode === 'edit' && array_key_exists('enable_password', $input) && ($input['enable_password'] === null || $input['enable_password'] === '')) {
            unset($input['enable_password']);
        }
        return $input;
    }

    public function routes(): array
    {
        return ['store' => 'olt.store', 'update' => 'olt.update', 'destroy' => 'olt.destroy'];
    }

    public function actions(): array
    {
        return [
            // Menghubungi OLT asli (Telnet/SNMP).
            Action::make('test', 'Tes Koneksi')->route('olt.test')->icon('fa-plug')->tone('neutral'),
        ];
    }
}
