<?php

namespace App\Services;

use App\Models\HrAttendanceRecord;
use App\Models\HrAuditLog;
use App\Models\HrEmployee;
use App\Models\HrFaceProfile;
use App\Models\HrLeaveRequest;
use App\Models\HrNotificationLog;
use App\Models\HrOfficeLocation;
use App\Models\HrShift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Logika inti modul Absensi (port dari Pandawa HR): verifikasi wajah
 * (descriptor face-api.js 128-d), liveness, geofence GPS, deteksi fake GPS,
 * penentuan status (terlambat / pulang cepat / shift malam), notifikasi & audit.
 */
class AbsensiService
{
    public const DESCRIPTOR_MODEL = 'face-api-js-v1';

    /** Pengaturan modul + default (disimpan di tabel settings, group "absensi"). */
    public const SETTINGS = [
        'absensi_face_threshold'    => ['0.62', 'Ambang jarak wajah (makin kecil makin ketat)'],
        'absensi_liveness_min'      => ['0.7',  'Skor liveness minimum'],
        'absensi_gps_max_age'       => ['90',   'Umur maksimum data GPS (detik)'],
        'absensi_gps_max_accuracy'  => ['300',  'Toleransi akurasi GPS maksimum (meter)'],
        'absensi_enroll_samples'    => ['3',    'Jumlah sampel wajah saat rekam wajah'],
        'absensi_self_enroll'       => ['1',    'Karyawan boleh rekam wajah sendiri (sekali)'],
        'absensi_notify_wa'         => ['1',    'Kirim notifikasi WhatsApp'],
        'absensi_notify_email'      => ['0',    'Kirim notifikasi email'],
        'absensi_reminder_enabled'  => ['1',    'Pengingat check-in & alert terlambat'],
        'absensi_admin_phone'       => ['',     'No. WA admin HR (notif izin baru & fake GPS)'],
    ];

    public static function setting(string $key): string
    {
        return (string) setting($key, self::SETTINGS[$key][0] ?? '');
    }

    // ── Karyawan = user billing dengan role wajib absen ──────────────────────
    /**
     * Role yang tidak pernah wajib absen (mitra). Developer / super-admin ikut absen
     * (akun admin utama juga karyawan); bisa dikecualikan lewat Pengaturan Absensi
     * atau "Wajib absen" per karyawan.
     */
    public static function excludedRoles(): array
    {
        return ['Reseller'];
    }

    /** Daftar role yang bisa dipilih di pengaturan. */
    public static function availableRoles(): \Illuminate\Support\Collection
    {
        // Dipanggil di setiap render sidebar — cukup satu query per request.
        return once(fn () => \Spatie\Permission\Models\Role::where('guard_name', 'web')
            ->whereNotIn('name', self::excludedRoles())
            ->where(fn ($q) => $q->whereNull('portal')->orWhere('portal', '!=', 'reseller'))
            ->orderBy('name')->pluck('name'));
    }

    /** Role wajib absen (setting JSON; default = semua role kecuali mitra/developer). */
    public static function attendanceRoles(): array
    {
        $raw = setting('absensi_roles');
        $roles = $raw === null ? null : json_decode((string) $raw, true);
        return is_array($roles) ? array_values($roles) : self::availableRoles()->all();
    }

    /** Role wajib absen yang masih ada & boleh dipilih (role terhapus/diganti diabaikan). */
    public static function effectiveRoles(): array
    {
        return array_values(array_intersect(self::attendanceRoles(), self::availableRoles()->all()));
    }

    /** User ini wajib absen? (akun aktif + punya role wajib absen; mitra tidak pernah). */
    public static function isEligible(?User $user): bool
    {
        if (!$user || !$user->is_active || $user->portalType() === 'reseller') return false;
        // Teknisi mitra adalah staf reseller, bukan karyawan ISP — tidak ikut absensi/HR ISP.
        if ($user->isTeknisiMitra()) return false;
        $roles = self::effectiveRoles();
        return $roles && $user->roles->pluck('name')->intersect($roles)->isNotEmpty();
    }

