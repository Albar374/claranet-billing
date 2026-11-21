<?php

namespace App\AppModules\Keuangan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\Ticket;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Laporan → Laporan Tiket (TicketController::technicianReport), baca saja: tiket selesai (closed_at)
 * tab Gangguan / Pemasangan; role Teknisi hanya melihat tiket yang ia tangani (sama dengan web).
 */
class TechnicianReportModule extends AppModule
{
    public const STATUS = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    public function key(): string { return 'technician-report'; }
    public function menuRoutes(): array { return ['technician-report.index']; }
    public function title(): string { return 'Laporan Tiket'; }
    public function icon(): string { return 'fa-clipboard-list'; }

    /** Tab dari filter (default "complaint" seperti web). */
    private function tab(Request $request): string
    {
        $f = $request->query('f', []);
        return is_array($f) && ($f['tab'] ?? null) === 'install' ? 'install' : 'complaint';
    }

    public function query(User $user, Request $request): Builder
    {
        $q = $this->tab($request) === 'install'
            ? Ticket::with(['prospect.package', 'prospect.zone', 'technicians', 'customer'])->where('type', 'pemasangan')
            : Ticket::with(['customer', 'complaintType', 'technicians'])->where(fn ($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'));
        $q->whereNotNull('closed_at');

        if (app(DeveloperRoleContextService::class)->hasRole($user, 'Teknisi')) {
            $q->whereHas('technicians', fn ($t) => $t->where('users.id', $user->id));
        }
        return $q;
    }

    public function defaultSort(): array { return ['closed_at', 'desc']; }
    public function sortable(): array { return ['closed_at' => 'Tanggal selesai', 'created_at' => 'Tanggal dibuat']; }
    /** Web: no. tiket, judul, nama pelanggan (gangguan) / nama calon pelanggan (pemasangan). */
    public function searchable(): array { return ['ticket_number', 'title', 'customer.name', 'prospect.name']; }

    public function filters(): array
    {
        return [
            Field::make('tab', 'Jenis Tiket')->type('select')->options(['complaint' => 'Gangguan', 'install' => 'Pemasangan'])->apply(fn () => null),
            Field::make('date_from', 'Selesai dari')->type('date')->apply(fn ($q, $v) => $q->whereDate('closed_at', '>=', $v)),
            Field::make('date_to', 'Selesai sampai')->type('date')->apply(fn ($q, $v) => $q->whereDate('closed_at', '<=', $v)),
        ];
    }

    private static function who(Model $m): ?string
    {
        return $m->type === 'pemasangan' ? ($m->prospect?->name ?? $m->customer?->name) : $m->customer?->name;
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->ticket_number . ' · ' . (self::who($m) ?? '-'),
            'subtitle' => trim(($m->type === 'pemasangan' ? 'Pemasangan' : ($m->complaintType?->name ?? $m->title))
                . ' · ' . $m->technicians->pluck('name')->implode(', '), ' ·'),
            'badge'    => ['label' => self::STATUS[$m->status] ?? ucfirst((string) $m->status), 'tone' => in_array($m->status, ['resolved', 'closed'], true) ? 'success' : 'warning'],
            'meta'     => $m->closed_at ? 'Selesai ' . Field::formatDate($m->closed_at) : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('type', 'Jenis')->display(fn ($v) => $v === 'pemasangan' ? 'Pemasangan' : 'Gangguan'),
            Field::make('title', 'Judul'),
            Field::make('who', 'Pelanggan')->value(fn ($m) => self::who($m)),
            Field::make('complaint_type', 'Jenis Gangguan')->value(fn ($m) => $m->complaintType?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->prospect?->package?->name),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->prospect?->zone?->name ?? $m->customer?->zone?->name),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => $m->technicians->pluck('name')->implode(', ')),
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            Field::make('priority', 'Prioritas')->display(fn ($v) => ucfirst((string) ($v ?? '-'))),
            Field::make('technician_notes', 'Catatan Teknisi')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('closed_at', 'Selesai')->type('datetime'),
        ];
    }
}
