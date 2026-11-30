<?php

namespace App\Support\Features\Approval\Handlers;

use App\Models\Customer;
use App\Models\WalletTransaction;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalRequest;
use App\Support\Features\Wallet;

/**
 * Pengurangan / penarikan saldo manual (WalletAdminController::store kind adjustment_minus | withdraw).
 * payload: customer_id, amount, type (adjustment|withdraw), note, proof (path disk public, opsional).
 * Mutasi dicatat atas nama pembuat permintaan (created_by = requested_by), sama seperti jalur langsung.
 */
class WalletDebitHandler extends BaseHandler
{
    public function label(): string
    {
        return 'Kurangi / tarik saldo';
    }

    public function execute(ApprovalRequest $r): string
    {
        $p = (array) $r->payload;
        $type = in_array($p['type'] ?? '', ['adjustment', 'withdraw'], true) ? $p['type'] : null;
        $amt  = round((float) ($p['amount'] ?? 0), 2);
        if (!$type || $amt <= 0) throw new ApprovalException('Data permintaan saldo tidak valid.');

        $c = Customer::query()->find($p['customer_id'] ?? null);
        if (!$c) throw new ApprovalException('Pelanggan sudah tidak ada.');

        $note = (string) ($p['note'] ?? '') ?: ($type === 'withdraw' ? 'Penarikan saldo' : 'Penyesuaian (-)');
        try {
            $tx = Wallet::debit($c, $amt, $type, $note, 'ADMIN', $r->requested_by ? (int) $r->requested_by : null, $p['proof'] ?? null);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            throw new ApprovalException($e->getMessage());
        }

        return (WalletTransaction::TYPES[$tx->type] ?? 'Mutasi') . ' ' . Wallet::rp(abs((float) $tx->amount))
            . " {$c->name} tercatat. Saldo: " . Wallet::rp((float) $tx->balance_after);
    }
}
