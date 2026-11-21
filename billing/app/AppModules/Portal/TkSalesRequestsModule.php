<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InstallationRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Sales → Request Pelanggan (salesRequests / salesRequestCreate / salesRequestStore):
 * request pemasangan yang dibuat teknisi ini (created_by). Tambah lewat teknisi.sales.requests.store
 * (NIK & email wajib, titik GPS wajib, foto rumah/KTP opsional).
 */
class TkSalesRequestsModule extends TeknisiBase
{
    use InstallRequestFields;

    public function key(): string { return 'tk-sales-requests'; }
    public function menuRoutes(): array { return ['teknisi.sales.requests.index']; }
    public function title(): string { return 'Request Pelanggan'; }
    public function icon(): string { return 'fa-user-plus'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InstallationRequest::with('package')->where('installation_requests.created_by', $user->id);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp', 'address']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::$REQ_STATUS)];
    }

    public function row(Model $model): array { return $this->requestRow($model); }
    public function detailFields(): array { return $this->requestDetailFields(); }

    public function formFields(): array
    {
        return array_map(fn (Field $f) => $f->on('create'), $this->requestFormFields(self::packageOptions(false), true));
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        return $this->withLocation(parent::toWebInput($data, $mode, $model), $data);
    }

    public function routes(): array
    {
        return ['store' => 'teknisi.sales.requests.store', 'show' => 'teknisi.sales.requests.show'];
    }
}
