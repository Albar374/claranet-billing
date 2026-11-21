<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InstallationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Request Pemasangan (installRequests / installRequestCreate|Store|Edit|Update|Destroy):
 * request milik sales ini (created_by). Tambah (NIK/email opsional, paket berbayar, titik GPS wajib,
 * foto rumah/KTP opsional); ubah & batal hanya selama status masih 'pending' (assertRequestEditable).
 */
class SpInstallRequestsModule extends SalesBase
{
    use InstallRequestFields;

    public function key(): string { return 'sp-install-requests'; }
    public function menuRoutes(): array { return ['salesportal.install-requests.index']; }
    public function title(): string { return 'Request Pemasangan'; }
    public function icon(): string { return 'fa-file-signature'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InstallationRequest::with('package')->where('installation_requests.created_by', $user->id);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        if ($month = $this->filterValue($request, 'month')) {
            $ts = strtotime($month . '-01');
            if ($ts) $q->whereYear('installation_requests.created_at', date('Y', $ts))->whereMonth('installation_requests.created_at', date('m', $ts));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp', 'address']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::$REQ_STATUS),
            self::readFilter(Field::make('month', 'Bulan')->type('select')->options(fn () => self::monthOptions())),
        ];
    }

    public function row(Model $model): array { return $this->requestRow($model); }
    public function detailFields(): array { return $this->requestDetailFields(); }

    public function formFields(): array
    {
        return $this->requestFormFields(self::packageOptions(true), false);
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = $this->withLocation(parent::toWebInput($data, $mode, $model), $data);
        // Web hanya cek duplikat saat tambah (installRequestStore).
        if ($mode === 'create') self::assertNoDuplicate($input['whatsapp'] ?? null, $input['nik'] ?? null);
        return $input;
    }

    public function routes(): array
    {
        return [
            'store'   => 'salesportal.install-requests.store',
            'update'  => 'salesportal.install-requests.update',
            'destroy' => 'salesportal.install-requests.destroy',
            'show'    => 'salesportal.install-requests.show',
        ];
    }

    /** Hanya request 'pending' yang boleh diubah/dibatalkan. */
    public function allows(string $ability, Model $model): bool
    {
        return in_array($ability, ['edit', 'delete'], true) ? $model->status === 'pending' : true;
    }
}
