<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kabel fiber optik manual di Peta Jaringan.
 * Ujung kabel polimorfik sederhana: from_type/to_type = odc|odp|olt|pop.
 * Infrastruktur peta jaringan DIPAKAI BERSAMA A & B → pin ke mysql (sumber tunggal).
 */
class FiberLink extends Model
{
    protected $connection = 'mysql';

    protected $fillable = ['from_type', 'from_id', 'to_type', 'to_id', 'color', 'cores', 'label', 'waypoints'];
    protected $casts    = ['waypoints' => 'array', 'cores' => 'array'];

    /** Peta tipe ujung kabel → kelas model. */
    public const ENDPOINT_MODELS = [
        'odc' => Odc::class,
        'odp' => Odp::class,
        'olt' => OltDevice::class,
        'pop' => Pop::class,
        'jb'  => JointBox::class,
    ];
}
