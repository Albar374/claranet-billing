<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InfraUpdateRequest;
use App\Models\Odc;
use App\Models\OltDevice;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis Infrastruktur teknisi (TeknisiInfraController): daftar ODP/ODC (scope reseller teknisi),
 * teknisi TIDAK mengubah langsung — tambah/ubah dikirim sebagai request (teknisi.infra.request.store,
 * type=odp|odc, action=create|update) yang menunggu persetujuan admin.
 */
abstract class TkInfraBase extends TeknisiBase
{
    /** odp | odc */
    abstract protected function infraType(): string;

    protected function scopedOptions(string $model): \Closure
    {
        return function () use ($model) {
            $rid = $this->user ? self::resellerIdOf($this->user) : null;
            return $model::when($rid !== null, fn ($q) => $q->where('reseller_id', $rid))->orderBy('name')->pluck('name', 'id')->all();
        };
    }

    /** Field form request (nama input = teknisi/infra/request-form.blade.php). */
    protected function requestFields(): array
    {
        $f = [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('address', 'Alamat')->type('textarea'),
        ];
        if ($this->infraType() === 'odp') {
            $f[] = Field::make('odc_id', 'ODC')->type('select')->options($this->scopedOptions(Odc::class));
        } else {
            $f[] = Field::make('olt_device_id', 'OLT')->type('select')->options($this->scopedOptions(OltDevice::class));
        }
        return array_merge($f, [
            Field::make('zone_id', 'Zona')->type('select')->options($this->scopedOptions(Zone::class)),
            Field::make('capacity', 'Kapasitas (port)')->type('number')->min(1)->default(8),
            Field::make('location', 'Titik Lokasi')->type('location')->value(fn ($m) => self::latLng($m->latitude, $m->longitude))
                ->help('Ambil dari GPS di lokasi perangkat'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('photo', 'Foto')->type('image')->help('Opsional, maks 2 MB'),
        ]);
    }

    public function formFields(): array
    {
        return array_map(fn (Field $f) => $f->on('create'), $this->requestFields());
    }

    private static function locInput(array $input, array $data): array
    {
        unset($input['location']);
        if (array_key_exists('location', $data)) {
            [$input['latitude'], $input['longitude']] = self::parseLocation($data['location']);
        }
        return $input;
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        return self::locInput(parent::toWebInput($data, $mode, $model), $data);
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return ['type' => $this->infraType(), 'action' => 'create'];
    }

    public function routes(): array
    {
        return ['store' => 'teknisi.infra.request.store'];
    }

    public function detail(Model $model): array
    {
        $reqs = InfraUpdateRequest::where('type', $this->infraType())->where('record_id', $model->id)
            ->where('requested_by', $this->user?->id)->latest()->limit(10)->get();
        return parent::detail($model) + ['sections' => [
            ['title' => 'Request Perubahan Saya', 'fields' => $reqs->map(fn ($r) => self::line(
                Field::formatDate($r->created_at), $r->status, ($r->status_label ?? $r->status) . ($r->review_notes ? ' · ' . $r->review_notes : '')
            ))->values()->all()],
        ]];
    }

    /** Ubah = kirim request update (POST, bukan PUT) — field terisi nilai saat ini. */
    public function actions(): array
    {
        $fields = $this->prefill($this->requestFields(), fn ($m) => ['photo' => null]);
        return [
            Action::make('request-edit', 'Ajukan Perubahan')->route('teknisi.infra.request.store')->icon('fa-pen-to-square')
                ->params(fn () => [])
                ->fields($fields)
                ->input(function ($m, $d) {
                    $in = ['type' => $this->infraType(), 'action' => 'update', 'record_id' => $m->id, 'location' => null];
                    if (array_key_exists('location', $d)) {
                        [$in['latitude'], $in['longitude']] = self::parseLocation($d['location']);
                    }
                    return $in;
                }),
        ];
    }
}
