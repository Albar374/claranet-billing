<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Penyerahan Barang (submissions): penyerahan ke gudang (rusak / perlu cek / kembalikan)
 * yang masih menunggu persetujuan gudang. Tambah = form submitToGudang (teknisi.my-items.submit
 * {item}: parameter route dari field barang — routes()['store'] = [route, fn($data)]); juga tersedia
 * sebagai aksi per barang di Stok Saya. Yang sudah disetujui pindah ke Riwayat Barang.
 */
class TkSubmissionsModule extends TeknisiBase
{
    public const KIND = ['damaged' => 'Rusak', 'check' => 'Perlu Cek', 'return' => 'Kembalikan'];
    public const KIND_TONE = ['damaged' => 'danger', 'check' => 'warning', 'return' => 'success'];

    public function key(): string { return 'tk-submissions'; }
    public function menuRoutes(): array { return ['teknisi.submissions']; }
    public function title(): string { return 'Penyerahan Barang'; }
    public function icon(): string { return 'fa-truck-arrow-right'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InventoryTransaction::with(['item.category', 'approver'])
            ->whereIn('type', ['damaged', 'check', 'in'])
            ->where('related_type', User::class)->where('related_id', $user->id)
            ->whereNull('approved_at')
            ->where(fn ($w) => $w->whereIn('type', ['damaged', 'check'])
                ->orWhere(fn ($ww) => $ww->where('type', 'in')->where('reason', 'like', '%teknisi%')));
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->whereHas('item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"))
                ->orWhere('sn', 'like', "%{$s}%")->orWhere('reference_number', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['reference_number', 'sn']; }

    public function formFields(): array
    {
        return [
            self::holdingField('item_id')->on('create'),
            Field::make('kind', 'Jenis')->type('select')->required()->default('return')->on('create')
                ->options(['return' => 'Kembalikan ke Gudang', 'damaged' => 'Rusak', 'check' => 'Perlu Dicek']),
            Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->default(1)->on('create')->help('Barang ONT: dihitung dari jumlah SN'),
            Field::make('sn', 'Serial Number')->max(2000)->on('create')->help('Wajib untuk ONT, pisahkan koma'),
            Field::make('location', 'Gudang Tujuan')->max(100)->on('create')->showIf('kind', '=', 'return'),
            Field::make('notes', 'Catatan')->type('textarea')->max(500)->on('create'),
        ];
    }

    /** Barang (item_id) hanya parameter route {item}, bukan input form web. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        if ($mode === 'create' && empty($data['item_id'])) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(['message' => 'Barang wajib dipilih.', 'errors' => ['item_id' => ['Barang wajib dipilih.']]], 422));
        }
        $input = parent::toWebInput($data, $mode, $model);
        unset($input['item_id']);
        return $input;
    }

    public function routes(): array
    {
        return ['store' => ['teknisi.my-items.submit', fn (array $d) => [(int) ($d['item_id'] ?? 0)]]];
    }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [
            Field::make('kind', 'Jenis')->type('select')->options(self::KIND)
                ->apply(fn ($q, $v) => $q->where('type', $v === 'return' ? 'in' : $v)),
        ];
    }

    private static function kind(Model $m): string
    {
        return $m->type === 'in' ? 'return' : $m->type;
    }

    private static function state(Model $m): array
    {
        if ($m->rejected_at) return ['label' => 'Ditolak', 'tone' => 'danger'];
        return ['label' => 'Menunggu', 'tone' => 'warning'];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => ($model->item?->name ?? '-') . ' × ' . $model->quantity,
            'subtitle' => (self::KIND[self::kind($model)] ?? $model->type) . ' · ' . $model->reference_number,
            'badge'    => self::state($model),
            'meta'     => collect([$model->sn ? 'SN ' . $model->sn : null, Field::formatDate($model->created_at)])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reference_number', 'No. Referensi'),
            Field::make('kind', 'Jenis')->type('select')->options(self::KIND)->badge(self::KIND_TONE)->value(fn ($m) => self::kind($m)),
            Field::make('item_name', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('quantity', 'Jumlah')->type('number'),
            Field::make('sn', 'Serial Number'),
            Field::make('reason', 'Keterangan'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('state', 'Status')->value(fn ($m) => self::state($m)['label']),
            Field::make('rejected_reason', 'Alasan Ditolak')->type('textarea'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }
}