    /** Ambil / buat profil absensi user (dan sinkronkan nama & HP dari akun). */
    public static function profileFor(User $user): HrEmployee
    {
        $profile = HrEmployee::firstOrNew(['user_id' => $user->id]);
        if (!$profile->exists) {
            $profile->is_active     = true;
            $profile->employee_code = $user->username ?: 'EMP' . str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
            $profile->title         = $user->roles->pluck('name')->first();
        }
        $profile->full_name = $user->name;
        $profile->phone     = $profile->phone ?: $user->phone;
        if ($profile->isDirty()) {
            if (HrEmployee::where('employee_code', $profile->employee_code)->where('user_id', '!=', $user->id)->exists()) {
                $profile->employee_code = $profile->employee_code . '-' . $user->id;
            }
            $profile->save();
        }
        return $profile;
    }

    /**
     * Pastikan semua user aktif dengan role wajib absen punya profil. Profil user
     * yang tidak lagi memenuhi syarat dibiarkan (riwayat tetap ada) — tersaring
     * otomatis oleh scope HrEmployee::attending(); is_active murni pembebasan admin.
     */
    public static function syncProfiles(): void
    {
        $roles = self::effectiveRoles();
        if (!$roles) return;

        $users = User::with('roles')->where('is_active', true)->role($roles)->get()
            ->filter(fn ($u) => $u->portalType() !== 'reseller')
            ->whereNotIn('id', User::teknisiMitraUserIds());
        foreach ($users as $user) {
            self::profileFor($user);
        }
    }

    // ── Geo ──────────────────────────────────────────────────────────────────
    public static function haversine(float $latA, float $lngA, float $latB, float $lngB): float
    {
        $dLat = deg2rad($latB - $latA);
        $dLng = deg2rad($lngB - $lngA);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($latA)) * cos(deg2rad($latB)) * sin($dLng / 2) ** 2;
        return 2 * 6371000 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public static function inferFakeGps(float $lat, float $lng, bool $externalFlag): bool
    {
        if ($externalFlag) return true;
        if (!is_finite($lat) || !is_finite($lng)) return true;
        if ($lat == 0.0 && $lng == 0.0) return true;
        if (abs($lat) > 90 || abs($lng) > 180) return true;
        return false;
    }

    public static function locationTolerance(float $accuracy, float $maxAccuracy): float
    {
        if (!is_finite($accuracy) || $accuracy <= 0) return 0;
        return min($accuracy, $maxAccuracy);
    }

