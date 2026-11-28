<?php

namespace App\Support\Features\Fup;

/** Pembelian top-up kuota FUP ditolak. $shortfall > 0 = saldo kurang sebesar itu (Rupiah). */
class FupException extends \RuntimeException
{
    public int $shortfall = 0;

    public static function insufficient(float $shortfall): self
    {
        $short = (int) ceil(max(0, $shortfall));
        $e = new self('Saldo kurang ' . Fup::rp($short));
        $e->shortfall = $short;
        return $e;
    }
}
