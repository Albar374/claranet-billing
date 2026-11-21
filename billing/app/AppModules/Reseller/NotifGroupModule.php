<?php

namespace App\AppModules\Reseller;

use App\AppModules\Pengaturan\Support\GroupChannelKit;
use App\AppModules\Pengaturan\Support\GroupChannelModule;
use App\Models\User;
use App\Services\WhatsappService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Portal Reseller → Notifikasi Grup (ResellerNotificationChannelController).
 * Saluran milik mitra login saja (owner_type reseller + reseller_id), event tiket.* + setoran.*;
 * grup WA hanya lewat gateway milik mitra (WhatsappService::forReseller): Fonnte mitra atau sesi
 * Baileys milik mitra sendiri (ResellerWaSession, session id reseller-*) — sesi ISP tidak pernah dipakai.
 * Portal tidak punya route toggle → Aktif/Nonaktif = update dengan is_active dibalik.
 */
class NotifGroupModule extends ResellerModule
{
    use GroupChannelModule {
        formFields as groupFormFields;
    }

    public function key(): string { return 'reseller-notif-groups'; }
    public function menuRoutes(): array { return ['reseller.notif-groups']; }
    public function title(): string { return 'Notifikasi Grup'; }
    public function icon(): string { return 'fa-bell'; }

    protected function eventCatalog(): array
    {
        return GroupChannelKit::resellerCatalog();
    }

    /** Sama dengan ResellerNotificationChannelController::TICKET_TYPES. */
    protected function ticketTypeOptions(): array
    {
        $c = \App\Http\Controllers\ResellerNotificationChannelController::class;
        return defined($c . '::TICKET_TYPES') ? constant($c . '::TICKET_TYPES') : array_slice(GroupChannelKit::TICKET_TYPES, 0, 4, true);
    }

    protected function webRoute(string $kind): ?string
    {
        return match ($kind) {
            'store'   => 'reseller.notif-groups.store',
            'update'  => 'reseller.notif-groups.update',
            'destroy' => 'reseller.notif-groups.destroy',
            'test'    => 'reseller.notif-groups.test',
            default   => null,
        };
    }

    protected function scopedChannels(User $user): Builder
    {
        $class = GroupChannelKit::MODEL;
        $r = $this->reseller($user);
        // Tabel saluran global (koneksi mysql) sedangkan id mitra per-DB perusahaan → batasi juga ke
        // koneksi mitra (company_conn diisi otomatis saat dibuat) agar id sama di DB lain tidak tercampur.
        $conn = $r->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
        return $class::query()->where('owner_type', 'reseller')->where('reseller_id', $r->id)
            ->where(fn ($w) => $w->whereNull('company_conn')->orWhere('company_conn', $conn));
    }

    public const WA_UNAVAILABLE = 'WhatsApp grup untuk mitra memerlukan WhatsApp milik mitra sendiri (scan QR di menu WhatsApp Gateway, harus terhubung) atau Fonnte; atau gunakan Telegram.';

    /**
     * Gateway WA mitra yang boleh dipakai untuk grup (WhatsappService::forReseller):
     *  - fonnte → token/perangkat milik mitra sendiri;
     *  - local  → sesi Baileys MILIK MITRA (ResellerWaSession::sessionId), hanya bila terhubung.
     * Tidak pernah mendaftar/mengirim grup lewat sesi/gateway ISP untuk mitra.
     */
    private function partnerGateway(): ?Model
    {
        if (!method_exists(WhatsappService::class, 'forReseller') || !$this->user) return null;
        try {
            $r  = $this->reseller();
            $gw = WhatsappService::forReseller($r);
            if (!$gw) return null;
            $prov = strtolower((string) $gw->provider);
            if ($prov === 'fonnte') return $gw;
            if ($prov !== 'local' || !class_exists(\App\Services\ResellerWaSession::class)) return null;
            if (!\App\Services\ResellerWaSession::isConnected($r)) return null;
            $gw->extra = array_merge((array) ($gw->extra ?? []), [
                'session_id'  => \App\Services\ResellerWaSession::sessionId($r),
                'reseller_id' => $r->id,
            ]);
            return $gw;
        } catch (\Throwable) {
            return null;
        }
    }

    private ?Model $partnerGw = null;
    private bool $partnerGwResolved = false;

    private function cachedPartnerGateway(): ?Model
    {
        if (!$this->partnerGwResolved) {
            $this->partnerGw = $this->partnerGateway();
            $this->partnerGwResolved = true;
        }
        return $this->partnerGw;
    }

    private ?bool $waAllowed = null;

    private function waAllowed(): bool
    {
        return $this->waAllowed ??= $this->cachedPartnerGateway() !== null;
    }

    /**
     * Form bersama (tanpa filter zona/scope — controller mengisi sendiri). Jenis "Grup WhatsApp" hanya
     * bila mitra punya gateway WA sendiri — Fonnte / WA scan QR terhubung (atau saluran yang sedang diubah memang WA grup).
     */
    public function formFields(): array
    {
        $wa = $this->waAllowed();
        $editingWa = !$wa && ($m = $this->contextModel()) && $m->type === 'whatsapp_group';
        $types = ($wa || $editingWa) ? GroupChannelKit::TYPES : ['telegram' => GroupChannelKit::TYPES['telegram']];

        $out = [];
        foreach ($this->groupFormFields() as $f) {
            $k = $f->key();
            if ($k === 'type') {
                $f = (clone $f)->options($types)->help($wa ? null : self::WA_UNAVAILABLE);
            } elseif ($k === 'group_pick') {
                if (!$wa) continue;
                $f = (clone $f)->help('Daftar grup dari WhatsApp milik Anda (menu WhatsApp Gateway). Atau isi ID grup manual.');
            } elseif ($k === 'group_jid' && !$wa) {
                $f = (clone $f)->help(self::WA_UNAVAILABLE);
            }
            $out[] = $f;
        }
        return $out;
    }

    protected function waGroupPickOptions(string $q): array
    {
        $gw = $this->cachedPartnerGateway();
        if (!$gw) return [];
        $r = $this->reseller();

        if (strtolower((string) $gw->provider) === 'local') {
            $sid = \App\Services\ResellerWaSession::sessionId($r);
            return GroupChannelKit::waGroupOptions($gw, $sid, 'r' . $r->id . ':' . sha1('local|' . $sid),
                fn ($g) => $g['id'] . '||' . ($g['name'] ?? ''));
        }

        return GroupChannelKit::waGroupOptions($gw, null, 'r' . $r->id . ':' . sha1('fonnte|' . (string) $gw->api_key),
            fn ($g) => $g['id'] . '||' . ($g['name'] ?? ''));
    }
}
