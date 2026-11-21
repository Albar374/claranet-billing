<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Pengaturan → Manajemen Teknisi (ResellerPortalController::teknisiIndex dkk).
 * Teknisi = user di pivot reseller_teknisi milik reseller. Tambah membuat user role Teknisi,
 * hapus hanya melepas teknisi dari reseller (akun user tetap ada).
 */
class TeknisiModule extends ResellerModule
{
    public function key(): string { return 'reseller-teknisi'; }
    public function menuRoutes(): array { return ['reseller.teknisi.index']; }
    public function title(): string { return 'Manajemen Teknisi'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }

    /** $r->teknisi()->orderBy('name') — via whereIn (hindari kolom pivot menimpa users.id). */
    public function query(User $user, Request $request): Builder
    {
        return User::whereIn('users.id', $this->teknisiIds($user))->orderBy('name');
    }

    public function searchable(): array { return ['name', 'email', 'phone', 'username']; }
    public function filters(): array { return [self::statusFilter()]; }

    public function row(Model $m): array
    {
        $s = $this->workStats($m);
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->email, $m->phone])->filter()->implode(' · '),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => collect([$m->username, $s['active'] . ' tugas aktif', $s['done_month'] . ' selesai bulan ini'])->filter()->implode(' · '),
        ];
    }

    /** Tiket reseller login yang ditugaskan ke teknisi ini (pivot ticket_technicians). */
    protected function ticketsOf(Model $m)
    {
        return Ticket::where('tickets.reseller_id', $this->rid())
            ->whereIn('tickets.id', fn ($s) => $s->select('ticket_id')->from('ticket_technicians')->where('user_id', $m->id));
    }

    /**
     * Rekap kerja teknisi atas tiket reseller ini: tugas aktif (belum ditandai selesai / ditutup) &
     * selesai bulan ini (ditandai selesai teknisi, atau ditutup bila tanpa tanda selesai) per tipe.
     */
    protected function workStats(Model $m): array
    {
        $from = now()->startOfMonth();
        $byType = fn ($q) => $q->selectRaw('type, COUNT(*) as c')->groupBy('type')->pluck('c', 'type')->map(fn ($v) => (int) $v)->all();

        $active = $byType($this->ticketsOf($m)->whereNull('closed_at')->whereNull('resolved_at'));
        $done   = $byType($this->ticketsOf($m)->where(fn ($w) => $w->where('resolved_at', '>=', $from)
            ->orWhere(fn ($x) => $x->whereNull('resolved_at')->where('closed_at', '>=', $from))));
        return [
            'active' => array_sum($active), 'done_month' => array_sum($done),
            'active_by_type' => $active, 'done_by_type' => $done,
        ];
    }

    public function detail(Model $m): array
    {
        $out = parent::detail($m);
        $s = $this->workStats($m);
        $types = ['pemasangan' => 'Pemasangan', 'gangguan' => 'Gangguan'];
        $fields = [
            self::line('Tugas aktif', $s['active']),
            self::line('Selesai bulan ini', $s['done_month']),
        ];
        foreach ($types as $k => $label) {
            $fields[] = self::line($label . ' (aktif / selesai bulan ini)', ($s['active_by_type'][$k] ?? 0) . ' / ' . ($s['done_by_type'][$k] ?? 0));
        }
        $recent = $this->ticketsOf($m)->latest()->limit(10)->get(['id', 'ticket_number', 'title', 'type', 'status', 'created_at']);
        $out['sections'] = array_merge($out['sections'] ?? [], [
            ['title' => 'Kinerja ' . now()->locale('id')->isoFormat('MMMM YYYY'), 'fields' => $fields],
            ['title' => 'Tiket Terbaru', 'fields' => $recent->map(fn ($t) => self::line(
                $t->ticket_number . ' · ' . ($types[$t->type] ?? ucfirst((string) $t->type)),
                $t->title,
                $t->title . ' — ' . (ComplaintTicketModule::STATUS[$t->status] ?? ucfirst((string) $t->status))
            ))->values()->all() ?: [self::line('Belum ada tiket', null)]],
        ]);
        return $out;
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('username', 'Username'),
            Field::make('email', 'Email')->type('email'),
            Field::make('phone', 'No. HP')->type('phone'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Modal teknisi: name, email, phone, password + password_confirmation (+ is_active saat edit). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(150),
            Field::make('email', 'Email')->type('email')->required()->help('Username login dibuat dari email'),
            Field::make('phone', 'No. HP')->type('phone')->max(20),
            Field::make('password', 'Password')->type('password')->required()->min(6)->on('create'),
            Field::make('password_confirmation', 'Konfirmasi Password')->type('password')->required()->on('create'),
            Field::make('password_new', 'Password Baru')->type('password')->input('password')->min(6)->on('edit')->help('Kosongkan = tidak diubah'),
            Field::make('password_new_confirmation', 'Konfirmasi Password Baru')->type('password')->input('password_confirmation')->on('edit'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    /** teknisiUpdate memakai $request->boolean('is_active') (default false) → selalu kirim status. */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $mode === 'edit' && $model && !array_key_exists('is_active', $data) ? ['is_active' => $model->is_active ? '1' : '0'] : [];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.teknisi.store', 'update' => 'reseller.teknisi.update', 'destroy' => 'reseller.teknisi.destroy'];
    }
}
