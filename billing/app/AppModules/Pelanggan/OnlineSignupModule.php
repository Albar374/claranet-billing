<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\FieldIntegration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Request Pemasangan → tab "Pendaftaran Online": request dari form publik (/daftar & modal
 * landing — tanpa created_by), dengan badge hasil cek area (coverage_status), tahap saat ini
 * (SignupService::currentStage / timeline) dan link lacak status publik.
 * Izin & aksi sama dengan Request Pemasangan (installation-requests.index; to-pending, hapus).
 * Tersembunyi bila fitur Pendaftaran Online / kolom tracking belum ada.
 */
class OnlineSignupModule extends InstallationRequestModule
{
    public function key(): string { return 'online-signups'; }
    public function title(): string { return 'Pendaftaran Online'; }
    public function icon(): string { return 'fa-globe'; }
    public function tabLabel(): ?string { return 'Pendaftaran Online'; }

    public function canView(User $user): bool
    {
        return FieldIntegration::signupReady() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return FieldIntegration::signupReady() && parent::canWrite($user);
    }

    public function query(User $user, Request $request): Builder
    {
        // Request publik = tanpa pembuat (sales/teknisi selalu mengisi created_by).
        return parent::query($user, $request)->whereNull('created_by');
    }

    public function filters(): array
    {
        return [
            ...parent::filters(),
            Field::make('coverage_status', 'Cek Area')->type('select')->options(FieldIntegration::COVERAGE),
        ];
    }

    public function row(Model $model): array
    {
        $row = parent::row($model);
        $cov = FieldIntegration::coverageLabel($model->coverage_status);
        $row['subtitle'] = collect([$model->whatsapp, $model->package?->name, $cov ? 'Area: ' . $cov : null])->filter()->implode(' · ') ?: null;
        $row['meta'] = collect([
            ($stage = FieldIntegration::currentStage($model)) ? 'Tahap: ' . $stage : null,
            Field::formatDate($model->created_at),
        ])->filter()->implode(' · ') ?: null;

        return $row;
    }

    public function listFields(): array
    {
        return [
            ...parent::listFields(),
            Field::make('coverage_status', 'Cek Area')->type('select')->options(FieldIntegration::COVERAGE)->badge(FieldIntegration::COVERAGE_TONE),
            Field::make('stage', 'Tahap')->value(fn ($m) => FieldIntegration::currentStage($m)),
        ];
    }

    public function detailFields(): array
    {
        $f = parent::detailFields();
        array_splice($f, 8, 0, [
            Field::make('coverage_status', 'Cek Area')->type('select')->options(FieldIntegration::COVERAGE)->badge(FieldIntegration::COVERAGE_TONE),
            Field::make('stage', 'Tahap Saat Ini')->value(fn ($m) => FieldIntegration::currentStage($m)),
            Field::make('track_url', 'Link Lacak Status')->type('url')->value(fn ($m) => FieldIntegration::trackUrl($m)),
        ]);

        return $f;
    }

    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        $steps = FieldIntegration::timeline($model);
        if ($steps) {
            $out['sections'] = [
                ['title' => 'Progres Pendaftaran', 'fields' => array_map(fn ($s) => self::line(
                    (!empty($s['done']) ? '✓ ' : '○ ') . ($s['label'] ?? $s['key'] ?? '-'),
                    $s['at'] ?? null,
                    !empty($s['at']) ? Field::formatDate($s['at']) : (!empty($s['done']) ? 'Selesai' : 'Menunggu'),
                ), $steps)],
            ];
        }

        return $out;
    }
}
