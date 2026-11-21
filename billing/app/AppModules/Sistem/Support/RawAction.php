<?php

namespace App\AppModules\Sistem\Support;

use App\AppModules\Action;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi yang input web-nya disusun SENDIRI oleh closure input() — field aksi tidak dipetakan otomatis
 * (dipakai form web yang menyimpan semua input apa adanya / checkbox hidden "0"). Nilai null dibuang.
 */
class RawAction extends Action
{
    public function buildInput(?Model $model, array $data): array
    {
        $input = $this->inputUsing ? ($this->inputUsing)($model, $data) : [];

        return array_filter($input, fn ($v) => $v !== null);
    }
}
