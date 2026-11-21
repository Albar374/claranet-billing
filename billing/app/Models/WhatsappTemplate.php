<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WhatsappTemplate extends Model {
    // Template WhatsApp global — pin ke mysql canonical (sama untuk A dan B).
    protected $connection = 'mysql';
    protected $fillable = ['name','type','message_type','subject','body','is_active','buttons','image_url','footer'];
    protected $casts = ['is_active'=>'boolean','buttons'=>'array'];
    public function render(array $vars): string {
        $body = $this->body;
        foreach ($vars as $key => $val) { $body = str_replace('{'.$key.'}', $val, $body); }
        return $body;
    }
    public function renderButtons(array $vars): array {
        $buttons = $this->buttons ?? [];
        return array_map(function($btn) use ($vars) {
            foreach ($vars as $key => $val) {
                if (isset($btn['url']))         $btn['url']         = str_replace('{'.$key.'}', $val, $btn['url']);
                if (isset($btn['phoneNumber'])) $btn['phoneNumber'] = str_replace('{'.$key.'}', $val, $btn['phoneNumber']);
                if (isset($btn['copyCode']))    $btn['copyCode']    = str_replace('{'.$key.'}', $val, $btn['copyCode']);
            }
            return $btn;
        }, $buttons);
    }
    public function hasButtons(): bool { return !empty($this->buttons); }
    public function isButtonMessage(): bool { return $this->message_type === 'button'; }
    public static function getByType(string $type): ?self { return static::where('type', $type)->where('is_active', true)->first(); }
}
