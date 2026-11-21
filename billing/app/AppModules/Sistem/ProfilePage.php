<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppPage;
use App\AppModules\Field;
use App\AppModules\Sistem\Support\RawAction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Akun → Profile (ProfileController). Tersedia untuk SEMUA user staf (admin & portal teknisi/gudang/
 * sales/reseller) seperti route web `profile` (ALWAYS_ALLOWED). Data akun + aksi ke route web asli:
 * profile.update (nama — tidak untuk portal teknisi, sama dengan canEditOwnName —, email, HP),
 * profile.password (semua token API ikut dicabut oleh web → aplikasi perlu login ulang),
 * profile.avatar / profile.avatar.delete, lock.set (PIN lock screen 6 digit).
 */
class ProfilePage extends AppPage
{
    public function key(): string { return 'my-profile'; }
    public function menuRoutes(): array { return ['profile']; }
    public function title(): string { return 'Profile'; }
    public function icon(): string { return 'fa-user'; }

    public function canView(User $user): bool { return true; }
    public function canWrite(User $user): bool { return true; }

    /** Sama dengan ProfileController::canEditOwnName. */
    private function canEditName(?User $u): bool
    {
        return $u?->portalType() !== 'teknisi';
    }

    private static function avatarUrl(?string $path): ?string
    {
        if (!$path) return null;
        return preg_match('#^https?://#i', $path) ? $path : Storage::disk('public')->url($path);
    }

    public function blocks(User $user, Request $request): array
    {
        $user->refresh();
        $avatar = self::avatarUrl($user->avatar);
        $pinSet = !empty($user->getAttributes()['lock_pin'] ?? null);

        return [
            $avatar ? ['type' => 'image', 'url' => $avatar, 'height' => 160]
                : ['type' => 'text', 'text' => 'Belum ada foto profil.', 'tone' => 'neutral'],
            ['type' => 'kv', 'title' => 'Informasi Akun', 'items' => [
                ['label' => 'Nama', 'display' => $user->name ?: '-'],
                ['label' => 'Username', 'display' => $user->username ?: '-'],
                ['label' => 'Email', 'display' => $user->email ?: '-'],
                ['label' => 'No. HP', 'display' => $user->phone ?: '-'],
                ['label' => 'Role', 'display' => $user->getRoleNames()->implode(', ') ?: '-'],
                ['label' => 'Login Terakhir', 'display' => $user->last_login ? Field::formatDate($user->last_login, 'datetime') : '-'],
                ['label' => 'PIN Lock Screen', 'display' => $pinSet ? 'Sudah diatur' . ($user->lock_pin_set_at ? ' (' . Field::formatDate($user->lock_pin_set_at, 'datetime') . ')' : '') : 'Belum diatur',
                    'tone' => $pinSet ? 'success' : 'warning'],
            ]],
            $this->canEditName($user) ? null : ['type' => 'text', 'tone' => 'info', 'text' => 'Nama akun teknisi hanya bisa diubah admin (Manajemen User).'],
            ['type' => 'actions', 'items' => array_values(array_filter(['edit', 'avatar', $avatar ? 'avatar-delete' : null, 'password', 'pin']))],
        ];
    }

    public function actions(): array
    {
        $u = $this->user;
        $canName = $this->canEditName($u);

        return [
            RawAction::make('edit', 'Ubah Profil')->route('profile.update')->method('PUT')->icon('fa-user-pen')->global()->params(fn () => [])
                ->fields(array_values(array_filter([
                    $canName ? Field::make('name', 'Nama Lengkap')->required()->max(100)->default($u?->name) : null,
                    Field::make('email', 'Email')->type('email')->required()->default($u?->email),
                    Field::make('phone', 'No. HP')->type('phone')->max(20)->default($u?->phone),
                ])))
                ->input(function ($m, array $data) use ($u, $canName) {
                    $out = [
                        'email' => array_key_exists('email', $data) ? $data['email'] : $u?->email,
                        'phone' => array_key_exists('phone', $data) ? $data['phone'] : $u?->phone,
                    ];
                    if ($canName) $out['name'] = array_key_exists('name', $data) ? $data['name'] : $u?->name;
                    return $out;
                }),
            Action::make('avatar', 'Ganti Foto')->route('profile.avatar')->icon('fa-camera')->tone('neutral')->global()->params(fn () => [])
                ->fields([Field::make('avatar', 'Foto Profil')->type('image')->required()->help('PNG/JPG/WEBP, maks. 2 MB')]),
            Action::make('avatar-delete', 'Hapus Foto')->route('profile.avatar.delete')->method('DELETE')->icon('fa-trash')->tone('danger')->global()
                ->params(fn () => [])->confirm('Hapus foto profil?')
                ->visible(fn ($m, User $usr) => !empty($usr->fresh()?->avatar)),
            Action::make('password', 'Ganti Password')->route('profile.password')->method('PUT')->icon('fa-key')->tone('warning')->global()->params(fn () => [])
                ->confirm('Setelah password diganti, semua sesi lain & login aplikasi akan dikeluarkan (perlu login ulang). Lanjutkan?')
                ->fields([
                    Field::make('current_password', 'Password Saat Ini')->type('password')->required(),
                    Field::make('password', 'Password Baru')->type('password')->required()->min(8)->help('Minimal 8 karakter'),
                    Field::make('password_confirmation', 'Konfirmasi Password Baru')->type('password')->required(),
                ]),
            Action::make('pin', 'Atur PIN Lock Screen')->route('lock.set')->icon('fa-lock')->tone('neutral')->global()->params(fn () => [])
                ->fields([
                    Field::make('pin', 'PIN Baru (6 digit)')->type('password')->required()->min(6)->max(6)->placeholder('6 digit angka'),
                    Field::make('pin_confirmation', 'Ulangi PIN')->type('password')->required()->min(6)->max(6),
                ]),
        ];
    }
}
