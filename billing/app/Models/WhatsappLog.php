<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class WhatsappLog extends Model {
    // Log WA disimpan di satu tempat (mysql canonical) untuk audit gabungan
    // dari kedua perusahaan. Tanpa pin, log dari customer B akan masuk ke
    // mysql_b → terpisah dari log A, susah trace.
    protected $connection = 'mysql';
    protected $fillable = ['customer_id','phone','template_id','message','status','gateway_id','response','sent_at'];
    protected $casts = ['sent_at'=>'datetime'];
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
    public function template(): BelongsTo { return $this->belongsTo(WhatsappTemplate::class); }
    public function gateway(): BelongsTo { return $this->belongsTo(WhatsappGateway::class); }
}
