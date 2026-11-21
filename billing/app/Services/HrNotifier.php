<?php

namespace App\Services;

use App\Models\HrEmployee;
use App\Models\StaffNotification;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Notifikasi HRIS: satu baris StaffNotification per penerima (lonceng web billing &
 * menu Notifikasi aplikasi MySkynet), plus WhatsApp bila diaktifkan di Pengaturan Absensi.
 */
class HrNotifier
{
    public function __construct(private AbsensiService $absensi)
    {
    }

    /** @param User|HrEmployee|int $to */
    public function send($to, string $type, string $title, string $body, ?string $url = null, bool $wa = true): void
    {
        $user = match (true) {
            $to instanceof HrEmployee => $to->user,
            $to instanceof User       => $to,
            default                   => User::find($to),
        };
        if (!$user) return;

        StaffNotification::create([
            'user_id' => $user->id,
            'type'    => 'hr_' . $type,
            'title'   => $title,
            'body'    => $body,
            'url'     => $url,
        ]);

        if ($wa && AbsensiService::setting('absensi_notify_wa') === '1') {
            $employee = $to instanceof HrEmployee ? $to : HrEmployee::where('user_id', $user->id)->first();
            $phone = $employee?->phone ?: $user->phone;
            if ($phone) {
                $this->absensi->sendWa($phone, "*{$title}*\n{$body}", 'HR_' . strtoupper($type), [], $employee?->id);
            }
        }
    }

    public function sendMany(Collection|array $users, string $type, string $title, string $body, ?string $url = null, ?int $exceptUserId = null): void
    {
        collect($users)->filter()->unique('id')
            ->reject(fn ($u) => $exceptUserId && (int) $u->id === $exceptUserId)
            ->each(fn ($u) => $this->send($u, $type, $title, $body, $url));
    }
}
