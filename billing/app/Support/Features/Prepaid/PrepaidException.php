<?php

namespace App\Support\Features\Prepaid;

/** Pembelian Paket Prabayar ditolak. $shortfall > 0 = saldo kurang sebesar itu (Rupiah). */
class PrepaidException extends \RuntimeException
{
    public int $shortfall = 0;

    public static function insufficient(float $shortfall): self
    {
        $short = (int) ceil(max(0, $shortfall));
        $e = new self('Saldo kurang ' . Prepaid::rp($short));
        $e->shortfall = $short;
        return $e;
    }
}
