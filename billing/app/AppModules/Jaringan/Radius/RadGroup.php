<?php

namespace App\AppModules\Jaringan\Radius;

/** Profile RADIUS = groupname di `radgroupreply` (satu baris per group lewat GROUP BY). */
class RadGroup extends RadiusTable
{
    protected $table = 'radgroupreply';
    protected $primaryKey = 'groupname';
    protected $keyType = 'string';
    public $incrementing = false;
}
