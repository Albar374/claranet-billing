<?php

namespace App\Support\Features\BankMutation;

use Carbon\Carbon;

/**
 * Normalisasi mutasi dari webhook (gaya Moota) dan impor CSV / tempel teks.
 *
 * Bentuk hasil normalize():
 *   ['external_id' => string, 'type' => 'CR'|'DB', 'amount' => float (positif), 'description' => string,
 *    'date' => Carbon, 'account' => ?string, 'bank' => ?string]
 */
final class MutationParser
{
    public const MAX_IMPORT_ROWS = 2000;

    /**
     * Ambil daftar mutasi dari body webhook: array mutasi, {"mutations":[..]} / {"data":[..]}, atau satu objek.
     *
     * @return array<int,array>
     */
    public static function webhookItems(mixed $payload): array
    {
        if (!is_array($payload)) return [];
        foreach (['mutations', 'data'] as $k) {
            if (isset($payload[$k]) && is_array($payload[$k])) {
                $payload = $payload[$k];
                break;
            }
        }
        if (array_is_list($payload)) return array_values(array_filter($payload, 'is_array'));
        return isset($payload['amount']) ? [$payload] : [];
    }

    /** @return array|null null = baris tidak valid (tanpa nominal). */
    public static function normalize(array $r, ?string $defaultType = null): ?array
    {
        $rawAmount = $r['amount'] ?? $r['nominal'] ?? null;
        $amount = self::parseAmount($rawAmount);
        if ($amount === null) return null;

        $type = self::parseType($r['type'] ?? $r['mutation_type'] ?? $r['tipe'] ?? null);
        if ($type === null) $type = $amount < 0 ? 'DB' : ($defaultType ?? null);
        if ($type === null) return null;
        $amount = abs($amount);

        $dateRaw = $r['date'] ?? $r['mutation_date'] ?? $r['tanggal'] ?? $r['created_at'] ?? null;
        $date = self::parseDate(is_scalar($dateRaw) ? (string) $dateRaw : null) ?? now();

        $description = trim((string) ($r['description'] ?? $r['keterangan'] ?? $r['note'] ?? ''));

        $bankField = $r['bank'] ?? null;
        $account = $r['account_number'] ?? $r['account'] ?? $r['rekening']
            ?? (is_array($bankField) ? ($bankField['account_number'] ?? null) : null);
        $bank = $r['bank_type'] ?? (is_array($bankField) ? ($bankField['bank_type'] ?? $bankField['label'] ?? null) : $bankField);

        $id = $r['mutation_id'] ?? $r['id'] ?? null;
        $externalId = (is_scalar($id) && trim((string) $id) !== '')
            ? mb_substr(trim((string) $id), 0, 180)
            : 'h:' . sha1(implode('|', [
                is_scalar($dateRaw) ? trim((string) $dateRaw) : '', number_format($amount, 2, '.', ''), $type,
                $description, is_scalar($account) ? trim((string) $account) : '',
            ]));

        return [
            'external_id' => $externalId,
            'type'        => $type,
            'amount'      => round($amount, 2),
            'description' => mb_substr($description, 0, 2000),
            'date'        => $date,
            'account'     => is_scalar($account) && trim((string) $account) !== '' ? mb_substr(trim((string) $account), 0, 60) : null,
            'bank'        => is_scalar($bank) && trim((string) $bank) !== '' ? mb_substr(trim((string) $bank), 0, 50) : null,
        ];
    }

    public static function parseType(mixed $v): ?string
    {
        if (!is_scalar($v)) return null;
        $t = strtoupper(trim((string) $v));
        if (in_array($t, ['CR', 'C', 'K', 'CREDIT', 'KREDIT', 'IN', 'MASUK'], true)) return 'CR';
        if (in_array($t, ['DB', 'D', 'DEBIT', 'DEBET', 'OUT', 'KELUAR'], true)) return 'DB';
        return null;
    }

    /** "Rp 1.500.123,00" / "1,500,123.00" / "1500123" / 150123 → float (bertanda). null = bukan angka. */
    public static function parseAmount(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) return (float) $v;
        if (!is_string($v)) return null;
        $s = trim($v);
        $neg = str_starts_with($s, '-') || str_starts_with($s, '(') || preg_match('/\b(DB|D)\s*$/i', $s);
        $s = preg_replace('/[^0-9.,]/', '', $s);
        if ($s === '' || !preg_match('/\d/', $s)) return null;

