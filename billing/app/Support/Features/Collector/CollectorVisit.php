<?php

namespace App\Support\Features\Collector;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hasil kunjungan kolektor (paid | not_met | promise | refused | other). */
class CollectorVisit extends Model
{
    protected $table = 'collector_visits';

    protected $fillable = [
        'user_id', 'customer_id', 'invoice_id', 'outcome', 'promise_date', 'amount', 'payment_id',
        'deposit_id', 'note', 'latitude', 'longitude', 'visited_at',
    ];

    protected $casts = [
        'promise_date' => 'date',
        'amount'       => 'decimal:2',
        'latitude'     => 'float',
        'longitude'    => 'float',
        'visited_at'   => 'datetime',
    ];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
    public function deposit(): BelongsTo { return $this->belongsTo(CollectorDeposit::class, 'deposit_id'); }

    public function outcomeLabel(): string { return Collector::OUTCOMES[$this->outcome] ?? (string) $this->outcome; }
}
