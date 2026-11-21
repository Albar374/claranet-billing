<?php

namespace App\AppModules\Jaringan\Radius;

use Illuminate\Database\Eloquent\Model;

/**
 * Model baca-saja tabel FreeRADIUS di koneksi "radius" (dikonfigurasi RadiusService dari Setting).
 * Hanya dipakai modul native untuk membaca; semua tulis tetap lewat RadiusController (web).
 */
abstract class RadiusTable extends Model
{
    protected $connection = 'radius';
    public $timestamps = false;
    protected $guarded = ['*'];
}