    // ── Face ─────────────────────────────────────────────────────────────────
    public static function euclidean(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw ValidationException::withMessages(['face' => 'Panjang descriptor wajah tidak cocok. Rekam ulang wajah Anda.']);
        }
        $total = 0.0;
        foreach ($a as $i => $v) {
            $d = (float) $v - (float) $b[$i];
            $total += $d * $d;
        }
        return sqrt($total);
    }

    public static function averageDescriptor(array $samples): array
    {
        $samples = array_values(array_filter($samples, fn ($s) => is_array($s) && count($s) > 0));
        if (!$samples) {
            throw ValidationException::withMessages(['face' => 'Sampel wajah wajib diisi.']);
        }
        $len = count($samples[0]);
        $sum = array_fill(0, $len, 0.0);
        foreach ($samples as $s) {
            for ($i = 0; $i < $len; $i++) $sum[$i] += (float) ($s[$i] ?? 0);
        }
        return array_map(fn ($v) => $v / count($samples), $sum);
    }

    /** Descriptor referensi: rata-rata sampel dgn model yang sama; fallback ke referenceDescriptor. */
    public static function referenceDescriptor(HrFaceProfile $profile, string $model): array
    {
        $matching = collect($profile->samples ?? [])
            ->filter(fn ($s) => is_array($s) && ($s['descriptorModel'] ?? self::DESCRIPTOR_MODEL) === $model && !empty($s['descriptor']))
            ->pluck('descriptor')
            ->all();

        return $matching ? self::averageDescriptor($matching) : (array) $profile->reference_descriptor;
    }

    /** Simpan / perbarui profil wajah dari sampel hasil capture face-api.js. */
    public function enrollFace(HrEmployee $employee, array $samples, string $actor, ?float $threshold = null): HrFaceProfile
    {
        $clean = [];
        foreach ($samples as $s) {
            $desc = array_map('floatval', (array) ($s['descriptor'] ?? []));
            if (count($desc) !== 128) {
                throw ValidationException::withMessages(['samples' => 'Descriptor wajah tidak valid (harus 128 dimensi).']);
            }
            $clean[] = [
                'descriptor'      => $desc,
                'confidence'      => (float) ($s['confidence'] ?? 0),
                'livenessScore'   => (float) ($s['livenessScore'] ?? 0),
                'descriptorModel' => (string) ($s['descriptorModel'] ?? self::DESCRIPTOR_MODEL),
                'createdAt'       => (string) ($s['createdAt'] ?? now()->toIso8601String()),
            ];
        }
        if (!$clean) {
            throw ValidationException::withMessages(['samples' => 'Sampel wajah wajib diisi.']);
        }

        $reference = self::averageDescriptor(array_column($clean, 'descriptor'));
        $existing  = $employee->faceProfile;
        $model     = $clean[0]['descriptorModel'];
        $preserved = collect($existing?->samples ?? [])->filter(fn ($s) => ($s['descriptorModel'] ?? self::DESCRIPTOR_MODEL) !== $model)->values()->all();
        $all       = array_merge($preserved, $clean);

        $profile = HrFaceProfile::updateOrCreate(
            ['employee_id' => $employee->id],
            [
                'reference_descriptor' => $reference,
                'samples'              => $all,
                'confidence_threshold' => $threshold ?? $existing?->confidence_threshold ?? (float) self::setting('absensi_face_threshold'),
                'sample_count'         => count($all),
                'updated_by'           => $actor,
            ]
        );

        $this->audit('FACE_ENROLLMENT', 'FACE_PROFILE', $employee->id, ['samples' => count($clean)]);

        return $profile;
    }

    // ── Status ───────────────────────────────────────────────────────────────
    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);
        return $h * 60 + $m;
    }

    /** Port dari resolveAttendanceStatus (termasuk shift malam yang melewati tengah malam). */
    public static function resolveStatus(HrShift $shift, string $type, Carbon $capturedAt): string
    {
        $start    = self::minutes($shift->start_time);
        $end      = self::minutes($shift->end_time);
        $captured = $capturedAt->hour * 60 + $capturedAt->minute;
        $overnight = $end < $start;

        if ($type === 'CHECK_IN') {
            $effective = $captured;
            if ($overnight && $captured + 720 < $start) {
                $effective += 1440;
            }
            return $effective > $start + $shift->grace_period_minutes ? 'LATE' : 'PRESENT';
        }

        if ($overnight && $captured > $end + 720) {
            return 'EARLY_LEAVE';
        }
        return $captured < $end - $shift->early_leave_tolerance_minutes ? 'EARLY_LEAVE' : 'PRESENT';
    }

    // ── Scan (check-in / check-out) ──────────────────────────────────────────
    /**
     * @param array $input attendance_type, shift_id, descriptor[], descriptor_model, liveness_passed,
     *                     liveness_score, latitude, longitude, accuracy, location_captured_at (ms),
     *                     is_mocked, note
     */
    public function scan(HrEmployee $employee, array $input, ?string $userAgent = null, ?string $ip = null): HrAttendanceRecord
    {
        $type = $input['attendance_type'];
        $now  = now();

        // 1. Validasi umur & sinkronisasi timestamp lokasi.
        $locAtMs  = (int) ($input['location_captured_at'] ?? 0);
        $locAt    = $locAtMs > 0 ? Carbon::createFromTimestampMs($locAtMs)->setTimezone($now->getTimezone()) : $now;
        $maxAgeMs = (int) self::setting('absensi_gps_max_age') * 1000;
        if ($locAt->greaterThan($now->copy()->addSeconds(15))) {
            $this->fail('Timestamp lokasi tidak sinkron dengan server. Periksa jam perangkat Anda.');
        }
        if ($now->diffInMilliseconds($locAt, true) > $maxAgeMs) {
            $this->fail('Lokasi sudah terlalu lama. Ambil ulang lokasi lalu coba lagi.');
        }

        // 2. Karyawan aktif & sudah rekam wajah.
        if (!$employee->is_active) {
            $this->fail('Akun karyawan tidak aktif.');
        }
        $profile = $employee->faceProfile;
        if (!$profile) {
            $this->fail('Face profile belum dienroll. Rekam wajah terlebih dahulu.');
        }

        // 3. Shift dari jadwal (pengecualian tanggal > pola mingguan > shift default).
        //    Check-out memakai shift check-in hari itu walau jadwal diubah di tengah hari.
        $inShiftId = $type === 'CHECK_OUT' ? HrAttendanceRecord::where('employee_id', $employee->id)->where('attendance_type', 'CHECK_IN')
            ->whereBetween('captured_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])->value('shift_id') : null;
        $plan = HrScheduleService::forDate($employee, $now);
        if ($inShiftId) {
            $shift = HrShift::find($inShiftId);
        } elseif ($plan['blocks']) {
            $this->fail('Hari ini jadwal Anda LIBUR. Hubungi HR / koordinator bila tetap harus bekerja.');
        } elseif ($plan['shift']) {
            if ((int) $input['shift_id'] !== (int) $plan['shift']->id) {
                $this->fail('Shift yang dipilih tidak sesuai dengan shift Anda.');
            }
            $shift = $plan['shift'];
        } else {
            $shift = HrShift::active()->find($input['shift_id']);
        }
        if (!$shift || !$shift->is_active) {
            $this->fail('Shift tidak ditemukan atau tidak aktif.');
        }

        // 4. Fake GPS.
        $lat = (float) $input['latitude'];
        $lng = (float) $input['longitude'];
        $acc = (float) ($input['accuracy'] ?? 0);
        if (self::inferFakeGps($lat, $lng, (bool) ($input['is_mocked'] ?? false))) {
            $this->notifyAdmin('FAKE_GPS_DETECTED', "⚠️ *Indikasi Fake GPS*\nKaryawan: {$employee->full_name} ({$employee->employee_code})\nKoordinat: {$lat}, {$lng}\nWaktu: " . $now->format('d/m/Y H:i'));
            $this->audit('FAKE_GPS_DETECTED', 'ATTENDANCE', null, ['employee_id' => $employee->id, 'lat' => $lat, 'lng' => $lng], 'EMPLOYEE', $employee);
            $this->fail('Lokasi tidak valid atau terindikasi spoofing GPS.');
        }

        // 5. Liveness.
        $livenessScore = (float) ($input['liveness_score'] ?? 0);
        if (!filter_var($input['liveness_passed'] ?? false, FILTER_VALIDATE_BOOLEAN) || $livenessScore < (float) self::setting('absensi_liveness_min')) {
            $this->fail('Liveness detection gagal. Kedipkan mata dan gerakkan kepala sedikit lalu coba lagi.');
        }

        // 6–7. Verifikasi wajah.
        $model     = (string) ($input['descriptor_model'] ?? self::DESCRIPTOR_MODEL);
        $reference = self::referenceDescriptor($profile, $model);
        $descriptor = array_map('floatval', (array) $input['descriptor']);
        $distance  = self::euclidean($descriptor, $reference);
        $confidence = max(0, min(1, 1 - $distance));
        if ($distance > $profile->confidence_threshold) {
            $this->audit('FACE_MISMATCH', 'ATTENDANCE', null, ['employee_id' => $employee->id, 'distance' => round($distance, 4)], 'EMPLOYEE', $employee);
            $this->fail('Verifikasi wajah gagal. Pastikan wajah terlihat jelas dan pencahayaan cukup.');
        }

        // 8. Geofence: lokasi kantor karyawan, atau kantor aktif terdekat.
        $office = $employee->officeLocation && $employee->officeLocation->is_active
            ? $employee->officeLocation
            : HrOfficeLocation::active()->get()
                ->sortBy(fn ($o) => self::haversine($lat, $lng, $o->latitude, $o->longitude))
                ->first();
        if (!$office) {
            $this->fail('Belum ada lokasi kantor aktif. Hubungi admin.');
        }
        $distanceM = self::haversine($lat, $lng, $office->latitude, $office->longitude);
        $allowed   = $office->radius_meters + self::locationTolerance($acc, (float) self::setting('absensi_gps_max_accuracy'));
        if ($distanceM > $allowed) {
            $this->fail(sprintf('Anda berada di luar radius lokasi kerja yang diizinkan (jarak: %dm, batas: %dm).', round($distanceM), round($allowed)));
        }

        // 9. Status.
        $status = self::resolveStatus($shift, $type, $now);

        // 10–11. Simpan (cegah duplikat per hari) dalam transaksi.
        $record = DB::transaction(function () use ($employee, $type, $status, $office, $shift, $input, $lat, $lng, $acc, $distanceM, $confidence, $livenessScore, $userAgent, $ip, $now) {
            // Kunci baris karyawan agar dua request bersamaan tidak lolos cek duplikat.
            HrEmployee::whereKey($employee->id)->lockForUpdate()->first();

            $today = HrAttendanceRecord::where('employee_id', $employee->id)
                ->whereBetween('captured_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]);

            if ((clone $today)->where('attendance_type', $type)->exists()) {
                $this->fail($type === 'CHECK_IN' ? 'Check-in hari ini sudah tercatat.' : 'Check-out hari ini sudah tercatat.');
            }
            if ($type === 'CHECK_OUT' && !(clone $today)->where('attendance_type', 'CHECK_IN')->exists()) {
                $this->fail('Anda harus melakukan check-in terlebih dahulu sebelum check-out.');
            }

            $record = HrAttendanceRecord::create([
                'employee_id'        => $employee->id,
                'office_location_id' => $office->id,
                'shift_id'           => $shift->id,
                'attendance_type'    => $type,
                'status'             => $status,
                'note'               => $input['note'] ?? null,
                'latitude'           => $lat,
                'longitude'          => $lng,
                'accuracy'           => $acc,
                'distance_meters'    => round($distanceM, 2),
                'face_confidence'    => round($confidence, 4),
                'liveness_score'     => $livenessScore,
                'fake_gps_detected'  => false,
                'branch_code'        => $office->branch_code,
                'user_agent'         => mb_substr((string) $userAgent, 0, 500),
                'ip_address'         => $ip,
                'captured_at'        => $now,
            ]);

            $employee->forceFill(['last_active_at' => $now])->save();

            return $record;
        });

        $this->audit($type, 'ATTENDANCE', $record->id, ['status' => $status, 'distance' => round($distanceM)], 'EMPLOYEE', $employee);

        $label = $type === 'CHECK_IN' ? 'Check-in' : 'Check-out';
        $this->notifyEmployee($employee, 'ATTENDANCE_SUCCESS', "Absensi berhasil",
            "✅ *{$label} berhasil*\nNama: {$employee->full_name}\nWaktu: " . $now->format('d/m/Y H:i') .
            "\nLokasi: {$office->name}\nStatus: " . (HrAttendanceRecord::STATUSES[$status] ?? $status),
            ['record_id' => $record->id, 'status' => $status]);

        return $record->load(['officeLocation', 'shift']);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['scan' => $message]);
    }

    // ── Izin / cuti ──────────────────────────────────────────────────────────
    /**
     * Setujui / tolak pengajuan yang masih PENDING lalu kabari karyawan.
     * Update bersyarat status=PENDING agar review ganda (web + aplikasi) tidak terproses dua kali.
     * @return bool false bila pengajuan sudah diproses sebelumnya.
     */
    public function reviewLeave(HrLeaveRequest $leave, string $action, ?string $notes, ?string $rejectionReason, string $reviewer): bool
    {
        $status = $action === 'APPROVE' ? 'APPROVED' : 'REJECTED';
        // Periode gaji yang sudah disetujui/dibayar mengunci persetujuan izin pada tanggalnya.
        if ($status === 'APPROVED' && $leave->status === 'PENDING') {
            $dates = array_filter([$leave->date_start, $leave->date_end ?? $leave->date_start, $leave->target_date]);
            if ($dates) {
                PayrollService::assertUnlocked(min($dates), max($dates));
            }
            // Cuti tahunan: sisa saldo harus cukup (docs/hr-finance-v2-contract.md §6).
            if ($leave->leave_type === LeaveBalanceService::LEAVE_TYPE && $leave->employee) {
                LeaveBalanceService::assertAvailable($leave->employee, $leave->date_start, $leave->date_end ?? $leave->date_start, $leave->id);
            }
        }
        $updated = HrLeaveRequest::whereKey($leave->id)->where('status', 'PENDING')->update([
            'status'           => $status,
            'reviewed_by'      => $reviewer,
            'reviewed_at'      => now(),
            'notes'            => $notes ?? $leave->notes,
            'rejection_reason' => $status === 'REJECTED' ? ($rejectionReason ?: $notes) : null,
        ]);
        if (!$updated) {
            return false;
        }
        $leave->refresh();

        // Update di atas memakai query builder (tanpa event model) → sinkronkan slip gaji DRAFT di sini.
        if ($status === 'APPROVED' && $leave->employee) {
            try {
                $dates = array_map(fn ($d) => $d->toDateString(), array_filter([$leave->date_start, $leave->date_end, $leave->target_date]));
                if ($dates) {
                    app(PayrollService::class)->recalculateEmployeeRange($leave->employee, min($dates), max($dates));
                }
            } catch (\Throwable $e) {
                \Log::warning('Payroll sync izin gagal: ' . $e->getMessage());
            }
        }

        $employee = $leave->employee;
        if ($employee) {
            $approved = $status === 'APPROVED';
            $this->notifyEmployee($employee, $approved ? 'LEAVE_APPROVED' : 'LEAVE_REJECTED',
                $approved ? 'Pengajuan izin Anda disetujui' : 'Pengajuan izin Anda ditolak',
                ($approved ? "✅ *Pengajuan izin disetujui*" : "❌ *Pengajuan izin ditolak*") .
                "\nJenis: {$leave->type_label}\nTanggal: " . $leave->date_start->format('d/m/Y') . ' – ' . $leave->date_end->format('d/m/Y') .
                ($approved ? "\nCatatan: " . ($notes ?: '-') : "\nAlasan: " . ($leave->rejection_reason ?: '-')),
                ['leave_id' => $leave->id, 'status' => $status]);
        }

        return true;
    }

    // ── Notifikasi ───────────────────────────────────────────────────────────
    public function notifyEmployee(HrEmployee $employee, string $type, string $subject, string $message, array $payload = []): void
    {
        if (self::setting('absensi_notify_wa') === '1' && $employee->phone) {
            $this->sendWa($employee->phone, $message, $type, $payload, $employee->id);
        }
        $email = $employee->user?->email;
        if (self::setting('absensi_notify_email') === '1' && $email) {
            $this->sendEmail($email, $subject, $message, $type, $payload, $employee->id);
        }
    }

    public function notifyAdmin(string $type, string $message, array $payload = []): void
    {
        $phone = trim(self::setting('absensi_admin_phone'));
        if ($phone !== '' && self::setting('absensi_notify_wa') === '1') {
            $this->sendWa($phone, $message, $type, $payload);
        }
    }

    public function sendWa(string $phone, string $message, string $type, array $payload = [], ?int $employeeId = null): bool
    {
        $ok = false;
        try {
            $ok = app(WhatsappService::class)->send($phone, $message);
        } catch (\Throwable $e) {
            \Log::warning('Absensi WA gagal: ' . $e->getMessage());
        }
        $this->logNotification('WHATSAPP', $type, $phone, $payload + ['message' => $message], $ok ? 'SENT' : 'FAILED', $employeeId);
        return $ok;
    }

    public function sendEmail(string $to, string $subject, string $message, string $type, array $payload = [], ?int $employeeId = null): bool
    {
        $ok = false;
        try {
            Mail::raw(str_replace('*', '', $message), fn ($m) => $m->to($to)->subject($subject));
            $ok = true;
        } catch (\Throwable $e) {
            \Log::warning('Absensi email gagal: ' . $e->getMessage());
        }
        $this->logNotification('EMAIL', $type, $to, $payload + ['subject' => $subject], $ok ? 'SENT' : 'FAILED', $employeeId);
        return $ok;
    }

    private function logNotification(string $channel, string $type, string $recipient, array $payload, string $status, ?int $employeeId): void
    {
        HrNotificationLog::create([
            'employee_id' => $employeeId,
            'channel'     => $channel,
            'type'        => $type,
            'recipient'   => $recipient,
            'payload'     => $payload,
            'status'      => $status,
            'sent_at'     => now(),
        ]);
    }

    // ── Audit ────────────────────────────────────────────────────────────────
    /**
     * Catat audit. Aktor default = admin billing yang login; untuk aksi absensi
     * milik sendiri (menu "Absensi Saya") kirim $actorType 'EMPLOYEE' + profil karyawan.
     */
    public function audit(string $action, string $entity, $entityId = null, array $metadata = [], ?string $actorType = null, ?HrEmployee $employee = null): void
    {
        $admin = auth()->user();
        if ($actorType === null) {
            $actorType = $admin ? 'ADMIN' : 'SYSTEM';
        }

        HrAuditLog::create([
            'actor_type' => $actorType,
            'actor_id'   => $actorType === 'EMPLOYEE' ? $employee?->id : ($actorType === 'ADMIN' ? $admin?->id : null),
            'actor_name' => $actorType === 'EMPLOYEE' ? $employee?->full_name : ($actorType === 'ADMIN' ? $admin?->name : 'Sistem'),
            'action'     => $action,
            'entity'     => $entity,
            'entity_id'  => $entityId !== null ? (string) $entityId : null,
            'metadata'   => $metadata,
            'ip_address' => request()?->ip(),
        ]);
    }

    // ── Statistik ────────────────────────────────────────────────────────────
    /** Ringkasan hari ini: hadir, terlambat, belum absen, izin. */
    public static function todaySummary(): array
    {
        $start = now()->startOfDay();
        $end   = now()->endOfDay();

        $checkIns = HrAttendanceRecord::where('attendance_type', 'CHECK_IN')->whereBetween('captured_at', [$start, $end]);
        $total    = HrEmployee::attending()->count();
        $present  = (clone $checkIns)->distinct('employee_id')->count('employee_id');
        $late     = (clone $checkIns)->where('status', 'LATE')->distinct('employee_id')->count('employee_id');
        $onLeave  = \App\Models\HrLeaveRequest::where('status', 'APPROVED')
            ->whereDate('date_start', '<=', $start)->whereDate('date_end', '>=', $start)
            ->distinct('employee_id')->count('employee_id');
        $checkOut = HrAttendanceRecord::where('attendance_type', 'CHECK_OUT')->whereBetween('captured_at', [$start, $end])
            ->distinct('employee_id')->count('employee_id');

        return [
            'total'      => $total,
            'present'    => $present,
            'late'       => $late,
            'on_leave'   => $onLeave,
            'checked_out'=> $checkOut,
            'absent'     => max(0, $total - $present - $onLeave),
        ];
    }
}
