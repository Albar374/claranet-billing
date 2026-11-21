<?php

namespace App\AppModules\Pengaturan\Support;

use App\AppModules\Action;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi yang input web-nya disusun SENDIRI oleh closure input() (field aksi tidak dipetakan otomatis).
 * Dipakai untuk route simpan pengaturan yang menyimpan SEMUA input apa adanya (mis. settings.update)
 * atau membaca checkbox dengan has() — nilai null dibuang agar tidak ikut terkirim.
 */
class RawAction extends Action
{
    public function buildInput(?Model $model, array $data): array
    {
        $input = $this->inputUsing ? ($this->inputUsing)($model, $data) : [];

        return array_filter($input, fn ($v) => $v !== null);
    }
}
