<?php

namespace App\Http\Controllers;

use App\Models\InstallationRequest;
use App\Models\Setting;
use App\Services\Signup\SignupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * PENDAFTARAN ONLINE — halaman publik /daftar (wizard 4 langkah), cek area, lacak status,
 * dan saklar admin (signup_enabled). Logika bersama di App\Services\Signup\SignupService.
 */
class OnlineSignupController extends Controller
{
    // ── Publik ───────────────────────────────────────────────────────────────

    /** GET /daftar — form pendaftaran (atau pesan "ditutup" bila signup_enabled = 0). */
    public function form(Request $request)
    {
        if (!SignupService::enabled()) {
            return view('signup.closed');
        }

        $packages = SignupService::publicPackages();
        $selected = (int) $request->query('paket', 0);
        if (!$packages->contains('id', $selected)) $selected = 0;

        // Captcha matematika (session sama dengan modal landing → /captcha-math tetap berlaku).
        if (!session()->has('req_captcha_a') || !session()->has('req_captcha_b')) {
            session(['req_captcha_a' => rand(1, 20), 'req_captcha_b' => rand(1, 20)]);
        }

        return view('signup.form', [
            'packages'        => $packages,
            'selectedPackage' => $selected,
            'captchaA'        => (int) session('req_captcha_a'),
            'captchaB'        => (int) session('req_captcha_b'),
        ]);
    }

