<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InstallationRequest;
use App\Models\SalesLead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Lead Management (leads / lead-form / leadShow / leadProgressStore / leadConvert): lead milik
 * sales ini. CRUD lewat salesportal.leads.store/update/destroy; aksi catat progres & konversi
 * (form request pemasangan terisi data lead → salesportal.install-requests.store + lead_id).
 * Foto dokumentasi lead (photos[], maks 5): field image `multiple` — tambah foto baru + hapus foto lama
 * (remove_photos[] = path tersimpan), sama dengan sales_portal/lead-form (resolveLeadPhotos).
 */
class SpLeadsModule extends SalesBase
{
    use InstallRequestFields;

    public const STATUS = ['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'tertarik' => 'Tertarik', 'konversi' => 'Konversi', 'batal' => 'Batal'];
    public const STATUS_TONE = ['baru' => 'info', 'dihubungi' => 'warning', 'tertarik' => 'success', 'konversi' => 'success', 'batal' => 'neutral'];
    public const EDITABLE = ['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'tertarik' => 'Tertarik', 'batal' => 'Batal'];

    public function key(): string { return 'sp-leads'; }
    public function menuRoutes(): array { return ['salesportal.leads.index']; }
    public function title(): string { return 'Lead Management'; }
    public function icon(): string { return 'fa-user-plus'; }

    public function query(User $user, Request $request): Builder
    {
        $q = SalesLead::with(['package', 'progress.creator'])->where('sales_leads.created_by', $user->id);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp', 'address']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'name' => 'Nama']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS)];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->whatsapp, $model->lead_type === 'dedicated' ? ($model->service ?: 'Dedicated') : $model->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => collect([$model->address, Field::formatDate($model->created_at)])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        $out = [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('nik', 'NIK'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('lead_type', 'Tipe Lead')->type('select')->options(['home' => 'Home (Rumahan)', 'dedicated' => 'Dedicated']),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : null),
            Field::make('service', 'Layanan (Dedicated)'),
            Field::make('existing_isp', 'ISP Saat Ini'),
            Field::make('existing_fee', 'Biaya ISP Saat Ini')->money(),
            Field::make('location', 'Titik Lokasi')->type('location')->value(fn ($m) => ($p = self::pin($m->maps_pin)) && $p[0] !== null ? self::latLng($p[0], $p[1]) : null),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
        $out[] = self::photosField();
        return $out;
    }

    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        $out['fields'] = array_values(array_filter($out['fields'], fn ($f) => $f['key'] !== 'photos' || $f['value']));
        $out['sections'] = [
            ['title' => 'Progres Follow-up', 'fields' => $model->progress->map(fn ($p) => self::line(
                Field::formatDate($p->created_at) . ' · ' . ($p->creator?->name ?? '-'), $p->note, (self::STATUS[$p->status] ?? $p->status) . ' — ' . $p->note
            ))->values()->all()],
        ];
        if ($model->converted_request_id && ($req = InstallationRequest::find($model->converted_request_id))) {
            $out['sections'][] = ['title' => 'Request Pemasangan', 'fields' => [
                self::line('Status', self::$REQ_STATUS[$req->status] ?? $req->status),
                self::line('Dibuat', Field::formatDate($req->created_at)),
            ]];
        }
        return $out;
    }

    /** Nama input = sales_portal/lead-form.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(150),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone')->required()->max(30),
            Field::make('email', 'Email')->type('email')->max(150),
            Field::make('nik', 'NIK')->max(30),
            Field::make('address', 'Alamat')->type('textarea')->max(500),
            Field::make('lead_type', 'Tipe Lead')->type('select')->options(['home' => 'Home (Rumahan)', 'dedicated' => 'Dedicated'])->default('home'),
            Field::make('package_id', 'Paket')->type('select')->options(self::packageOptions(true))->showIf('lead_type', '=', 'home'),
            Field::make('service', 'Layanan Dedicated')->max(200)->showIf('lead_type', '=', 'dedicated'),
            Field::make('existing_isp', 'ISP Saat Ini')->max(150),
            Field::make('existing_fee', 'Biaya ISP Saat Ini')->money()->min(0),
            Field::make('location', 'Titik Lokasi')->type('location')
                ->value(fn ($m) => ($p = self::pin($m->maps_pin)) && $p[0] !== null ? self::latLng($p[0], $p[1]) : null),
            Field::make('status', 'Status')->type('select')->options(self::EDITABLE)->default('baru'),
            Field::make('notes', 'Catatan')->type('textarea')->max(500),
            self::photosField()->help('Opsional, maks 5 foto (5 MB per foto)'),
        ];
    }

    /** Foto dokumentasi: value = [{url, value: path}] — path dipakai remove_photos[]. */
    private static function photosField(): Field
    {
        return Field::make('photos', 'Foto Dokumentasi')->type('image')->multiple()->max(5)->removeInput('remove_photos')
            ->value(fn ($m) => collect($m->photos ?? [])->filter()->map(fn ($p) => ['url' => self::photo($p), 'value' => $p])->values()->all());
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = $this->withLocation(parent::toWebInput($data, $mode, $model), $data);
        // Web: edit tanpa upload/hapus foto → foto lama dipertahankan (resolveLeadPhotos).
        self::assertNoDuplicate($input['whatsapp'] ?? $model?->whatsapp, $input['nik'] ?? $model?->nik, $model?->id);
        return $input;
    }

    public function routes(): array
    {
        return ['store' => 'salesportal.leads.store', 'update' => 'salesportal.leads.update', 'destroy' => 'salesportal.leads.destroy', 'show' => 'salesportal.leads.show'];
    }

    /** Lead yang sudah dikonversi tidak bisa diedit (leadEdit/leadUpdate). */
    public function allows(string $ability, Model $model): bool
    {
        return in_array($ability, ['edit', 'convert'], true) ? !$model->isConverted() : true;
    }

    public function actions(): array
    {
        // Form konversi = form request pemasangan, terisi data lead (installRequestCreate ?lead=ID).
        $convert = $this->prefill($this->requestFormFields(self::packageOptions(true), false),
            fn ($m) => ['house_photo' => null, 'id_card_photo' => null, 'notes' => $m->notes]);
        return [
            Action::make('progress', 'Catat Progres')->route('salesportal.leads.progress')->icon('fa-comment-dots')
                ->fields([
                    Field::make('note', 'Catatan Progres')->type('textarea')->required()->max(1000),
                    Field::make('status', 'Ubah Status')->type('select')->options(self::EDITABLE)->help('Kosong = status tetap'),
                ]),
            Action::make('convert', 'Konversi ke Request Pemasangan')->route('salesportal.install-requests.store')->icon('fa-file-signature')->tone('success')
                ->params(fn () => [])
                ->visible(fn ($m) => $m && !$m->isConverted())
                ->fields($convert)
                ->input(function ($m, $d) {
                    self::assertNoDuplicate($d['whatsapp'] ?? $m->whatsapp, $d['nik'] ?? null, $m->id);
                    return $this->withLocation(['lead_id' => $m->id], $d);
                }),
        ];
    }
}
