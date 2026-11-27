<?php

namespace App\Support\Features\WaSafe;

/**
 * Pengacak teks broadcast (Mode Aman):
 *  - {nama} / {name} → nama pelanggan,
 *  - spintax {a|b|c} → salah satu pilihan acak (boleh bersarang: {Halo|{Hai|Hi}}),
 *  - CTA balasan ditambahkan di akhir (bila diisi & belum ada di pesan),
 *  - 1–3 karakter tak terlihat (U+200B / U+200C) di ujung → teks tidak identik byte-per-byte.
 * Placeholder tanpa "|" (mis. {link}) dibiarkan apa adanya.
 */
final class WaSafeText
{
    public const ZW = ["\u{200B}", "\u{200C}"];

    public static function render(string $message, ?string $name = null, string $cta = ''): string
    {
        $text = self::base($message, $name, $cta);
        return $text . self::randomSuffix();
    }

    /** Teks tanpa sufiks tak terlihat (dipakai render() & penjamin keunikan). */
    public static function base(string $message, ?string $name = null, string $cta = ''): string
    {
        $name = trim(str_replace(['{', '}', '|'], '', (string) $name));
        $display = $name !== '' ? $name : 'Pelanggan';
        $text = preg_replace_callback('/\{\s*(nama|name)\s*\}/iu', fn () => $display, $message) ?? $message;
        $text = self::spin($text);
        $text = rtrim($text);

        $cta = trim($cta);
        if ($cta !== '' && !str_contains($text, $cta)) {
            $text .= "\n\n" . $cta;
        }
        return $text;
    }

    /** Ekspansi spintax {a|b|c} dari yang terdalam; bersarang didukung. */
    public static function spin(string $text): string
    {
        for ($i = 0; $i < 100; $i++) {
            $next = preg_replace_callback('/\{([^{}]*\|[^{}]*)\}/u', function ($m) {
                $opts = explode('|', $m[1]);
                return $opts[random_int(0, count($opts) - 1)];
            }, $text, 1, $n);
            if ($next === null || $n === 0) break;
            $text = $next;
        }
        return $text;
    }

    public static function randomSuffix(): string
    {
        $s = '';
        $len = random_int(1, 3);
        for ($i = 0; $i < $len; $i++) $s .= self::ZW[random_int(0, 1)];
        return $s;
    }

    /** Sufiks unik deterministik dari angka (biner U+200B=0 / U+200C=1), diawali U+200C. */
    public static function indexSuffix(int $n): string
    {
        $s = "\u{200C}";
        foreach (str_split(decbin(max(0, $n))) as $bit) $s .= self::ZW[(int) $bit];
        return $s;
    }

    /**
     * Render banyak pesan sekaligus dengan jaminan tidak ada dua teks identik:
     * bila sufiks acak bentrok, dicoba ulang lalu jatuh ke sufiks indeks.
     */
    public static function uniqueRenderer(string $cta): \Closure
    {
        $seen = [];
        $i = 0;
        return function (string $message, ?string $name) use (&$seen, &$i, $cta): string {
            $i++;
            $base = self::base($message, $name, $cta);
            for ($try = 0; $try < 6; $try++) {
                $t = $base . self::randomSuffix();
                if (!isset($seen[$t])) { $seen[$t] = true; return $t; }
            }
            $t = $base . str_repeat(self::ZW[0], 4) . self::indexSuffix($i);
            $seen[$t] = true;
            return $t;
        };
    }
}