    /** POST /daftar/cek-area — hanya {status,label,message}; tidak pernah membocorkan data ODP/pelanggan. */
    public function checkArea(Request $request)
    {
        if (!SignupService::enabled()) {
            return response()->json(['status' => 'belum', 'label' => 'Pendaftaran ditutup', 'message' => 'Pendaftaran online sedang ditutup.'], 403);
        }

        $v = Validator::make($request->all(), [
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);
        if ($v->fails()) {
            return response()->json([
                'status'  => 'belum',
                'label'   => 'Lokasi tidak valid',
                'message' => 'Tandai lokasi Anda di peta terlebih dahulu.',
            ], 422);
        }

        $res = SignupService::publicCoverage((float) $request->input('lat'), (float) $request->input('lng'));

        return response()->json([
            'status'  => $res['status'],
            'label'   => $res['label'],
            'message' => $res['message'],
        ]);
    }

    /** POST /daftar — simpan pendaftaran (JSON). */
    public function store(Request $request)
    {
        if (!SignupService::enabled()) {
            return response()->json(['success' => false, 'message' => 'Pendaftaran online sedang ditutup.'], 403);
        }

        // Honeypot: bot mengisi field tersembunyi → pura-pura sukses, tidak disimpan.
        if (filled($request->input('website'))) {
            Log::info('Signup: honeypot terisi, pendaftaran diabaikan.', ['ip' => $request->ip()]);
            return response()->json([
                'success' => true,
                'message' => 'Terima kasih! Pendaftaran Anda sudah kami terima.',
            ]);
        }

        // Captcha matematika — selalu diregenerasi setelah percobaan (anti-reuse).
        $capA   = (int) session('req_captcha_a', 0);
        $capB   = (int) session('req_captcha_b', 0);
        $answer = $request->input('captcha_answer');
        $newA = rand(1, 20); $newB = rand(1, 20);
        session(['req_captcha_a' => $newA, 'req_captcha_b' => $newB]);
        $captcha = ['a' => $newA, 'b' => $newB];

        if (!$capA && !$capB) {
            return response()->json(['success' => false, 'message' => 'Sesi verifikasi kedaluwarsa. Silakan jawab pertanyaan verifikasi yang baru.', 'captcha' => $captcha], 422);
        }
        if (!is_numeric($answer) || (int) $answer !== $capA + $capB) {
            return response()->json(['success' => false, 'message' => 'Jawaban verifikasi salah. Coba lagi.', 'captcha' => $captcha], 422);
        }

        $rules = SignupService::rules();
        $rules['whatsapp'] = 'required|string|max:20|regex:/^[0-9+\-\s]{8,}$/';
        $messages = SignupService::messages() + [
            'whatsapp.regex'    => 'Nomor WhatsApp minimal 8 digit angka.',
            'name.required'     => 'Nama lengkap wajib diisi.',
            'address.required'  => 'Alamat lengkap wajib diisi.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'nik.required'      => 'NIK wajib diisi.',
            'email.required'    => 'Email wajib diisi.',
            'email.email'       => 'Format email tidak valid.',
            'package_id.exists' => 'Paket yang dipilih tidak tersedia.',
            '*.image'           => 'File harus berupa gambar.',
            '*.max'             => 'Isian terlalu panjang / file terlalu besar (maks. 5 MB).',
        ];
        $v = Validator::make($request->all(), $rules, $messages);
        if ($v->fails()) {
            return response()->json([
                'success' => false,
                'message' => $v->errors()->first(),
                'errors'  => $v->errors(),
                'captcha' => $captcha,
            ], 422);
        }

        $data = $v->validated();
        $data['whatsapp'] = SignupService::normalizeWhatsapp($data['whatsapp']);

        // Duplikat: nomor sama dengan request pending < 24 jam → arahkan ke link lacak yang ada.
        if ($dup = SignupService::recentDuplicate($data['whatsapp'])) {
            return response()->json([
                'success'        => true,
                'duplicate'      => true,
                'message'        => 'Nomor WhatsApp ini sudah mendaftar dan sedang kami proses. Anda bisa memantau statusnya lewat link di bawah.',
                'request_number' => '#' . $dup->id,
                'track_url'      => SignupService::trackUrl($dup),
                'captcha'        => $captcha,
            ]);
        }

        try {
            $data = SignupService::storePhotos($request, $data);
        } catch (\Throwable $e) {
            Log::warning('Signup: unggah foto gagal: ' . $e->getMessage());
            unset($data['id_card_photo'], $data['house_photo']);
        }

        $req = SignupService::createRequest($data);
        SignupService::notifyReceived($req);

        return response()->json([
            'success'        => true,
            'message'        => 'Pendaftaran berhasil dikirim! Tim kami akan segera menghubungi Anda melalui WhatsApp.',
            'request_number' => '#' . $req->id,
            'track_url'      => SignupService::trackUrl($req),
            'coverage'       => $req->coverage_status ? SignupService::coverageInfo($req->coverage_status) : null,
            'captcha'        => $captcha,
        ] + \App\Http\Controllers\Features\BookingPublicController::signupBooking($request, $req)); // BOOKING JADWAL PEMASANGAN (kosong bila mati)
    }

    /** GET /daftar/status/{token} — timeline status pendaftaran. */
    public function status(string $token)
    {
        abort_unless(SignupService::trackingReady(), 404);
        $req = InstallationRequest::with('package')->where('track_token', $token)->firstOrFail();

        $timeline = SignupService::timeline($req);
        $current  = 'diterima';
        foreach ($timeline as $s) if ($s['done']) $current = $s['key'];

        return view('signup.status', [
            'req'      => $req,
            'timeline' => $timeline,
            'current'  => $current,
            'coverage' => $req->coverage_status ? SignupService::coverageInfo($req->coverage_status) : null,
            'maskedName' => SignupService::maskName($req->name),
        ]);
    }

    /** GET /daftar/cek — form cari status (nomor WA + nomor request). */
    public function lookupForm()
    {
        return view('signup.lookup');
    }

    /** POST /daftar/cek — cari request lalu arahkan ke halaman status. */
    public function lookup(Request $request)
    {
        $data = $request->validate([
            'whatsapp'       => 'required|string|max:20',
            'request_number' => 'required|string|max:20',
        ], [
            'whatsapp.required'       => 'Nomor WhatsApp wajib diisi.',
            'request_number.required' => 'Nomor request wajib diisi.',
        ]);

        $id       = (int) preg_replace('/\D/', '', $data['request_number']);
        $variants = SignupService::whatsappVariants($data['whatsapp']);

        $req = ($id > 0 && $variants)
            ? InstallationRequest::whereKey($id)->whereIn('whatsapp', $variants)->first()
            : null;

        if (!$req) {
            return back()->withInput()->with('error', 'Pendaftaran tidak ditemukan. Periksa kembali nomor WhatsApp dan nomor request Anda.');
        }

        $url = SignupService::trackUrl($req);
        if (!SignupService::trackingReady()) {
            return back()->withInput()->with('error', 'Fitur lacak status belum tersedia. Silakan hubungi kami.');
        }
        return redirect()->to($url);
    }

    // ── Admin ────────────────────────────────────────────────────────────────

    /** POST installation-requests/signup-settings — saklar pendaftaran online. */
    public function updateSettings(Request $request)
    {
        $data = $request->validate(['signup_enabled' => 'required|in:0,1']);
        Setting::set('signup_enabled', $data['signup_enabled'], 'Pendaftaran Online Aktif', 'text', 'signup');

        return back()->with('success', $data['signup_enabled'] === '1'
            ? 'Pendaftaran online diaktifkan.'
            : 'Pendaftaran online ditutup sementara.');
    }
}
