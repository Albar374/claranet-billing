<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    use CompressesImageUpload;

    public function index(Request $request)
    {
        return view('profile.index', [
            'user'        => auth()->user(),
            'layout'      => $this->detectLayout($request),
            'canEditName' => $this->canEditOwnName(),
        ]);
    }

    /**
     * Apakah user ini boleh mengubah nama sendiri?
     *
     * Teknisi TIDAK boleh. Namanya dipakai sebagai identitas di tiket, laporan
     * teknisi, riwayat stok barang, dan log sistem — kalau bisa diganti sendiri,
     * jejak pekerjaan jadi sulit ditelusuri. Perubahan nama lewat admin
     * (Manajemen User).
     *
     * Memakai portalType() (kolom `portal` di tabel roles), BUKAN hasRole('Teknisi'):
     *   - role portal boleh bernama bebas, yang menentukan adalah kolom portal-nya;
     *   - admin yang kebetulan juga memegang role Teknisi tetap boleh ubah nama,
     *     karena portalType() mengabaikan role admin.
     */
    private function canEditOwnName(): bool
    {
        return auth()->user()?->portalType() !== 'teknisi';
    }

    /**
     * Tentukan layout sesuai role user yang sedang login.
     * Reseller → reseller-portal, Teknisi/Gudang → staff-portal, lainnya → app.
     */
    private function detectLayout(Request $request): string
    {
        $user = auth()->user();
        if (!$user) return 'layouts.app';

        // Cek dari URL prefix dulu (kalau diakses dari route portal-specific)
        $path = $request->path();
        if (str_starts_with($path, 'reseller/')) return 'layouts.reseller-portal';
        if (str_starts_with($path, 'teknisi/') || str_starts_with($path, 'gudang/')) {
            return 'layouts.staff-portal';
        }

        // Akses /profile langsung: pilih layout dari atribut `portal` role (andal),
        // bukan sekadar nama role — role portal boleh bernama bebas (mis. "Mitra"),
        // yang penting kolom portal-nya. Kalau pakai hasRole('Reseller') saja, reseller
        // dengan nama role lain akan salah dapat layout admin → semua menu admin muncul.
        return match ($user->portalType()) {
            'reseller'                   => 'layouts.reseller-portal',
            'teknisi', 'gudang', 'sales' => 'layouts.staff-portal',
            default                      => 'layouts.app',
        };
    }

    public function update(Request $request)
    {
        $user = auth()->user();

        // Field `name` hanya divalidasi (dan karenanya hanya diterima) bila user
        // memang berhak mengubahnya. Dicek di server karena atribut `disabled`
        // di form gampang dilepas dari browser.
        $rules = [
            'email' => 'required|email|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:20',
        ];
        if ($this->canEditOwnName()) {
            $rules['name'] = 'required|string|max:100';
        }

        $data = $request->validate($rules);

        // Sabuk pengaman: validate() memang hanya mengembalikan key yang ada di
        // $rules, tapi ini batas hak akses — jangan bergantung pada satu lapis saja.
        if (!$this->canEditOwnName()) {
            unset($data['name']);
        }

        $user->update($data);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password'         => 'required|min:8|confirmed',
        ]);

        $user = auth()->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak sesuai.'])->withInput();
        }

        $user->update(['password' => Hash::make($request->password)]);

        // Revoke semua API token (Sanctum) milik user ini
        if (method_exists($user, 'tokens')) {
            $user->tokens()->delete();
        }

        // Hapus semua sesi lain di driver database (selain sesi aktif sekarang)
        if (config('session.driver') === 'database' && $request->session()->getId()) {
            try {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            } catch (\Throwable $e) {
                // Tabel belum ada / kolom user_id tidak tersedia — lewati saja
            }
        }

        // Regenerate session ID di sesi yang masih aktif
        $request->session()->regenerate();

        return back()->with('success_password', 'Password berhasil diubah. Sesi lain telah dikeluarkan.');
    }

    // ── Lock Screen PIN (6 digit) ──────────────────────────────────────────────
    /**
     * Set / ganti PIN lock screen. Wajib 6 digit angka + konfirmasi (input 2×) agar
     * tidak salah ketik. Dipanggil dari pop-up paksa maupun halaman Profil.
     * Mengembalikan JSON (dipakai pop-up AJAX) atau redirect (form Profil).
     */
    public function setLockPin(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'pin'              => ['required', 'digits:6'],
            'pin_confirmation' => ['required', 'same:pin'],
        ], [
            'pin.required'          => 'PIN wajib diisi.',
            'pin.digits'            => 'PIN harus 6 digit angka.',
            'pin_confirmation.same' => 'Konfirmasi PIN tidak sama.',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $validator->errors()->first()], 422);
            }
            return back()->withErrors($validator, 'lockpin');
        }

        $user = auth()->user();
        $user->forceFill([
            'lock_pin'        => Hash::make($request->input('pin')),
            'lock_pin_set_at' => now(),
        ])->save();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }
        return back()->with('success_lockpin', 'PIN lock screen berhasil disimpan.');
    }

    /**
     * Verifikasi PIN lock screen (AJAX dari overlay lock). Return {ok:bool}.
     * Logika 3× salah → logout ditangani di sisi klien (menghitung kegagalan).
     */
    public function verifyLockPin(Request $request)
    {
        $request->validate(['pin' => ['required', 'digits:6']]);

        $user = auth()->user();
        if (!$user->lock_pin) {
            // Belum set PIN → tak ada yang diverifikasi.
            return response()->json(['ok' => false, 'not_set' => true], 422);
        }

        $ok = Hash::check($request->input('pin'), $user->lock_pin);
        return response()->json(['ok' => $ok], $ok ? 200 : 422);
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $user = auth()->user();

        if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
            Storage::disk('public')->delete($user->avatar);
        }

        $path = $this->storeUpload($request->file('avatar'), 'avatars');
        $user->update(['avatar' => $path]);

        return back()->with('success', 'Foto profil berhasil diperbarui.');
    }

    public function deleteAvatar()
    {
        $user = auth()->user();

        if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
            Storage::disk('public')->delete($user->avatar);
        }

        $user->update(['avatar' => null]);

        return back()->with('success', 'Foto profil berhasil dihapus.');
    }
}
