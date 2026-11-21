<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\HrNotificationLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Absensi → Log Notifikasi (AbsensiController::notifications): log WA/email + kirim notifikasi tes. */
class AbsensiNotificationModule extends OperasionalModule
{
    public const CHANNELS = ['WHATSAPP' => 'WhatsApp', 'EMAIL' => 'Email'];

    public function key(): string { return 'absensi-notifications'; }
    public function menuRoutes(): array { return ['absensi.notifications.index']; }
    public function title(): string { return 'Log Notifikasi'; }
    public function icon(): string { return 'fa-bell'; }

    public function query(User $user, Request $request): Builder
    {
        return HrNotificationLog::with('employee');
    }

    public function defaultSort(): array { return ['sent_at', 'desc']; }
    public function sortable(): array { return ['sent_at' => 'Waktu kirim']; }
    public function searchable(): array { return ['recipient', 'type', 'employee.full_name']; }

    public function filters(): array
    {
        return [
            Field::make('channel', 'Kanal')->type('select')->options(self::CHANNELS),
            Field::make('type', 'Jenis')->type('select')
                ->options(fn () => HrNotificationLog::distinct()->orderBy('type')->pluck('type', 'type')->all()),
            Field::make('status', 'Status')->type('select')->options(['SENT' => 'Terkirim', 'FAILED' => 'Gagal']),
        ];
    }

    private static function ok(Model $m): bool
    {
        return in_array(strtoupper((string) $m->status), ['SENT', 'SUCCESS', 'DELIVERED'], true);
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->type . ' · ' . (self::CHANNELS[$model->channel] ?? $model->channel),
            'subtitle' => ($model->employee?->full_name ? $model->employee->full_name . ' · ' : '') . $model->recipient,
            'badge'    => ['label' => self::ok($model) ? 'Terkirim' : ucfirst(strtolower((string) $model->status)), 'tone' => self::ok($model) ? 'success' : 'danger'],
            'meta'     => Field::formatDate($model->sent_at),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('sent_at', 'Waktu')->type('datetime'),
            Field::make('channel', 'Kanal')->type('select')->options(self::CHANNELS),
            Field::make('type', 'Jenis'),
            Field::make('recipient', 'Penerima'),
            Field::make('status', 'Status'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('sent_at', 'Waktu')->type('datetime'),
            Field::make('channel', 'Kanal')->type('select')->options(self::CHANNELS),
            Field::make('type', 'Jenis'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('recipient', 'Penerima'),
            Field::make('status', 'Status'),
            Field::make('payload', 'Isi')->type('json'),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('test', 'Kirim Notifikasi Tes')->route('absensi.notifications.test.store')->icon('fa-paper-plane')->global()
                ->fields([
                    Field::make('channel', 'Kanal')->type('select')->required()->options(self::CHANNELS)->default('WHATSAPP'),
                    Field::make('recipient', 'Penerima')->required()->max(191)->help('No. WhatsApp atau alamat email'),
                ]),
        ];
    }
}
