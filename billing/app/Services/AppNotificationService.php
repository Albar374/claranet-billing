<?php
namespace App\Services;

use App\Models\CustomerNotification;
use App\Models\StaffNotification;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Role;

class AppNotificationService
{
    /** Cache per-instance agar DB hanya di-query sekali per request. */
    private ?array $roleSettingsCache = null;

    private function push(): PushNotificationService
    {
        return app(PushNotificationService::class);
    }

    /**
     * Muat semua notification_role_settings dari DB, di-cache per instance.
     * Format: ['new_ticket' => ['Developer' => true, 'Administrator' => false], ...]
     */
    private function getRoleSettings(): array
    {
        if ($this->roleSettingsCache === null) {
            $this->roleSettingsCache = \App\Models\NotificationRoleSetting::all()
                ->groupBy('notification_type')
                ->map(fn($rows) => $rows->pluck('enabled', 'role_name')->toArray())
                ->toArray();
        }
        return $this->roleSettingsCache;
    }

    /**
     * Filter daftar user ID berdasarkan pengaturan role untuk tipe notifikasi ini.
     * Jika belum ada setting untuk tipe ini, semua ID lolos (default = aktif semua).
     */
    private function filterUsersByRoleSetting(array $userIds, string $type): array
    {
        if (empty($userIds)) return [];

        $settings = $this->getRoleSettings()[$type] ?? null;
        if ($settings === null) return $userIds;

        $enabledRoles    = array_keys(array_filter($settings));
        $configuredRoles = array_keys($settings);

        // Pengaturan hanya berlaku untuk role yang tampil di halaman pengaturan
        // (Developer/Administrator/Teknisi/Gudang). User yang tak punya satu pun role
        // tsb (mis. Reseller penerima notif tiket pelanggannya) tetap menerima notif —
        // sebelumnya mereka ikut tersaring habis begitu admin menyimpan pengaturan.
        return User::whereIn('id', $userIds)
            ->where(fn ($w) => $w
                ->when($enabledRoles, fn ($q) => $q->whereHas('roles', fn ($r) => $r->whereIn('name', $enabledRoles)))
                ->orWhereDoesntHave('roles', fn ($r) => $r->whereIn('name', $configuredRoles)))
            ->pluck('id')
            ->toArray();
    }

    // ── Pelanggan ─────────────────────────────────────────────────────────

    public function notifyCustomerInvoice(int $customerId, string $invoiceNumber, string $url, int $invoiceId = 0): void
    {
        CustomerNotification::create([
            'customer_id' => $customerId,
            'type'        => 'invoice_created',
            'title'       => 'Tagihan Baru',
            'body'        => "Tagihan {$invoiceNumber} telah diterbitkan.",
            'url'         => $url,
        ]);
        $this->push()->notifyCustomer($customerId, 'Tagihan Baru', "Tagihan {$invoiceNumber} telah diterbitkan.", [
            'type'           => 'invoice_created',
            'url'            => $url,
            'invoice_id'     => (string) $invoiceId,
            'invoice_number' => $invoiceNumber,
        ], 'invoice_created');
    }

    public function notifyCustomerInvoicePaid(int $customerId, string $invoiceNumber, string $url, int $invoiceId = 0): void
    {
        CustomerNotification::create([
            'customer_id' => $customerId,
            'type'        => 'invoice_paid',
            'title'       => 'Pembayaran Diterima',
            'body'        => "Tagihan {$invoiceNumber} telah lunas. Terima kasih!",
            'url'         => $url,
        ]);
        $this->push()->notifyCustomer($customerId, 'Pembayaran Diterima', "Tagihan {$invoiceNumber} telah lunas. Terima kasih!", [
            'type'           => 'invoice_paid',
            'url'            => $url,
            'invoice_id'     => (string) $invoiceId,
            'invoice_number' => $invoiceNumber,
        ], 'invoice_paid');
    }

    public function notifyCustomerProgress(int $customerId, string $ticketNumber, string $actorName, string $url): void
    {
        CustomerNotification::create([
            'customer_id' => $customerId,
            'type'        => 'progress_added',
            'title'       => 'Update Tiket ' . $ticketNumber,
            'body'        => "{$actorName} menambahkan update progress.",
            'url'         => $url,
        ]);
        $this->push()->notifyCustomer($customerId, 'Update Tiket ' . $ticketNumber, "{$actorName} menambahkan update progress.", ['type' => 'progress_added', 'url' => $url]);
    }