        $hasDot = str_contains($s, '.');
        $hasComma = str_contains($s, ',');
        if ($hasDot && $hasComma) {
            // Pemisah terakhir = desimal.
            if (strrpos($s, ',') > strrpos($s, '.')) {
                $s = str_replace(['.', ','], ['', '.'], $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } elseif ($hasComma) {
            $s = preg_match('/^\d+,\d{1,2}$/', $s) ? str_replace(',', '.', $s) : str_replace(',', '', $s);
        } elseif ($hasDot) {
            if (substr_count($s, '.') > 1 || preg_match('/\.\d{3}$/', $s)) $s = str_replace('.', '', $s);
        }
        if (!is_numeric($s)) return null;
        return $neg ? -(float) $s : (float) $s;
    }

    public static function parseDate(?string $s): ?Carbon
    {
        $s = trim((string) $s);
        if ($s === '') return null;
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'Y-m-d\TH:i:sP', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y', 'j/n/Y H:i:s', 'j/n/Y H:i', 'j/n/Y',
                  'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y', 'j-n-Y', 'd/m/y', 'j/n/y'] as $f) {
            try {
                $d = Carbon::createFromFormat('!' . $f, $s);
                if ($d !== false && $d->format($f) === $s) return $d;
            } catch (\Throwable) {
            }
        }
        try {
            return Carbon::parse($s);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Teks CSV / tempel dari internet banking → daftar baris mentah (untuk normalize()).
     * Kolom default (tanpa header): tanggal, keterangan, nominal, tipe (CR/DB, opsional), rekening (opsional).
     * Dengan header: dikenali tanggal/date, keterangan/description, nominal/amount/jumlah, tipe/type,
     * rekening/account, serta kolom terpisah kredit/credit & debet/debit.
     * Pemisah: tab, ';' atau ',' (dideteksi dari baris pertama).
     *
     * @return array<int,array>
     */
    public static function parseText(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $text)));
        if ($text === '') return [];
        $lines = array_values(array_filter(explode("\n", $text), fn ($l) => trim($l) !== ''));
        $lines = array_slice($lines, 0, self::MAX_IMPORT_ROWS + 1);

        $first = $lines[0];
        $delim = str_contains($first, "\t") ? "\t" : (str_contains($first, ';') ? ';' : ',');

        $map = ['date' => 0, 'description' => 1, 'amount' => 2, 'type' => 3, 'account' => 4];
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv($first, $delim));
        $found = [];
        foreach ($header as $i => $h) {
            $key = match (true) {
                (bool) preg_match('/^(tanggal|tgl|date|waktu)/', $h)            => 'date',
                (bool) preg_match('/^(keterangan|deskripsi|description|uraian|berita|note)/', $h) => 'description',
                (bool) preg_match('/^(nominal|amount|jumlah|mutasi)/', $h)      => 'amount',
                (bool) preg_match('/^(kredit|credit|cr)$/', $h)                 => 'credit',
                (bool) preg_match('/^(debet|debit|db)$/', $h)                   => 'debit',
                (bool) preg_match('/^(tipe|type|jenis)/', $h)                   => 'type',
                (bool) preg_match('/^(rekening|account|no\.? ?rek)/', $h)       => 'account',
                (bool) preg_match('/^(id|mutation_id|ref|no\.? ?ref)$/', $h)                => 'id',
                default => null,
            };
            if ($key !== null && !isset($found[$key])) $found[$key] = $i;
        }
        // Header = ada kolom nominal/kredit yang dikenali DAN tidak ada sel berisi angka (baris data selalu punya angka).
        $hasNumber = false;
        foreach ($header as $h) {
            if (self::parseAmount($h) !== null) { $hasNumber = true; break; }
        }
        $hasHeader = !$hasNumber && (isset($found['amount']) || isset($found['credit']));
        if ($hasHeader) {
            $map = $found;
            array_shift($lines);
        }

        $rows = [];
        foreach (array_slice($lines, 0, self::MAX_IMPORT_ROWS) as $line) {
            $cols = str_getcsv($line, $delim);
            $get = fn (string $k) => isset($map[$k]) ? trim((string) ($cols[$map[$k]] ?? '')) : null;

            $amount = $get('amount');
            $type = $get('type');
            if (isset($map['credit']) || isset($map['debit'])) {
                $cr = self::parseAmount($get('credit') ?? '');
                $db = self::parseAmount($get('debit') ?? '');
                if ($cr !== null && abs($cr) > 0) { $amount = (string) abs($cr); $type = 'CR'; }
                elseif ($db !== null && abs($db) > 0) { $amount = (string) abs($db); $type = 'DB'; }
            } elseif ($amount !== null && ($type === null || $type === '') && preg_match('/\s(CR|DB)\s*$/i', $amount, $m)) {
                $type = strtoupper($m[1]);
            }
            if ($amount === null || $amount === '') continue;

            $rows[] = array_filter([
                'id'          => $get('id') ?: null,
                'date'        => $get('date'),
                'description' => $get('description'),
                'amount'      => $amount,
                'type'        => $type ?: null,
                'account'     => $get('account') ?: null,
            ], fn ($v) => $v !== null);
        }
        return $rows;
    }
}
