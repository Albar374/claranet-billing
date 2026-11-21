<?php

namespace App\Http\Controllers;

use App\Models\NotificationRoleSetting;
use Illuminate\Http\Request;
use App\Models\Role;

class NotificationSettingController extends Controller
{
    /** Tipe notifikasi yang dapat dikonfigurasi per-role, dikelompokkan. */
    private function notificationTypes(): array
    {
        return [
            'Tiket' => [
                'new_ticket'           => 'Tiket Baru Masuk',
                'progress_added'       => 'Progress Tiket Ditambahkan',
                'installation_request' => 'Request Pemasangan Baru',
            ],
            'Reseller' => [
                'withdrawal_request'    => 'Pengajuan Pencairan Dana',
                'withdrawal_cancelled'  => 'Pencairan Dibatalkan',
                'change_request'        => 'Permintaan Edit Pelanggan',
                'paket_request'         => 'Permintaan Paket / Profile / Pool',
                'import_request_pending'=> 'Permintaan Import Data',
            ],
            'Teknisi & Gudang' => [
                'infra_request' => 'Permintaan Update Infrastruktur',
                'item_request'  => 'Permintaan Barang Gudang',
            ],
        ];
    }

    /** Role yang tampil sebagai kolom di UI pengaturan notifikasi. */
    private function configurableRoles(): array
    {
        return Role::whereIn('name', ['Developer', 'Administrator', 'Teknisi', 'Gudang'])
            ->where('guard_name', 'web')
            ->orderByRaw("FIELD(name,'Developer','Administrator','Teknisi','Gudang')")
            ->pluck('name')
            ->toArray();
    }

    public function index()
    {
        $types   = $this->notificationTypes();
        $roles   = $this->configurableRoles();
        $settings = NotificationRoleSetting::all()
            ->groupBy('notification_type')
            ->map(fn($rows) => $rows->pluck('enabled', 'role_name')->toArray())
            ->toArray();

        return view('notification_settings.index', compact('types', 'roles', 'settings'));
    }

    public function update(Request $request)
    {
        $data  = $request->input('settings', []);
        $types = collect($this->notificationTypes())->collapse()->keys()->toArray();
        $roles = $this->configurableRoles();

        foreach ($types as $type) {
            foreach ($roles as $role) {
                $enabled = !empty($data[$type][$role]);
                NotificationRoleSetting::updateOrCreate(
                    ['notification_type' => $type, 'role_name' => $role],
                    ['enabled' => $enabled]
                );
            }
        }

        return back()->with('success', 'Pengaturan notifikasi berhasil disimpan.');
    }
}