    public function notifyCustomerTicketStatus(int $customerId, string $ticketNumber, string $status, string $url): void
    {
        $label = match($status) {
            'in_progress' => 'sedang diproses',
            'resolved'    => 'telah diselesaikan',
            'closed'      => 'telah ditutup',
            default       => 'diperbarui',
        };
        CustomerNotification::create([
            'customer_id' => $customerId,
            'type'        => 'ticket_updated',
            'title'       => 'Status Tiket ' . $ticketNumber,
            'body'        => "Tiket Anda {$label}.",
            'url'         => $url,
        ]);
        $this->push()->notifyCustomer($customerId, 'Status Tiket ' . $ticketNumber, "Tiket Anda {$label}.", ['type' => 'ticket_updated', 'url' => $url]);
    }

    // ── Staff (Admin & Teknisi) ───────────────────────────────────────────

    /**
     * Kirim notifikasi ke semua admin aktif dan teknisi yang terkait tiket.
     */
    public function notifyStaffProgress(Ticket $ticket, string $actorName, string $url): void
    {
        $userIds = $this->resolveStaffIds($ticket);
        foreach ($userIds as $uid) {
            StaffNotification::create([
                'user_id' => $uid,
                'type'    => 'progress_added',
                'title'   => 'Update Progress ' . $ticket->ticket_number,
                'body'    => "{$actorName} menambahkan update pada tiket.",
                'url'     => $url,
            ]);
        }
    }

    public function notifyStaffNewTicket(Ticket $ticket, string $url): void
    {
        $userIds = $this->resolveStaffIds($ticket);
        foreach ($userIds as $uid) {
            StaffNotification::create([
                'user_id' => $uid,
                'type'    => 'ticket_created',
                'title'   => 'Tiket Baru dari Pelanggan',
                'body'    => $ticket->ticket_number . ': ' . $ticket->title,
                'url'     => $url,
            ]);
        }
    }

    public function notifyAdminWithdrawalRequest(string $resellerName, int $amount, string $url, int $resellerId = 0): void
    {
        $adminIds = $this->resolveAdminIds();
        foreach ($adminIds as $uid) {
            StaffNotification::create([
                'user_id'     => $uid,
                'reseller_id' => $resellerId ?: null,
                'type'        => 'withdrawal_request',
                'title'       => 'Pengajuan Pencairan Dana',
                'body'        => "Reseller {$resellerName} mengajukan pencairan sebesar Rp " . number_format($amount, 0, ',', '.'),
                'url'         => $url,
            ]);
        }
    }

    public function notifyAdminChangeRequest(string $resellerName, string $customerName, string $url, int $resellerId = 0): void
    {
        $adminIds = $this->resolveAdminIds();
        foreach ($adminIds as $uid) {
            StaffNotification::create([
                'user_id'     => $uid,
                'reseller_id' => $resellerId ?: null,
                'type'        => 'change_request',
                'title'       => 'Permintaan Edit Pelanggan',
                'body'        => "Reseller {$resellerName} meminta perubahan data pelanggan {$customerName}.",
                'url'         => $url,
            ]);
        }
    }

    public function notifyAdminWithdrawalCancelled(string $resellerName, int $amount, string $url, int $resellerId = 0): void
    {
        $adminIds = $this->resolveAdminIds();
        foreach ($adminIds as $uid) {
            StaffNotification::create([
                'user_id'     => $uid,
                'reseller_id' => $resellerId ?: null,
                'type'        => 'withdrawal_cancelled',
                'title'       => 'Pencairan Dibatalkan',
                'body'        => "Reseller {$resellerName} membatalkan pengajuan pencairan Rp " . number_format($amount, 0, ',', '.') . ".",
                'url'         => $url,
            ]);
        }
    }

