<?php

namespace App\Support\Features\Loyalty;

/** Penolakan bisnis Poin Loyalitas (pesan Bahasa Indonesia, aman ditampilkan ke pelanggan). */
class LoyaltyException extends \RuntimeException
{
    /** Kekurangan poin (0 = bukan masalah poin). */
    public int $shortfall = 0;

    public static function shortfall(int $short): self
    {
        $e = new self('Poin kurang ' . number_format($short, 0, ',', '.'));
        $e->shortfall = $short;
        return $e;
    }
}
