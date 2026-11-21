<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketProgress extends Model
{
    protected $table = 'ticket_progresses';

    protected $fillable = [
        'ticket_id',
        'actor_type',   // 'admin', 'technician', 'customer'
        'actor_id',
        'actor_name',
        'message',
    ];

    /** Notifikasi Grup: progres tiket baru → event ticket.progress (digabung per request). */
    protected static function booted(): void
    {
        static::created(function (self $p) {
            try {
                $conn   = $p->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
                $ticket = Ticket::on($conn)->find($p->ticket_id);
                if ($ticket) {
                    \App\Services\GroupNotifier::ticketProgress($ticket, (string) $p->message, $p->actor_name);
                }
            } catch (\Throwable) {
                // notifikasi tidak boleh mengganggu penyimpanan progres
            }
        });
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function actorIcon(): string
    {
        return match($this->actor_type) {
            'admin'      => 'fas fa-user-shield',
            'technician' => 'fas fa-tools',
            'customer'   => 'fas fa-user',
            default      => 'fas fa-comment',
        };
    }

    public function actorColor(): string
    {
        return match($this->actor_type) {
            'admin'      => 'bg-blue-100 text-blue-700',
            'technician' => 'bg-orange-100 text-orange-700',
            'customer'   => 'bg-green-100 text-green-700',
            default      => 'bg-gray-100 text-gray-600',
        };
    }

    public function actorLabel(): string
    {
        return match($this->actor_type) {
            'admin'      => 'Admin',
            'technician' => 'Teknisi',
            'customer'   => 'Pelanggan',
            default      => 'Sistem',
        };
    }
}