    /**
     * Notif untuk request perubahan paket/profile/pool reseller.
     */
    public function notifyAdminPaketRequest(string $resellerName, string $entityType, string $action, string $entityName, string $url, int $resellerId = 0): void
    {
        $adminIds = $this->resolveAdminIds();
        $entityLabel = match (strtolower($entityType)) {
            'package' => 'Paket Internet',
            'profile' => 'Profile Mikrotik',
            'pool'    => 'IP Pool',
            default   => ucfirst($entityType),
        };
        $actionLabel = match (strtolower($action)) {
            'create' => 'menambah',
            'update' => 'mengubah',
            'delete' => 'menghapus',
            default  => 'mengubah',
        };
        foreach ($adminIds as $uid) {
            StaffNotification::create([
                'user_id'     => $uid,
                'reseller_id' => $resellerId ?: null,
                'type'        => 'paket_request',
                'title'   => 'Permintaan ' . $entityLabel . ' Reseller',
                'body'    => "Reseller {$resellerName} {$actionLabel} {$entityLabel}" . ($entityName ? " \"{$entityName}\"" : '') . ", menunggu persetujuan.",
                'url'     => $url,
            ]);
        }
    }

    public function notifyAdminInfraRequest(string $technicianName, string $infraType, string $action, string $url): void
    {
        $adminIds = $this->resolveAdminIds();
        $label = match ($action) {
            'create' => 'menambah',
            'update' => 'memperbarui',
            'delete' => 'menghapus',
            default  => 'mengubah',
        };
        foreach ($adminIds as $uid) {
            StaffNotification::create([
                'user_id' => $uid,
                'type'    => 'infra_request',
                'title'   => 'Update Infrastruktur',
                'body'    => "Teknisi {$technicianName} {$label} data {$infraType}, menunggu persetujuan.",
                'url'     => $url,
            ]);
        }
    }

    public function notifyAdminItemRequest(string $technicianName, int $itemCount, string $url): void
    {
        $adminIds = $this->resolveAdminIds();
        foreach ($adminIds as $uid) {
            StaffNotification::create([
                'user_id' => $uid,
                'type'    => 'item_request',
                'title'   => 'Permintaan Barang Gudang',
                'body'    => "Teknisi {$technicianName} mengajukan permintaan {$itemCount} barang.",
                'url'     => $url,
            ]);
        }
    }

    private function resolveAdminIds(): array
    {
        $roles = $this->adminRoleNames();
        if (empty($roles)) return [];

        $ids = User::role($roles)
            ->where('is_active', true)
            ->pluck('id')
            ->toArray();

        return $this->existingStaffUserIds($ids);
    }

