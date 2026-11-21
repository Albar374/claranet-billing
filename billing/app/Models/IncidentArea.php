<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IncidentArea extends Model
{
    public $timestamps = false;
    protected $fillable = ['incident_id', 'area_type', 'area_id', 'area_name'];

    public function incident() { return $this->belongsTo(Incident::class); }
}
