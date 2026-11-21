<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WhatsappGateway extends Model {
    // Config gateway WhatsApp/Qiscus bersifat global — pin ke mysql canonical
    // supaya admin Perusahaan B (default=mysql_b) tetap baca config yang sama.
    protected $connection = 'mysql';
    protected $fillable = ['name','provider','api_url','api_key','sender_number','extra','is_active','is_default'];
    protected $casts = ['is_active'=>'boolean','is_default'=>'boolean','extra'=>'array'];
    protected $hidden = ['api_key'];
    public static function getDefault(): ?self { return static::where('is_default', true)->where('is_active', true)->where('provider', '!=', 'qiscus')->orderBy('id')->first() ?? static::where('is_default', true)->where('is_active', true)->orderBy('id')->first(); }
    public function scopeActive($query) { return $query->where('is_active', true); }
}