    /**
     * Saring daftar user_id agar HANYA berisi user yang benar-benar ada di koneksi
     * tujuan StaffNotification. User di-pin ke `mysql` (DB A), tapi StaffNotification
     * mengikuti koneksi default (mysql_b untuk Perusahaan B). Tanpa saring ini,
     * insert StaffNotification untuk admin yang belum di-mirror ke DB B akan melanggar
     * FK staff_notifications.user_id → users.id.
     */
    private function existingStaffUserIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) return [];

        $conn = (new StaffNotification)->getConnectionName() ?: config('database.default');

        return \Illuminate\Support\Facades\DB::connection($conn)
            ->table('users')
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    private function resolveStaffIds(Ticket $ticket): array
    {
        $adminIds = $this->resolveAdminIds(); // sudah difilter ke koneksi StaffNotification
        $techIds  = $ticket->technicians()->pluck('users.id')->toArray();

        // Saring gabungan agar teknisi pun hanya yang ada di koneksi StaffNotification.
        return $this->existingStaffUserIds(array_merge($adminIds, $techIds));
    }

    /**
     * Filter daftar role admin yang benar-benar ada di DB. Spatie's User::role()
     * throws RoleDoesNotExist jika salah satu role tidak ada, jadi harus disaring dulu.
     */
    private function adminRoleNames(): array
    {
        $candidates = [
            User::DEVELOPER_ROLE,           // 'Developer'
            'Administrator',
            User::LEGACY_DEVELOPER_ROLE,    // 'super-admin'
            User::LEGACY_DEVELOPER_ROLE_ALT,// 'superadmin'
        ];

        return Role::whereIn('name', $candidates)
            ->where('guard_name', 'web')
            ->pluck('name')
            ->toArray();
    }

    private function resolveRoleUserIds(string $role): array
    {
        $exists = Role::where('name', $role)->where('guard_name', 'web')->exists();
        if (!$exists) return [];
        $ids = User::role($role)->where('is_active', true)->pluck('id')->toArray();
        return $this->existingStaffUserIds($ids);
    }

    // ── PUSHER UMUM ────────────────────────────────────────────────────────
    //
    // Helper internal untuk push notif ke daftar user_id manapun. Dipakai oleh
    // semua method `notify*` baru di bawah supaya konsisten.

    private function pushToUsers(array $userIds, string $type, string $title, string $body, string $url = '#', int $resellerId = 0): void
    {
        $filteredIds = $this->filterUsersByRoleSetting($userIds, $type);
        // Hanya user yang ada di koneksi StaffNotification (cegah FK fail di Perusahaan B).
        $filteredIds = $this->existingStaffUserIds($filteredIds);
        foreach (array_unique(array_filter($filteredIds)) as $uid) {
            StaffNotification::create([
                'user_id'     => $uid,
                'reseller_id' => $resellerId ?: null,
                'type'        => $type,
                'title'       => $title,
                'body'        => $body,
                'url'         => $url,
            ]);
        }
    }

    /**
     * Notif generik ke semua admin (Developer/Administrator) — ikut pengaturan role per tipe.
     * Dipakai mis. oleh ResellerSetoranNotifier (setoran mitra).
     */
    public function notifyAdmins(string $type, string $title, string $body, string $url = '#', int $resellerId = 0): void
    {
        $this->pushToUsers($this->resolveAdminIds(), $type, $title, $body, $url, $resellerId);
    }

    // ── NOTIF TARGETED PER ROLE ────────────────────────────────────────────

    /**
     * Notif ke reseller (user yang me-link ke Reseller).
     */
    public function notifyReseller(int $resellerId, string $type, string $title, string $body, string $url = '#'): void
    {
        $userId = \App\Models\Reseller::where('id', $resellerId)->value('user_id');
        if (!$userId) return;
        $this->pushToUsers([$userId], $type, $title, $body, $url);
    }

    /**
     * Notif ke daftar teknisi (user IDs).
     */
    public function notifyTechnicians(array $technicianIds, string $type, string $title, string $body, string $url = '#'): void
    {
        $this->pushToUsers($technicianIds, $type, $title, $body, $url);
    }

    /**
     * Notif ke semua user role Gudang aktif.
     */
    public function notifyGudang(string $type, string $title, string $body, string $url = '#'): void
    {
        $this->pushToUsers($this->resolveRoleUserIds('Gudang'), $type, $title, $body, $url);
    }

    // ── EVENT-BASED NOTIFICATION (Multi-role) ──────────────────────────────
    //
    // Helper untuk event-event spesifik yang seharusnya disebar ke beberapa role
    // sekaligus (admin + role yang relevan). Hemat panggilan controller.

    /**
     * Tiket baru → admin + teknisi yang ditugaskan.
     */
    public function notifyTicketCreated(Ticket $ticket, string $url): void
    {
        $ticket->loadMissing('technicians', 'customer');
        $customerName = $ticket->customer?->name ?? '—';
        $typeLabel = match (true) {
            $ticket->type === 'pemasangan'        => 'Tiket Pemasangan',
            $ticket->type === 'dismantle'         => 'Tiket Dismantle',
            $ticket->complaint_type_id !== null   => 'Tiket Gangguan',
            default                               => 'Tiket Baru',
        };

        // Admin
        $this->pushToUsers($this->resolveAdminIds(), 'new_ticket', $typeLabel, "{$ticket->ticket_number}: {$customerName}", $url);

        // Teknisi yang ditugaskan
        $techIds = $ticket->technicians->pluck('id')->all();
        if (!empty($techIds)) {
            $this->pushToUsers($techIds, 'ticket_assigned', 'Tiket Ditugaskan ke Anda', "{$ticket->ticket_number}: {$customerName}", $url);
        }
    }

    /**
     * Request pemasangan baru (landing page form) → admin.
     */
    public function notifyInstallationRequest(string $customerName, string $url): void
    {
        $this->pushToUsers($this->resolveAdminIds(), 'installation_request', 'Request Pemasangan Baru', "Calon pelanggan: {$customerName}", $url);
    }

    /**
     * Item request dari teknisi → admin + role Gudang.
     */
    public function notifyItemRequestCreated(string $technicianName, int $itemCount, string $url): void
    {
        $body = "Teknisi {$technicianName} mengajukan {$itemCount} barang.";
        $this->pushToUsers($this->resolveAdminIds(), 'item_request', 'Permintaan Barang Gudang', $body, $url);
        $this->pushToUsers($this->resolveRoleUserIds('Gudang'), 'item_request', 'Permintaan Barang Baru', $body, $url);
    }

    /**
     * Item request di-approve oleh gudang → teknisi.
     */
    public function notifyItemRequestApproved(int $technicianId, string $refNumber, string $url): void
    {
        $this->pushToUsers([$technicianId], 'item_request_approved', 'Permintaan Disetujui', "Permintaan {$refNumber} disetujui gudang.", $url);
    }

    /**
     * Item request di-tolak → teknisi.
     */
    public function notifyItemRequestRejected(int $technicianId, string $refNumber, string $url, string $reason = ''): void
    {
        $body = "Permintaan {$refNumber} ditolak gudang." . ($reason ? " Alasan: {$reason}" : '');
        $this->pushToUsers([$technicianId], 'item_request_rejected', 'Permintaan Ditolak', $body, $url);
    }

    /**
     * Infra request dari teknisi → admin (sudah di-handle existing notifyAdminInfraRequest).
     * Untuk konfirmasi balik ke teknisi saat approved/rejected:
     */
    public function notifyInfraRequestApproved(int $technicianId, string $infraType, string $url): void
    {
        $this->pushToUsers([$technicianId], 'infra_request_approved', 'Update Infra Disetujui', "Permintaan update {$infraType} Anda disetujui.", $url);
    }

    public function notifyInfraRequestRejected(int $technicianId, string $infraType, string $url, string $reason = ''): void
    {
        $body = "Permintaan update {$infraType} ditolak admin." . ($reason ? " Alasan: {$reason}" : '');
        $this->pushToUsers([$technicianId], 'infra_request_rejected', 'Update Infra Ditolak', $body, $url);
    }

    /**
     * Change request reseller di-approve/reject → reseller.
     */
    public function notifyResellerChangeRequestApproved(int $resellerId, string $customerName, string $url): void
    {
        $this->notifyReseller($resellerId, 'change_request_approved', 'Permintaan Disetujui', "Perubahan untuk pelanggan {$customerName} telah disetujui admin.", $url);
    }

    public function notifyResellerChangeRequestRejected(int $resellerId, string $customerName, string $url, string $reason = ''): void
    {
        $body = "Perubahan untuk pelanggan {$customerName} ditolak admin." . ($reason ? " Alasan: {$reason}" : '');
        $this->notifyReseller($resellerId, 'change_request_rejected', 'Permintaan Ditolak', $body, $url);
    }

    /**
     * Pencairan di-approve/reject → reseller.
     */
    public function notifyResellerWithdrawalApproved(int $resellerId, int $amount, string $url): void
    {
        $this->notifyReseller($resellerId, 'withdrawal_approved', 'Pencairan Disetujui',
            "Pencairan Rp " . number_format($amount, 0, ',', '.') . " telah disetujui.", $url);
    }

    public function notifyResellerWithdrawalRejected(int $resellerId, int $amount, string $url, string $reason = ''): void
    {
        $body = "Pencairan Rp " . number_format($amount, 0, ',', '.') . " ditolak." . ($reason ? " Alasan: {$reason}" : '');
        $this->notifyReseller($resellerId, 'withdrawal_rejected', 'Pencairan Ditolak', $body, $url);
    }

    // ── Pencairan Vendor ──────────────────────────────────────────────────

    /** Notif ke admin saat vendor mengajukan pencairan. */
    public function notifyAdminVendorWithdrawal(string $vendorName, int $amount, string $url): void
    {
        $this->pushToUsers($this->resolveAdminIds(), 'withdrawal_request', 'Pengajuan Pencairan Vendor',
            "Vendor {$vendorName} mengajukan pencairan Rp " . number_format($amount, 0, ',', '.') . ".", $url);
    }

    /** Notif ke user vendor (teknisi) saat status pencairan berubah. */
    public function notifyVendorWithdrawalStatus(int $userId, string $statusLabel, int $amount, string $url): void
    {
        if ($userId <= 0) return;
        $this->pushToUsers([$userId], 'withdrawal_status', "Pencairan {$statusLabel}",
            "Pencairan Rp " . number_format($amount, 0, ',', '.') . " kini berstatus: {$statusLabel}.", $url);
    }

    // ── Request Pengaturan Akun Reseller ──────────────────────────────────

    public function notifyAdminSettingsRequest(string $resellerName, string $url, int $resellerId = 0): void
    {
        $this->pushToUsers(
            $this->resolveAdminIds(),
            'change_request',
            'Permohonan Pengaturan Akun',
            "Reseller {$resellerName} mengajukan perubahan pengaturan akun, menunggu persetujuan.",
            $url,
            $resellerId
        );
    }

    // ── Paket Change Request approve/reject → reseller ───────────────────

    public function notifyResellerPaketRequestApproved(int $resellerId, string $entityLabel, string $actionLabel, string $entityName, string $url): void
    {
        $this->notifyReseller(
            $resellerId,
            'infra_request_approved',
            'Permintaan ' . $entityLabel . ' Disetujui',
            "Permintaan {$actionLabel} {$entityLabel}" . ($entityName ? " \"{$entityName}\"" : '') . " telah disetujui admin.",
            $url
        );
    }

    public function notifyResellerPaketRequestRejected(int $resellerId, string $entityLabel, string $actionLabel, string $entityName, string $url, string $reason = ''): void
    {
        $body = "Permintaan {$actionLabel} {$entityLabel}" . ($entityName ? " \"{$entityName}\"" : '') . " ditolak admin." . ($reason ? " Alasan: {$reason}" : '');
        $this->notifyReseller($resellerId, 'infra_request_rejected', 'Permintaan ' . $entityLabel . ' Ditolak', $body, $url);
    }

    // ── Tiket dari reseller → admin + teknisi ─────────────────────────────

    public function notifyAdminResellerTicket(string $resellerName, string $ticketNumber, string $customerName, string $url, int $resellerId = 0): void
    {
        $this->pushToUsers(
            $this->resolveAdminIds(),
            'new_ticket',
            'Tiket Gangguan dari Reseller',
            "Reseller {$resellerName} membuat tiket {$ticketNumber} untuk pelanggan {$customerName}.",
            $url,
            $resellerId
        );
    }

    public function notifyTechnicianResellerTicket(array $techUserIds, string $ticketNumber, string $customerName, string $url): void
    {
        // Pemanggil (portal reseller) mengirim URL halaman reseller yang tidak bisa dibuka
        // teknisi → arahkan ke detail tiket di portal teknisi, dan pastikan penerimanya
        // hanya teknisi milik reseller pemilik tiket.
        $resellerId = 0;
        $ticket = Ticket::where('ticket_number', $ticketNumber)->first(['id', 'reseller_id']);
        if ($ticket) {
            if (\Illuminate\Support\Facades\Route::has('teknisi.tickets.show')) {
                $url = route('teknisi.tickets.show', $ticket->id);
            }
            if ($ticket->reseller_id) {
                $resellerId  = (int) $ticket->reseller_id;
                $techUserIds = $this->resellerTeknisiIds($resellerId, $techUserIds);
            }
        }

        $this->pushToUsers(
            $techUserIds,
            'ticket_assigned',
            'Tiket Ditugaskan ke Anda',
            "Tiket {$ticketNumber} untuk pelanggan {$customerName}.",
            $url,
            $resellerId
        );
    }

    // ── Teknisi mitra (reseller) ─────────────────────────────────────────

    /**
     * Saring daftar user_id agar hanya teknisi milik reseller tsb (pivot reseller_teknisi
     * di koneksi Reseller). Cegah notif tiket mitra nyasar ke teknisi ISP / mitra lain.
     *
     * @return int[]
     */
    public function resellerTeknisiIds(int $resellerId, ?array $only = null): array
    {
        $reseller = \App\Models\Reseller::find($resellerId);
        if (!$reseller) return [];
        $conn = $reseller->getConnectionName() ?: config('database.default');

        $q = \Illuminate\Support\Facades\DB::connection($conn)->table('reseller_teknisi')
            ->where('reseller_id', $resellerId);
        if ($only !== null) {
            $only = array_values(array_filter(array_map('intval', $only)));
            if (!$only) return [];
            $q->whereIn('user_id', $only);
        }

        $ids = $q->pluck('user_id')->map(fn ($v) => (int) $v)->all();

        return User::whereIn('id', $ids)->where('is_active', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Notif in-app (+ dibaca aplikasi staf via /api/staff/notifikasi) ke teknisi mitra.
     * $techUserIds null = semua teknisi aktif milik reseller.
     */
    public function notifyResellerTeknisi(int $resellerId, ?array $techUserIds, string $type, string $title, string $body, string $url = '#'): void
    {
        $this->pushToUsers($this->resellerTeknisiIds($resellerId, $techUserIds), $type, $title, $body, $url, $resellerId);
    }

    /** Barang dari Gudang Mitra diserahkan / ditarik dari teknisi mitra. */
    public function notifyResellerTeknisiStock(int $resellerId, int $techUserId, string $itemName, int $qty, bool $handover, string $url = '#'): void
    {
        $this->notifyResellerTeknisi(
            $resellerId,
            [$techUserId],
            $handover ? 'item_handover' : 'item_withdrawn',
            $handover ? 'Barang Diserahkan ke Anda' : 'Barang Ditarik Mitra',
            $handover
                ? "Mitra menyerahkan {$qty} x {$itemName} ke stok Anda."
                : "Mitra menarik {$qty} x {$itemName} dari stok Anda.",
            $url
        );
    }

    /**
     * Teknisi mitra memperbarui / menyelesaikan tiket → kabari reseller pemilik tiket.
     * Tidak melakukan apa pun untuk tiket ISP (reseller_id null).
     */
    public function notifyResellerTicketProgress(Ticket $ticket, string $actorName, string $message, string $url = '#', bool $completed = false): void
    {
        if (!$ticket->reseller_id) return;

        $customerName = $ticket->customer?->name ?? $ticket->prospect?->name ?? '';
        $suffix = $customerName !== '' ? " ({$customerName})" : '';
        $this->notifyReseller(
            (int) $ticket->reseller_id,
            $completed ? 'ticket_completed' : 'progress_added',
            $completed ? "Tiket {$ticket->ticket_number} Selesai" : "Update Tiket {$ticket->ticket_number}",
            trim("{$actorName}: {$message}") . $suffix,
            $url
        );
    }

    // ── Infra request approve/reject → teknisi ────────────────────────────

    public function notifyTechnicianInfraApproved(int $techUserId, string $type, string $action, string $url): void
    {
        $this->pushToUsers([$techUserId], 'infra_request_approved', 'Permintaan Infrastruktur Disetujui',
            "Permintaan {$action} {$type} Anda telah disetujui admin.", $url);
    }

    public function notifyTechnicianInfraRejected(int $techUserId, string $type, string $action, string $url, string $reason = ''): void
    {
        $body = "Permintaan {$action} {$type} Anda ditolak admin." . ($reason ? " Alasan: {$reason}" : '');
        $this->pushToUsers([$techUserId], 'infra_request_rejected', 'Permintaan Infrastruktur Ditolak', $body, $url);
    }

    // ── Tiket pelanggan reseller → notify reseller juga ──────────────────

    public function notifyResellerCustomerTicket(int $resellerId, string $ticketNumber, string $customerName, string $url): void
    {
        $this->notifyReseller(
            $resellerId,
            'new_ticket',
            'Tiket Baru dari Pelanggan',
            "Pelanggan {$customerName} membuat tiket {$ticketNumber}.",
            $url
        );
    }

    // ── Import request reseller → admin & reseller ────────────────────────

    public function notifyAdminImportRequest(string $resellerName, string $typeLabel, int $rowCount, string $url, int $resellerId = 0): void
    {
        $adminIds = $this->resolveAdminIds();
        $this->pushToUsers($adminIds, 'import_request_pending',
            'Permintaan Import Data',
            "Reseller {$resellerName} mengajukan import {$typeLabel} ({$rowCount} baris). Menunggu persetujuan.",
            $url,
            $resellerId
        );
    }

    public function notifyResellerImportApproved(int $resellerId, string $typeLabel, int $imported, int $skipped, string $url): void
    {
        $msg = "Import {$typeLabel} disetujui: {$imported} data berhasil diimport";
        if ($skipped > 0) $msg .= ", {$skipped} dilewati";
        $msg .= '.';
        $this->notifyReseller($resellerId, 'import_request_approved', 'Import Data Disetujui', $msg, $url);
    }

    public function notifyResellerImportRejected(int $resellerId, string $typeLabel, string $reason, string $url): void
    {
        $body = "Permintaan import {$typeLabel} Anda ditolak admin." . ($reason ? " Alasan: {$reason}" : '');
        $this->notifyReseller($resellerId, 'import_request_rejected', 'Import Data Ditolak', $body, $url);
    }
}
