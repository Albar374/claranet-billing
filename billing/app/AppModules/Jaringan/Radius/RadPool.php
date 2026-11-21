<?php

namespace App\AppModules\Jaringan\Radius;

/** IP Pool RADIUS = pool_name di `radippool` (satu baris per pool lewat GROUP BY). */
class RadPool extends RadiusTable
{
    protected $table = 'radippool';
    protected $primaryKey = 'pool_name';
    protected $keyType = 'string';
    public $incrementing = false;
}
