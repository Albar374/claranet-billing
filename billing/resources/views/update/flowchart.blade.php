@extends('layouts.app')
@section('title', 'Flowchart Sistem')
@section('breadcrumb')
<a href="{{ route('update.index') }}" class="text-gray-400 hover:text-gray-600">Info Aplikasi</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Flowchart Sistem</span>
@endsection

@push('styles')
<style>
    .mermaid { text-align: center; padding: 20px; background: #fafbfc; border-radius: 12px; overflow-x: auto; }
    .mermaid svg { max-width: 100%; height: auto; }
    .flow-section { scroll-margin-top: 80px; }
    .flow-toc-link { display: block; padding: 6px 12px; border-radius: 6px; color: #374151; font-size: 13px; }
    .flow-toc-link:hover { background: #eff6ff; color: #1d4ed8; }
    .flow-toc-link.active { background: #dbeafe; color: #1e40af; font-weight: 600; }
    .narration { background: #f9fafb; border-left: 4px solid #3b82f6; padding: 12px 16px; border-radius: 0 8px 8px 0; font-size: 13px; line-height: 1.6; color: #374151; }
    .narration strong { color: #1e3a8a; }
    .badge-tag { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; margin-right: 4px; }
</style>
@endpush

@section('content')
<div class="space-y-6 max-w-7xl mx-auto pb-12">

    {{-- Header --}}
    <div class="bg-gradient-to-r from-indigo-50 via-blue-50 to-cyan-50 border border-blue-100 rounded-2xl p-6">
        <div class="flex items-start justify-between flex-wrap gap-3">
            <div>
                <h1 class="text-2xl font-bold text-gray-800"><i class="fas fa-diagram-project mr-2 text-indigo-500"></i>Flowchart &amp; Alur Sistem</h1>
                <p class="text-sm text-gray-600 mt-1">Peta lengkap semua fitur — dari login hingga operasional Perusahaan A &amp; B, beserta cara kerjanya.</p>
            </div>
            <div class="flex gap-2">
                <button onclick="window.print()" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50">
                    <i class="fas fa-print"></i> Cetak
                </button>
                <a href="{{ route('update.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-700 text-white text-sm font-medium rounded-xl hover:bg-gray-800">
                    <i class="fas fa-arrow-left"></i> Kembali
                </a>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

        {{-- TOC sticky --}}
        <aside class="lg:col-span-1">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 sticky top-24">
                <p class="text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-2 px-1">Daftar Alur</p>
                <nav class="space-y-0.5">
                    <a href="#sec-arch"        class="flow-toc-link"><i class="fas fa-sitemap w-4 text-indigo-500"></i> 1. Arsitektur Multi-DB</a>
                    <a href="#sec-login"       class="flow-toc-link"><i class="fas fa-right-to-bracket w-4 text-blue-500"></i> 2. Login &amp; Routing</a>
                    <a href="#sec-context"     class="flow-toc-link"><i class="fas fa-exchange-alt w-4 text-purple-500"></i> 3. Company Context</a>
                    <a href="#sec-admin"       class="flow-toc-link"><i class="fas fa-user-shield w-4 text-cyan-500"></i> 4. Portal Admin (A/B)</a>
                    <a href="#sec-teknisi"     class="flow-toc-link"><i class="fas fa-screwdriver-wrench w-4 text-green-500"></i> 5. Portal Teknisi</a>
                    <a href="#sec-gudang"      class="flow-toc-link"><i class="fas fa-warehouse w-4 text-amber-500"></i> 6. Portal Gudang</a>
                    <a href="#sec-sales"       class="flow-toc-link"><i class="fas fa-handshake w-4 text-pink-500"></i> 7. Portal Sales</a>
                    <a href="#sec-reseller"    class="flow-toc-link"><i class="fas fa-people-group w-4 text-fuchsia-500"></i> 8. Portal Reseller</a>
                    <a href="#sec-customer"    class="flow-toc-link"><i class="fas fa-user w-4 text-teal-500"></i> 9. Portal Pelanggan</a>
                    <a href="#sec-invoice"     class="flow-toc-link"><i class="fas fa-receipt w-4 text-orange-500"></i> 10. Invoice &amp; Payment</a>
                    <a href="#sec-ticket"      class="flow-toc-link"><i class="fas fa-ticket w-4 text-red-500"></i> 11. Tiket Pemasangan/Gangguan</a>
                    <a href="#sec-isolir"      class="flow-toc-link"><i class="fas fa-user-clock w-4 text-rose-500"></i> 12. Jatuh Tempo &amp; Isolir</a>
                    <a href="#sec-inventory"   class="flow-toc-link"><i class="fas fa-boxes-stacked w-4 text-yellow-600"></i> 13. Inventory Mirror</a>
                    <a href="#sec-mikrotik"    class="flow-toc-link"><i class="fas fa-server w-4 text-emerald-500"></i> 14. Mikrotik &amp; OLT</a>
                    <a href="#sec-doku"        class="flow-toc-link"><i class="fas fa-credit-card w-4 text-violet-500"></i> 15. Webhook DOKU</a>
                    <a href="#sec-schedule"    class="flow-toc-link"><i class="fas fa-clock w-4 text-blue-600"></i> 16. Scheduler</a>
                    <a href="#sec-update"      class="flow-toc-link"><i class="fas fa-cloud-arrow-down w-4 text-sky-500"></i> 17. Auto-Update GitHub</a>
                    <a href="#sec-backup"      class="flow-toc-link"><i class="fas fa-database w-4 text-gray-600"></i> 18. Backup Database</a>
                </nav>
            </div>
        </aside>

        <main class="lg:col-span-3 space-y-8">

            {{-- ═══════════════ 1. ARSITEKTUR ═══════════════ --}}
            <section id="sec-arch" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#e0e7ff;color:#3730a3">1</span> Arsitektur Multi-Database</h2>
                <p class="text-sm text-gray-500 mb-4">Satu aplikasi Laravel melayani dua perusahaan dengan dua database terpisah (Opsi 2).</p>

                <div class="mermaid">
graph TB
    APP["Laravel App (satu instance)"]
    DBA[("MySQL mysql<br/>billing_isp<br/>Perusahaan A")]
    DBB[("MySQL mysql_b<br/>billing_isp_b<br/>Perusahaan B")]
    TA["customers, invoices, tickets,<br/>mikrotik_devices, dll."]
    TB["customers, invoices, tickets,<br/>mikrotik_devices, dll.<br/>(schema identik)"]
    PINNED["Tabel SHARED — pinned ke mysql"]
    USR["users + roles<br/>UserObserver mirror admin B ke DB B"]
    INV["inventory_items, categories, units,<br/>transactions, item_requests,<br/>user_item_holdings<br/>InventoryMirrorObserver mirror ke DB B"]

    APP -->|"default ke A"| DBA
    APP -.->|"switch via SetCompanyContext"| DBB
    DBA --> TA
    DBB --> TB
    APP --> PINNED
    PINNED --> USR
    PINNED --> INV

    style APP fill:#3b82f6,color:#fff
    style DBA fill:#dbeafe,color:#1e3a8a
    style DBB fill:#fce7f3,color:#9d174d
    style PINNED fill:#fef3c7,color:#92400e
                </div>
                <div class="narration mt-4">
                    <strong>Cara kerja:</strong> Setiap request membawa konteks perusahaan (dari <code>user.company_id</code> atau query <code>?c=b</code>). Middleware <code>SetCompanyContext</code> men-switch <code>config('database.default')</code> sehingga semua Eloquent default mengikuti perusahaan yang sedang aktif. Data <strong>shared</strong> (user, inventory) tetap di DB A sebagai canonical source, observer mereplikasi ke DB B untuk memenuhi FK constraint dan mempermudah lookup.
                </div>
            </section>

            {{-- ═══════════════ 2. LOGIN ═══════════════ --}}
            <section id="sec-login" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#dbeafe;color:#1e40af">2</span> Login &amp; Routing per-Role</h2>

                <div class="mermaid">
flowchart TD
    L["User buka /login"]
    CRED["Input email/username + password"]
    AUTH{"Validasi credentials?"}
    ROLE{"Role utama user?"}
    ADM["/admin → Dashboard Admin"]
    TEK["/teknisi → Dashboard Teknisi"]
    GUD["/gudang → Dashboard Gudang"]
    SAL["/sales-portal → Dashboard Sales"]
    RES["/reseller-portal → Dashboard Reseller"]
    CHKLIC{"License valid?"}
    LOCK["Hanya halaman /admin/update yang bisa dibuka<br/>untuk perbarui token GitHub"]
    CHKCMP{"user.company_id?"}
    DBADEF["Default DB = mysql"]
    DBBDEF["Default DB = mysql_b<br/>sidebar tampilkan badge B"]
    DASHA["Dashboard Perusahaan A"]
    DASHB["Dashboard Perusahaan B"]

    L --> CRED
    CRED --> AUTH
    AUTH -- gagal --> L
    AUTH -- sukses --> ROLE
    ROLE -->|Developer / Administrator / Helpdesk / Adm Keuangan| ADM
    ROLE -->|Teknisi| TEK
    ROLE -->|Gudang| GUD
    ROLE -->|Sales/Marketing| SAL
    ROLE -->|Reseller| RES
    ADM --> CHKLIC
    CHKLIC -- tidak --> LOCK
    CHKLIC -->|ya atau bypass-local| CHKCMP
    CHKCMP -->|= 1 atau null| DBADEF
    CHKCMP -->|= 2| DBBDEF
    DBADEF --> DASHA
    DBBDEF --> DASHB

    style L fill:#fef3c7
    style ROLE fill:#fef3c7
    style CHKLIC fill:#fef3c7
    style CHKCMP fill:#fef3c7
    style LOCK fill:#fee2e2,color:#991b1b
    style DASHA fill:#dbeafe
    style DASHB fill:#fce7f3
                </div>
                <div class="narration mt-4">
                    <strong>Login flow</strong> dimulai dari <code>LoginController::login()</code>. Setelah session ter-set, middleware <code>CheckApplicationLicense</code> cek lisensi (di-bypass untuk env=local atau host=localhost). Jika valid, middleware <code>SetCompanyContext</code> menyetel DB default. <code>CheckMenuAccess</code> kemudian memfilter menu sidebar berdasarkan permission role aktif.
                </div>
            </section>

            {{-- ═══════════════ 3. COMPANY CONTEXT ═══════════════ --}}
            <section id="sec-context" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#ede9fe;color:#5b21b6">3</span> Company Context per-Request</h2>

                <div class="mermaid">
flowchart LR
    REQ["HTTP Request"]
    MW1["StartSession"]
    MW2["Authenticate"]
    MW3["SetCompanyContext"]
    CTX{"Company aktif?"}
    DA["config default = mysql"]
    DB["config default = mysql_b<br/>DB::setDefaultConnection mysql_b"]
    BIND["SubstituteBindings<br/>route-model binding pakai DB aktif"]
    CTRL["Controller Action"]
    RESP["Response"]

    REQ --> MW1 --> MW2 --> MW3
    MW3 -->|"baca user.company_id + query c=b + body input c=b"| CTX
    CTX -->|A atau shared| DA
    CTX -->|B| DB
    DA --> BIND
    DB --> BIND
    BIND --> CTRL --> RESP

    style MW3 fill:#a78bfa,color:#fff
    style BIND fill:#34d399,color:#fff
                </div>
                <div class="narration mt-4">
                    <strong>Urutan middleware kritikal:</strong> <code>SetCompanyContext</code> WAJIB jalan sebelum <code>SubstituteBindings</code> (diatur via <code>$middleware->priority(...)</code> di <code>bootstrap/app.php</code>). Tanpa urutan ini, route-model binding seperti <code>edit(MikrotikDevice $mikrotik)</code> dari Perusahaan B akan 404 karena Laravel mencari di mysql padahal data ada di mysql_b. Untuk shared staff yang ingin akses resource Perusahaan B, link dibangun dengan <code>?c=b</code> (mis. <code>/teknisi/tiket/123?c=b</code>).
                </div>
            </section>

            {{-- ═══════════════ 4. PORTAL ADMIN ═══════════════ --}}
            <section id="sec-admin" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#cffafe;color:#155e75">4</span> Portal Admin (Perusahaan A &amp; B)</h2>

                <div class="mermaid">
graph TB
    ADMA["Admin A login (company_id=1)"]
    ADMB["Admin B login (company_id=2)"]
    SBA["Sidebar default tanpa badge"]
    SBB["Sidebar dengan badge B (warna pink)"]
    MOD["Modul Admin"]
    M1["Pelanggan / Customer — per-DB"]
    M2["Tagihan / Invoice — per-DB"]
    M3["Tiket Pemasangan / Gangguan — per-DB"]
    M4["Mikrotik / OLT / ODP — per-DB"]
    M5["Pengaturan (Schedule, Notifikasi, Template)"]
    M6["Laporan — filter per-DB"]
    M7["Inventory / Gudang — SHARED A=B"]
    M8["Backup DB — dibatasi by company_id"]
    M9["Manajemen User &amp; Role — SHARED"]

    ADMA --> SBA
    ADMB --> SBB
    SBA --> MOD
    SBB --> MOD
    MOD --> M1
    MOD --> M2
    MOD --> M3
    MOD --> M4
    MOD --> M5
    MOD --> M6
    MOD --> M7
    MOD --> M8
    MOD --> M9

    style ADMA fill:#dbeafe
    style ADMB fill:#fce7f3
    style M7 fill:#fef3c7
    style M9 fill:#fef3c7
                </div>
                <div class="narration mt-4">
                    <strong>Operasional admin per-perusahaan</strong> berjalan independen di DB masing-masing — kecuali data shared (inventory, users) yang otomatis disinkron. Admin A tidak bisa melihat pelanggan/invoice/tiket Perusahaan B, dan sebaliknya. Developer (super-admin) bisa switch role context untuk lihat sebagai Administrator, tetap dalam DB sesuai konteks login.
                </div>
            </section>

            {{-- ═══════════════ 5. TEKNISI ═══════════════ --}}
            <section id="sec-teknisi" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#dcfce7;color:#166534">5</span> Portal Teknisi (Shared — lihat A &amp; B sekaligus)</h2>

                <div class="mermaid">
flowchart TB
    T["Teknisi login (company_id=null)"]
    SHARED{"Shared staff?"}
    MERGE["CompanyMerge::collect / sum<br/>baca dari mysql + mysql_b"]
    LIST["Daftar Tiket Saya"]
    TABEL["Tampilkan gabungan A + B<br/>row Perusahaan B diberi label B"]
    KLIK{"User klik tiket?"}
    URL_A["/teknisi/tiket/123"]
    URL_B["/teknisi/tiket/123?c=b"]
    CTX_A["Context A — default mysql"]
    CTX_B["Context B — default mysql_b"]
    SHOW["showTicket — Ticket bind ke DB sesuai context"]
    ACT["Action di halaman detail"]
    A1["Update progress"]
    A2["Upload foto lapangan"]
    A3["Input barang terpasang"]
    A4["Aktivasi PPPoE/Static + push Mikrotik/OLT"]
    A5["Konversi prospek jadi pelanggan + buat invoice pemasangan"]
    A6["Tutup tiket"]

    T --> SHARED
    SHARED -- ya --> MERGE
    MERGE --> LIST --> TABEL --> KLIK
    KLIK -->|tiket A| URL_A
    KLIK -->|tiket B| URL_B
    URL_A --> CTX_A
    URL_B --> CTX_B
    CTX_A --> SHOW
    CTX_B --> SHOW
    SHOW --> ACT
    ACT --> A1
    ACT --> A2
    ACT --> A3
    ACT --> A4
    ACT --> A5
    ACT --> A6

    style T fill:#dcfce7
    style MERGE fill:#fde68a
    style URL_B fill:#fce7f3
                </div>
                <div class="narration mt-4">
                    <strong>Teknisi shared</strong> (<code>users.company_id = null</code>) record-nya disinkron ke kedua DB via <code>UserObserver</code>, sehingga FK <code>ticket_technicians.user_id</code> di DB B tetap valid. Halaman detail tiket render dengan <code>$companyQuery = ?c=b</code> jika tiket dari mysql_b — semua form action otomatis carry parameter ini sehingga submit POST tidak kehilangan konteks. <code>Ticket::technicians()</code> juga override agar pivot menulis ke DB yang sama dengan parent.
                </div>
            </section>

            {{-- ═══════════════ 6. GUDANG ═══════════════ --}}
            <section id="sec-gudang" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#fef3c7;color:#854d0e">6</span> Portal Gudang (Inventory Shared)</h2>

                <div class="mermaid">
flowchart LR
    G["Gudang login (company_id=null)"]
    DASH["Dashboard Gudang"]
    S1["Stok Barang — InventoryItem pinned ke mysql"]
    S2["Request Stok dari teknisi"]
    S3["Approval / Reject request"]
    S4["Barang Rusak / Perlu Dicek"]
    S5["Adjustment Stok"]
    S6["Pendingan Laporan Teknisi"]
    APPROVE{"Setujui request?"}
    HANDOFF["ItemFlowService::handOverToTechnician<br/>kurangi stok, tambah holding teknisi"]
    REJECT["update status=rejected"]
    MB[("mysql_b inventory_transactions")]

    G --> DASH
    DASH --> S1
    DASH --> S2
    DASH --> S3
    DASH --> S4
    DASH --> S5
    DASH --> S6
    S2 --> APPROVE
    APPROVE -- ya --> HANDOFF
    APPROVE -- tolak --> REJECT
    HANDOFF -.->|"observer mirror"| MB

    style G fill:#fef3c7
    style HANDOFF fill:#34d399,color:#fff
                </div>
                <div class="narration mt-4">
                    <strong>Inventory bersifat global</strong> — satu set data di DB A canonical, di-mirror ke DB B. Teknisi shared bisa request barang dan gudang approve dari satu portal yang sama, tidak peduli teknisi sedang menangani tiket dari Perusahaan A atau B. Stok berkurang/bertambah konsisten karena semua operasi melalui model Eloquent yang di-pin ke <code>mysql</code>.
                </div>
            </section>

            {{-- ═══════════════ 7. SALES ═══════════════ --}}
            <section id="sec-sales" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#fce7f3;color:#9d174d">7</span> Portal Sales / Marketing</h2>

                <div class="mermaid">
flowchart TB
    S["Sales login"]
    LINK["Halaman shareable link unik per sales"]
    PUBLIC["Calon pelanggan akses /sales/p/&lcub;token&rcub;"]
    FORM["Isi form pemasangan"]
    SAVE["InstallationRequest::create"]
    RIWAYAT["Halaman Riwayat Request Sales"]
    LIST["Daftar request yang dibuat sales ini"]
    ADMIN["Admin: menu Request Pemasangan"]
    PROSES{"Tindak lanjut?"}
    PR["ProspectCustomer"]
    RJ["status: rejected"]
    PD["status: pending — diteruskan nanti"]
    TIKET["Buat tiket pemasangan"]

    S --> LINK
    LINK --> PUBLIC --> FORM --> SAVE
    S --> RIWAYAT --> LIST
    SAVE --> ADMIN --> PROSES
    PROSES -->|input prospek| PR
    PROSES -->|tolak| RJ
    PROSES -->|pending| PD
    PR --> TIKET

    style S fill:#fce7f3
    style FORM fill:#dbeafe
    style TIKET fill:#dcfce7
                </div>
                <div class="narration mt-4">
                    <strong>Alur akuisisi pelanggan baru:</strong> Sales mendistribusikan link publik. Calon pelanggan mengisi form, tercatat sebagai <code>InstallationRequest</code> dengan <code>created_by = sales_id</code>. Admin tindak-lanjut → buat <code>ProspectCustomer</code> → buat tiket pemasangan → teknisi pasang → aktivasi → jadi <code>Customer</code> + invoice pertama (lihat alur Tiket).
                </div>
            </section>

            {{-- ═══════════════ 8. RESELLER ═══════════════ --}}
            <section id="sec-reseller" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#fae8ff;color:#86198f">8</span> Portal Reseller (Mitra)</h2>

                <div class="mermaid">
graph TB
    RES["Reseller login (role Reseller)"]
    RD["Dashboard Reseller"]
    R1["Data Pelanggan Saya — filter reseller_id = self"]
    R2["Tagihan / Invoice pelanggan + bagi hasil"]
    R3["Tiket Gangguan / Pemasangan"]
    R4["Mikrotik milik reseller"]
    R5["IP Pool + PPPoE Profile"]
    R6["Paket Internet"]
    R7["Pengaturan akun reseller"]
    R8["Teknisi reseller — akun teknisi link ke reseller"]
    SPLIT{"Pembayaran masuk?"}
    CALC["Hitung bagi hasil — reseller_deduction setting"]
    BALANCE["Update saldo reseller"]

    RES --> RD
    RD --> R1
    RD --> R2
    RD --> R3
    RD --> R4
    RD --> R5
    RD --> R6
    RD --> R7
    RD --> R8
    R2 --> SPLIT
    SPLIT -- ya --> CALC --> BALANCE

    style RES fill:#fae8ff
    style CALC fill:#fef3c7
                </div>
                <div class="narration mt-4">
                    <strong>Reseller</strong> bekerja seperti sub-administrator dengan scope terbatas pada <code>reseller_id</code>-nya. Semua tabel utama (customers, invoices, tickets) punya kolom <code>reseller_id</code>; query reseller portal selalu filter dengan ini. Bagi hasil dihitung saat pembayaran masuk berdasarkan setting persentase reseller.
                </div>
            </section>

            {{-- ═══════════════ 9. CUSTOMER ═══════════════ --}}
            <section id="sec-customer" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#ccfbf1;color:#115e59">9</span> Portal Pelanggan (Self-Service)</h2>

                <div class="mermaid">
flowchart TD
    C["Pelanggan login — customer_id + password"]
    CD["Dashboard Pelanggan"]
    C1["Lihat tagihan aktif"]
    C2["Riwayat pembayaran"]
    C3["Bayar via DOKU VA / QRIS"]
    C4["Komplain / lapor gangguan — auto-create tiket"]
    C5["Profil &amp; ubah password"]
    C6["Info paket internet"]
    DOKU["Redirect ke halaman DOKU"]
    PAY{"Bayar?"}
    WH["Webhook DOKU + checkStatus polling"]
    MARK["Mark invoice paid + kirim WA konfirmasi"]
    TICKET["Create Ticket type=gangguan"]
    ADM_TKT["Admin tindak lanjut + assign teknisi"]

    C --> CD
    CD --> C1
    CD --> C2
    CD --> C3
    CD --> C4
    CD --> C5
    CD --> C6
    C3 --> DOKU --> PAY
    PAY -- ya --> WH --> MARK
    C4 --> TICKET --> ADM_TKT

    style C fill:#ccfbf1
    style DOKU fill:#ede9fe
    style WH fill:#fef3c7
                </div>
                <div class="narration mt-4">
                    <strong>Customer Portal</strong> punya autentikasi terpisah dari user staff (pakai tabel <code>customers</code>, bukan <code>users</code>). Pelanggan bisa bayar online via DOKU, dan jika ada gangguan layanan bisa langsung buat tiket yang muncul di admin untuk di-assign ke teknisi.
                </div>
            </section>

            {{-- ═══════════════ 10. INVOICE & PEMBAYARAN ═══════════════ --}}
            <section id="sec-invoice" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#ffedd5;color:#9a3412">10</span> Invoice &amp; Pembayaran (Detail Penuh)</h2>

                <p class="text-sm text-gray-600 mb-4">Alur dari pembuatan invoice → multi-channel pembayaran → konfirmasi → reseller commission. Mencakup retry link DOKU, history tracking, polling fallback, dan multi-company.</p>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">10.1 Generate Invoice — Notifikasi</h3>
                <div class="mermaid">
flowchart TB
    subgraph SRC["Source Trigger"]
        G1["Scheduler bulanan"]
        G2["Admin manual"]
        G3["Aktivasi pelanggan baru"]
        G4["Custom one-off via API"]
    end

    subgraph CALC["Perhitungan"]
        C1["Subtotal = harga paket x periode"]
        C2["Tambah Addon"]
        C3["Tambah PPN 11 persen"]
        C4["Tambah Admin Fee"]
        C5["Kurang Diskon"]
        TOT["Total amount final"]
    end

    subgraph SAVE["Persistence"]
        NUM["Invoice generateNumber cek unique mysql + mysql_b"]
        DBV["Invoice create status unpaid"]
    end

    subgraph NOTIF["Notifikasi"]
        WA["WhatsApp invoice"]
        FCM["FCM push"]
        IN["In-app notification"]
        EMAIL["Email opsional"]
    end

    G1 --> C1
    G2 --> C1
    G3 --> C1
    G4 --> C1
    C1 --> C2 --> C3 --> C4 --> C5 --> TOT
    TOT --> NUM --> DBV
    DBV --> WA
    DBV --> FCM
    DBV --> IN
    DBV --> EMAIL

    style G1 fill:#ffedd5
    style DBV fill:#fef3c7
    style NUM fill:#fef3c7
                </div>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">10.2 Channel Pembayaran (5 Jalur)</h3>
                <div class="mermaid">
flowchart LR
    INV["Invoice unpaid"]
    INV --> CH{"Channel apa?"}

    CH -->|Cash atau Transfer| M["Admin input manual Catat Pembayaran"]
    CH -->|DOKU Checkout| DCO["DokuService createPayment"]
    CH -->|DOKU VA per-bank| DVA["DokuService createVirtualAccount"]
    CH -->|QRIS DOKU| DQR["DokuService createQris"]
    CH -->|Midtrans atau Xendit| OTH["Gateway lain"]

    M --> PAID
    DCO --> DGW["DOKU API"]
    DVA --> DGW
    DQR --> DGW
    OTH --> OWH["Webhook gateway lain"]

    DGW --> DURL["URL Pembayaran plus expiry"]
    DURL --> CUST["Customer buka link lalu bayar"]
    CUST --> DSUCCESS["DOKU process success"]
    DSUCCESS --> DWH["Webhook DOKU push"]
    DSUCCESS -.->|webhook fail| POLL["Cron polling fallback 5 menit"]
    DWH --> PAID
    POLL --> PAID
    OWH --> PAID

    PAID["InvoiceService pay status paid"]

    style INV fill:#fef3c7
    style PAID fill:#34d399,color:#fff
    style POLL fill:#fde68a
    style DWH fill:#ddd6fe
                </div>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">10.3 Retry Link DOKU (-R1, -R2, ...)</h3>
                <div class="mermaid">
flowchart TB
    REQ["Klik Buat Link Baru atau Bayar"]
    NEXT["nextDokuOrderId invoice"]
    PREV{"Sudah ada gateway_order_id?"}

    PREV -->|tidak| ORI["order_id = INV-XXX polos"]
    PREV -->|ya polos| R2["order_id = INV-XXX-R2"]
    PREV -->|ya retry n| RN["order_id = INV-XXX-Rn+1"]

    ORI --> POST["POST checkout v1 payment ke DOKU"]
    R2 --> POST
    RN --> POST

    POST -->|sukses| SAVE["Simpan gateway_order_id, history append, payment_url, expires_at"]
    POST -->|gagal INVOICE_ALREADY_USED| RETRY["Retry dengan suffix plus 1"]
    RETRY --> POST

    SAVE --> UI["Tampilkan link plus tombol Salin plus countdown"]

    REQ --> NEXT --> PREV

    style POST fill:#ddd6fe
    style SAVE fill:#dcfce7
                </div>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">10.4 Polling Fallback Setiap 5 Menit</h3>
                <div class="mermaid">
flowchart TB
    CRON["Cron schedule run per menit"]
    SCHED["doku auto sync status everyFiveMinutes"]
    CACHE{"Cache 25 detik ada?"}
    SKIP["Skip sudah recent"]
    FETCH["Query invoice unpaid where gateway_order_id not null"]
    FORX["Untuk setiap invoice"]
    CAND["buildOrderIdCandidates"]
    HCHK{"History ada?"}
    HOK["Pakai history list"]
    HEAL["Auto heal derive dari gateway_order_id terakhir, simpan ke history"]
    SCAN["Scan tiap variant via DOKU API orders v1 status"]
    CHECK{"transaction status SUCCESS atau order status ORDER_PAID?"}
    PAYP["InvoiceService pay plus notes detail plus kirim WA bukti bayar"]
    DUP["Skip txn id sudah ada di payments"]
    NXT["Lanjut invoice berikutnya"]

    CRON --> SCHED
    SCHED --> CACHE
    CACHE -->|ya| SKIP
    CACHE -->|tidak| FETCH
    FETCH --> FORX
    FORX --> CAND
    CAND --> HCHK
    HCHK -->|ya| HOK
    HCHK -->|tidak| HEAL
    HOK --> SCAN
    HEAL --> SCAN
    SCAN --> CHECK
    CHECK -->|ya| PAYP
    CHECK -->|tidak| NXT
    CHECK -.->|txn id sudah ada| DUP
    PAYP --> NXT

    style CRON fill:#1e40af,color:#fff
    style PAYP fill:#34d399,color:#fff
    style HEAL fill:#fde68a
                </div>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">10.5 Setelah Paid — Side Effects</h3>
                <div class="mermaid">
flowchart LR
    P["InvoiceService pay"]

    P --> P1["1. Insert Payment row plus txn_id plus gateway_raw plus notes"]
    P --> P2["2. Update Invoice status paid plus paid_at"]
    P --> P3["3. Restore service kalau isolir, kick PPPoE"]
    P --> P4["4. Award poin pelanggan setting points per amount"]
    P --> P5["5. Hitung bagi hasil reseller kalau ada"]
    P --> P6["6. Kirim WA konfirmasi bayar"]
    P --> P7["7. Update saldo reseller net commission"]

    style P fill:#34d399,color:#fff
                </div>

                <div class="narration mt-4">
                    <strong>Kunci fitur pembayaran:</strong>
                    <ul class="list-disc list-inside mt-2 space-y-1 text-xs">
                        <li><strong>Invoice number unik lintas DB</strong> — generator cek di mysql + mysql_b sebelum return</li>
                        <li><strong>Retry link DOKU</strong> — suffix -R1, -R2, ... dan SEMUA dilacak di <code>gateway_order_id_history</code> (JSON)</li>
                        <li><strong>Polling efisien</strong> — scan hanya order_id yg pernah dibuat (max 1× per attempt, bukan blind R1-R10)</li>
                        <li><strong>Auto-heal legacy</strong> — invoice lama tanpa history → derive otomatis saat scan pertama → simpan ke history</li>
                        <li><strong>Webhook + polling</strong> — webhook untuk real-time (instant <2 detik), polling 5 menit untuk fallback</li>
                        <li><strong>Idempotency</strong> — <code>gateway_transaction_id</code> dicek lintas DB; duplicate diabaikan (200 OK)</li>
                        <li><strong>Notes detail</strong> — pembayaran simpan: channel (QRIS/VA), payer name, bank issuer, full DOKU response</li>
                        <li><strong>Expiry configurable</strong> — <code>doku_payment_expiry_minutes</code> di Setting (default 60, min 5, max 10080 menit)</li>
                    </ul>
                </div>
            </section>

            {{-- ═══════════════ 11. TIKET ═══════════════ --}}
            <section id="sec-ticket" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#fee2e2;color:#991b1b">11</span> Lifecycle Tiket (Pemasangan &amp; Gangguan)</h2>

                <div class="mermaid">
flowchart TB
    SRC{"Sumber tiket?"}
    IR["InstallationRequest"]
    MAN1["Admin create ticket langsung"]
    CMP["Customer portal komplain — auto-create"]
    ADMIN["Admin proses jadi ProspectCustomer"]
    TI["Ticket type=pemasangan + prospect_id"]
    TG["Ticket type=gangguan"]
    ASSIGN["Assign teknisi<br/>Ticket::syncTechnicians (pivot ke DB sesuai parent)"]
    NOTIF["Notif WA + in-app ke teknisi"]
    WORK["Teknisi kerjakan"]
    W1["Update progress"]
    W2["Upload foto modem/ODP/speedtest"]
    W3["Input barang dipakai"]
    W4{"Type?"}
    ACT["Aktivasi: push PPPoE/Static ke Mikrotik<br/>register ONU di OLT<br/>convertToCustomer + invoice pemasangan"]
    FIX["Set jenis perbaikan + ganti perangkat jika perlu"]
    CLOSE["Tutup tiket"]
    RPT["Tiket Selesai muncul di Laporan"]

    SRC -->|form landing| IR
    SRC -->|admin create| MAN1
    SRC -->|portal pelanggan| CMP
    IR --> ADMIN --> TI
    MAN1 --> TG
    CMP --> TG
    TI --> ASSIGN
    TG --> ASSIGN
    ASSIGN --> NOTIF --> WORK
    WORK --> W1
    WORK --> W2
    WORK --> W3
    WORK --> W4
    W4 -->|pemasangan| ACT
    W4 -->|gangguan| FIX
    ACT --> CLOSE
    FIX --> CLOSE
    CLOSE --> RPT

    style ASSIGN fill:#a78bfa,color:#fff
    style ACT fill:#34d399,color:#fff
    style CLOSE fill:#fef3c7
                </div>
                <div class="narration mt-4">
                    <strong>Tiket number unik lintas DB</strong> — generator ambil sequence tertinggi dari kedua DB lalu +1. Pivot <code>ticket_technicians</code> ditulis ke DB yang sama dengan Ticket parent (override <code>belongsToMany</code> di model). Aktivasi pelanggan baru: prospect → customer, push config ke Mikrotik &amp; OLT, otomatis bikin invoice pemasangan dengan due_at jam-based (default 3 jam).
                </div>
            </section>

            {{-- ═══════════════ 12. ISOLIR ═══════════════ --}}
            <section id="sec-isolir" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#ffe4e6;color:#9f1239">12</span> Jatuh Tempo &amp; Isolir Otomatis</h2>

                <div class="mermaid">
flowchart TB
    CRON["Cron schedule:run tiap menit"]
    SC1["Mark overdue — every 30s"]
    DUE{"Lewat invoice_due_days?"}
    SETOVR["status = overdue"]
    SKIP["skip"]
    SC2["Auto-suspend — setelah auto_suspend_days lagi"]
    ISO["Eksekusi isolir"]
    ISO1["Push profile ISOLIR ke Mikrotik"]
    ISO2["Customer.service_status = isolir"]
    ISO3["Halaman isolir publik tampil saat browsing"]
    NEWCUST["Cek invoice pemasangan baru — schedule per jam"]
    NCDUE{"Lewat due_at jam?"}
    SC3["Reminder WA H-3 — dailyAt 09:00"]
    WA1["Kirim WA pengingat"]
    SC4["Reminder WA overdue — dailyAt 10:00"]
    WA2["Kirim WA tagihan jatuh tempo"]
    SC5["FCM unpaid — dailyAt 08:00"]
    PAID["Customer bayar"]
    RECOVER["reactivateCleared"]
    UNISO["Push profile normal ke Mikrotik"]
    ACT["Customer aktif lagi"]

    CRON --> SC1
    SC1 --> DUE
    DUE -- ya --> SETOVR
    DUE -- tidak --> SKIP
    SETOVR --> SC2 --> ISO
    ISO --> ISO1
    ISO --> ISO2
    ISO --> ISO3
    SC2 --> NEWCUST --> NCDUE
    NCDUE -- ya --> ISO
    CRON --> SC3 --> WA1
    CRON --> SC4 --> WA2
    CRON --> SC5
    PAID --> RECOVER --> UNISO --> ACT

    style ISO fill:#ef4444,color:#fff
    style ACT fill:#34d399,color:#fff
                </div>
                <div class="narration mt-4">
                    <strong>Semua interval &amp; jam isolir/reminder bisa dikonfigurasi</strong> di halaman <code>Pengaturan → Schedule</code>. Push ke Mikrotik dilakukan oleh <code>MikrotikService</code> dengan PPPoE profile ISOLIR (auto-redirect ke halaman pemberitahuan). Saat pelanggan bayar, system otomatis kembalikan profile normal dan customer aktif kembali tanpa intervensi manual.
                </div>
            </section>

            {{-- ═══════════════ 13. INVENTORY MIRROR ═══════════════ --}}
            <section id="sec-inventory" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#fef3c7;color:#713f12">13</span> Inventory Mirror — Sinkron Otomatis</h2>

                <div class="mermaid">
flowchart LR
    USER["Admin/Gudang/Teknisi — portal A atau B"]
    CRUD["Create/Update/Delete Eloquent inventory model"]
    PIN["Model pinned connection=mysql"]
    WRITE["Tulis ke DB A canonical"]
    OBSV["InventoryMirrorObserver fires"]
    COPY["updateOrInsert ke DB B<br/>atau hapus row di DB B"]
    SYNC[("DB B mirror — selalu identik dengan A")]
    CMD["php artisan app:mirror-inventory-to-b"]
    FK["FK constraints DB B<br/>invoice_items.inventory_item_id dll tetap valid"]

    USER --> CRUD --> PIN --> WRITE --> OBSV --> COPY --> SYNC
    CMD -.->|"backfill manual"| SYNC
    SYNC --> FK

    style PIN fill:#fde68a
    style OBSV fill:#34d399,color:#fff
    style FK fill:#dbeafe
                </div>
                <div class="narration mt-4">
                    <strong>7 tabel inventory dipinned ke mysql</strong>: <code>inventory_categories, inventory_units, inventory_items, inventory_transactions, item_requests, item_request_items, user_item_holdings</code>. Observer mirror tiap save/delete ke DB B sehingga FK di DB B selalu puas. Untuk validasi <code>exists</code>: pakai prefix <code>exists:mysql.&lt;table&gt;,&lt;col&gt;</code> agar selalu cek DB A.
                </div>
            </section>

            {{-- ═══════════════ 14. MIKROTIK & OLT ═══════════════ --}}
            <section id="sec-mikrotik" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#d1fae5;color:#065f46">14</span> Mikrotik &amp; OLT Provisioning</h2>

                <div class="mermaid">
flowchart TB
    A["Aktivasi pelanggan baru / Update Mikrotik"]
    TYPE{"Connection type?"}
    P["Mikrotik addPPPoEUser + Profile PPPoE"]
    Q["Mikrotik upsertSimpleQueue — IP + limit dari paket"]
    OLT{"OLT info diisi?"}
    OREG["OltService::registerOnt via telnet/ssh<br/>+ gemport, tcont, service-port, vlan"]
    OOK["ONU terdaftar"]
    POOL{"Reseller mode?"}
    RP["Sync ke Mikrotik reseller<br/>autoSyncProfileToReseller + autoSyncPoolToReseller"]
    AM["Mikrotik admin / multiple"]
    M["Monitoring PPPoE"]
    ACTIVE["Active sessions, IP, traffic"]
    ONU["ONU power, signal RX"]

    A --> TYPE
    TYPE -->|PPPoE| P
    TYPE -->|Static| Q
    A --> OLT
    OLT -- ya --> OREG --> OOK
    P --> POOL
    POOL -->|reseller| RP
    POOL -->|admin| AM
    M --> ACTIVE
    M --> ONU

    style A fill:#d1fae5
    style P fill:#dbeafe
                </div>
                <div class="narration mt-4">
                    <strong>Provisioning otomatis</strong> berjalan saat tiket pemasangan diaktifkan. Service <code>MikrotikService</code> dan <code>OltService</code> connect via API/telnet ke device. Untuk reseller, ada sync push: setiap kali admin update profile PPPoE atau IP Pool reseller, otomatis di-push ke Mikrotik milik reseller tersebut.
                </div>
            </section>

            {{-- ═══════════════ 15. DOKU MULTI-COMPANY ═══════════════ --}}
            <section id="sec-doku" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#ede9fe;color:#5b21b6">15</span> Webhook DOKU Multi-Company &amp; Recovery</h2>

                <p class="text-sm text-gray-600 mb-4">DOKU integration mendukung 2 perusahaan dengan credential terpisah. Webhook tunggal di <code>/webhook/doku</code> handle keduanya via signature matching.</p>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">15.1 Webhook Inbound (Real-time Path)</h3>
                <div class="mermaid">
sequenceDiagram
    autonumber
    participant C as Customer
    participant DA as DOKU CoA
    participant DB as DOKU CoB
    participant W as Webhook
    participant CA as Cache
    participant LA as DB mysql A
    participant LB as DB mysql_b B
    participant WA as WhatsApp

    Note over DA,DB: 2 akun DOKU terpisah credential beda
    C->>DA: Bayar invoice Co A
    DA->>W: POST signature plus payload
    W->>W: 1 Match Client Id ke credential A atau B
    W->>W: 2 Validasi timestamp 10 menit
    W->>W: 3 Verify HMAC SHA256
    W->>CA: Cache put last received
    W->>LA: findInvoice scan mysql plus mysql_b
    LA-->>W: Invoice Co A ditemukan
    W->>W: switchDefaultConnection mysql
    W->>LA: lockForUpdate cek txn id duplikat
    alt Bukan duplikat dan belum paid
        W->>LA: InvoiceService pay plus extract channel payer bank
        W->>WA: Kirim WA bukti bayar
        W-->>DA: 200 OK
    else Duplikat atau sudah paid
        W-->>DA: 200 ignored
    end

    Note over C,DB: Customer Perusahaan B
    C->>DB: Bayar invoice Co B
    DB->>W: POST Client Id beda
    W->>W: Match company B
    W->>LB: findInvoice di mysql_b
    W->>W: switchDefaultConnection mysql_b
    W->>LB: InvoiceService pay di mysql_b
                </div>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">15.2 Polling Fallback Kalau Webhook Gagal</h3>
                <div class="mermaid">
flowchart TB
    CRON["Cron schedule run per menit"]
    SCHED["doku auto sync status everyFiveMinutes plus withoutOverlapping"]
    SA["Switch ke mysql A load credential doku"]
    SB["Switch ke mysql_b B load credential doku _b fallback ke A"]
    Q["Query invoice unpaid where gateway_order_id not null"]
    E["Per invoice checkStatus"]
    BLD["buildOrderIdCandidates baca history"]
    Q2["Untuk setiap variant order_id"]
    API["GET orders v1 status plus HMAC plus delay 150ms plus retry 429 max 2x"]
    OK{"transaction status SUCCESS?"}
    PAYY["InvoiceService pay plus update gateway_order_id plus kirim WA"]
    NXT["Variant berikutnya"]

    CRON --> SCHED
    SCHED --> SA
    SCHED --> SB
    SA --> Q
    SB --> Q
    Q --> E
    E --> BLD
    BLD --> Q2
    Q2 --> API
    API --> OK
    OK -->|ya| PAYY
    OK -->|tidak| NXT
    NXT --> Q2

    style CRON fill:#1e40af,color:#fff
    style PAYY fill:#34d399,color:#fff
                </div>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">15.3 Webhook Health dan Monitoring</h3>
                <div class="mermaid">
flowchart LR
    ADMIN["Admin"]
    HEALTH["DokuController health no auth public"]
    RESP["JSON response webhook url, company A, company B, last received, tips"]
    DOKU_DASH["Dashboard DOKU Settings Notification URL"]
    URL["Register webhook URL"]
    CACHE["Cache put doku_webhook_last_received"]
    DIAG["php artisan doku webhook diagnose"]
    DCMD["Print credential status plus webhook URL plus last received plus reachable check"]

    ADMIN -->|GET /webhook/doku/health| HEALTH
    HEALTH --> RESP
    DOKU_DASH -->|register| URL
    URL --> CACHE
    CACHE -.->|tampil di| HEALTH
    DIAG --> DCMD

    style HEALTH fill:#fde68a
                </div>

                <h3 class="text-base font-semibold text-gray-700 mt-6 mb-2">15.4 Anti-Spam dan Performance Strategy</h3>
                <div class="mermaid">
flowchart TB
    SUB["Sumber traffic ke DOKU API"]
    P1["Scheduler polling tiap 5 menit"]
    P2["Customer Cek Pembayaran button"]
    P3["Manual CLI commands"]
    P4["Frontend AJAX polling chat UI"]
    T1["Delay 150ms antar call max 6 req per detik"]
    T2["Retry on HTTP 429 max 2x jeda 1s lalu 2s"]
    T3["Cache rooms 25s, messages 8s share antar admin"]
    T4["Skip in-flight duplicate JS guard"]
    T5["Pause polling saat tab hidden Page Visibility API"]
    DOKU["DOKU API"]
    RESULT["Response"]
    BACKOFF["Backoff 1s atau 2s retry"]

    SUB --> P1
    SUB --> P2
    SUB --> P3
    SUB --> P4
    P1 --> T1
    P2 --> T1
    P3 --> T1
    P4 --> T1
    T1 --> T2
    T2 --> T3
    T3 --> T4
    T4 --> T5
    T5 --> DOKU
    DOKU -->|200 OK| RESULT
    DOKU -->|429 Rate Limit| BACKOFF
    BACKOFF --> DOKU

    style DOKU fill:#ddd6fe
                </div>

                <div class="narration mt-4">
                    <strong>DOKU Multi-Company:</strong> 1 webhook URL, signature matching identify company via Client-Id header. Setting credential per-company:
                    <ul class="list-disc list-inside mt-2 space-y-1 text-xs">
                        <li>Company A: <code>doku_client_id</code>, <code>doku_secret_key</code>, <code>doku_mode</code></li>
                        <li>Company B: <code>doku_client_id_b</code>, <code>doku_secret_key_b</code>, <code>doku_mode_b</code> (fallback ke A kalau B kosong)</li>
                    </ul>

                    <strong class="mt-3 inline-block">Security berlapis:</strong>
                    <ul class="list-disc list-inside mt-2 space-y-1 text-xs">
                        <li><strong>Fail-closed</strong> kalau secret kosong</li>
                        <li><strong>Anti-replay</strong> via Request-Timestamp window ±10 menit</li>
                        <li><strong>HMAC SHA-256</strong> verification dengan <code>hash_equals</code> (constant-time, cegah timing attack)</li>
                        <li><strong>Idempotency</strong> via <code>gateway_transaction_id</code> dicek lintas DB</li>
                        <li><strong>DB lock</strong> (<code>lockForUpdate</code>) untuk thread-safety</li>
                        <li><strong>Always 200 OK</strong> ke DOKU (kecuali invalid signature → 401) supaya tidak retry storm</li>
                    </ul>

                    <strong class="mt-3 inline-block">Recovery layers:</strong>
                    <ol class="list-decimal list-inside mt-2 space-y-1 text-xs">
                        <li>Primary: <strong>Webhook</strong> instant push (target &lt; 2 detik)</li>
                        <li>Secondary: <strong>Polling</strong> setiap 5 menit (kalau webhook gagal)</li>
                        <li>Tertiary: <strong>Manual sync</strong> via <code>php artisan doku:sync-all</code></li>
                        <li>Diagnostic: <strong>Per-invoice check</strong> via <code>php artisan doku:check-invoice INV-XXX</code></li>
                    </ol>
                </div>
            </section>

            {{-- ═══════════════ 16. SCHEDULER ═══════════════ --}}
            <section id="sec-schedule" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#dbeafe;color:#1e40af">16</span> Scheduler (Cron)</h2>

                <div class="mermaid">
graph LR
    CRON["Cron — php artisan schedule:run tiap menit"]
    S["routes/console.php"]
    T1["auto-generate-invoices — monthlyOn 28 07:00"]
    T2["doku-auto-sync-status — every 30s + throttle"]
    T3["mark-overdue-invoices — every 30s"]
    T4["mark-new-customer-overdue — every 30s"]
    T5["send-wa-reminders — dailyAt 09:00"]
    T6["send-wa-overdue-reminders — dailyAt 10:00"]
    T7["fcm-unpaid-invoice-reminder — dailyAt 08:00"]
    T8["fetch-onu-data — every 5 minutes"]
    T9["process-scheduled-inactive — dailyAt 00:05"]
    T10["process-scheduled-temp-off — dailyAt 00:10"]
    CFG[("settings table")]

    CRON --> S
    S --> T1
    S --> T2
    S --> T3
    S --> T4
    S --> T5
    S --> T6
    S --> T7
    S --> T8
    S --> T9
    S --> T10
    S -.->|"baca setting per tugas"| CFG
    CFG -.->|"toggle, jam, interval"| S

    style CRON fill:#1e40af,color:#fff
    style CFG fill:#fde68a
                </div>
                <div class="narration mt-4">
                    <strong>Halaman Pengaturan → Schedule</strong> mengontrol toggle &amp; jam masing-masing tugas. Cron membaca setting tiap tick (cache 1 jam), perubahan langsung berlaku setelah cache cleared. Untuk sub-menit tasks (DOKU sync, mark overdue), digunakan cache-based throttle agar interval bisa lebih panjang dari 30 detik.
                </div>
            </section>

            {{-- ═══════════════ 17. UPDATE ═══════════════ --}}
            <section id="sec-update" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#e0f2fe;color:#075985">17</span> Auto-Update dari GitHub</h2>

                <div class="mermaid">
flowchart TB
    U["Admin klik Update Aplikasi"]
    CHECK["Cek versi terbaru via GitHub API"]
    CMP{"Versi baru?"}
    NO["Sudah versi terbaru"]
    DL["Download release zip"]
    EXT["Extract ke folder temp"]
    COPY["Copy ke base_path<br/>kecuali .env, storage, vendor"]
    CLEAR["Hapus lock migrated_* + optimize:clear"]
    VER["Tulis version file"]
    NEXT["Request berikutnya — AppServiceProvider::autoMigrate"]
    M1["migrate --database=mysql --force"]
    M2["migrate --database=mysql_b --force"]
    DONE["Aplikasi versi baru live"]

    U --> CHECK --> CMP
    CMP -- tidak --> NO
    CMP -- ya --> DL --> EXT --> COPY --> CLEAR --> VER --> NEXT
    NEXT --> M1
    NEXT --> M2
    M1 --> DONE
    M2 --> DONE

    style U fill:#e0f2fe
    style DONE fill:#34d399,color:#fff
                </div>
                <div class="narration mt-4">
                    <strong>Auto-migrate berjalan di kedua DB</strong> setelah update. Lock file di-hash berdasarkan kumpulan file migration; kalau hash berubah, lock dihapus dan migrate jalan otomatis di request berikutnya. License check fail-closed di production (token GitHub harus punya akses ke repo lisensi <code>rglprnm/billgate</code>), di-bypass otomatis di env=local.
                </div>
            </section>

            {{-- ═══════════════ 18. BACKUP ═══════════════ --}}
            <section id="sec-backup" class="flow-section bg-white rounded-2xl border border-gray-200 shadow-sm p-6">
                <h2 class="text-xl font-bold text-gray-800 mb-2"><span class="badge-tag" style="background:#f3f4f6;color:#374151">18</span> Backup Database</h2>

                <div class="mermaid">
flowchart LR
    B["Halaman Backup Database"]
    WHO{"User role"}
    BOTH["Tampilkan card A + card B"]
    ONLY_A["Card A saja"]
    ONLY_B["Card B saja"]
    DLA["Klik Download A"]
    DLB["Klik Download B"]
    DUMP_A["Stream SQL dump dari mysql<br/>DROP + CREATE + INSERT chunk 100"]
    DUMP_B["Stream SQL dump dari mysql_b"]
    FILE_A["backup_billing_isp_YmdHis.sql"]
    FILE_B["backup_billing_isp_b_YmdHis.sql"]

    B --> WHO
    WHO -->|Developer| BOTH
    WHO -->|Admin A| ONLY_A
    WHO -->|Admin B| ONLY_B
    BOTH --> DLA
    BOTH --> DLB
    ONLY_A --> DLA
    ONLY_B --> DLB
    DLA --> DUMP_A --> FILE_A
    DLB --> DUMP_B --> FILE_B

    style B fill:#f3f4f6
    style DUMP_A fill:#dbeafe
    style DUMP_B fill:#fce7f3
                </div>
                <div class="narration mt-4">
                    <strong>Backup per-perusahaan</strong> — file SQL terpisah untuk masing-masing DB. Stream download, tidak load ke memory. Untuk restore: import file SQL ke MySQL pakai <code>mysql -u user -p &lt; backup_file.sql</code>. Diasumsikan schema sudah ada (migration); kalau full restore, drop database dulu lalu re-create.
                </div>
            </section>

            {{-- Footer note --}}
            <div class="bg-blue-50 border border-blue-200 rounded-2xl p-5 text-sm text-blue-900">
                <p class="font-semibold mb-2"><i class="fas fa-circle-info mr-1.5"></i> Catatan</p>
                <ul class="list-disc list-inside space-y-1 text-blue-800">
                    <li>Diagram dirender real-time oleh <strong>Mermaid.js</strong>. Klik kanan → Simpan halaman, atau gunakan tombol <strong>Cetak</strong> untuk PDF.</li>
                    <li>Setiap diagram interaktif: scroll horizontal pada layar kecil, hover untuk highlight node.</li>
                    <li>Sumber data: kode aplikasi terbaru di repository ini. Jika ada perubahan arsitektur, edit <code>resources/views/update/flowchart.blade.php</code>.</li>
                </ul>
            </div>

        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.min.js"></script>
<script>
    mermaid.initialize({
        startOnLoad: false, // Render manual untuk isolasi error per diagram
        theme: 'default',
        securityLevel: 'loose',
        flowchart: { curve: 'basis', padding: 20, useMaxWidth: true, htmlLabels: true },
        sequence:  { useMaxWidth: true },
        themeVariables: {
            primaryColor: '#dbeafe',
            primaryTextColor: '#1e3a8a',
            primaryBorderColor: '#3b82f6',
            lineColor: '#64748b',
            fontFamily: 'Inter, system-ui, sans-serif',
            fontSize: '13px',
        }
    });

    // Render setiap diagram terpisah, tangkap error agar diagram lain tetap render
    document.addEventListener('DOMContentLoaded', async () => {
        const diagrams = document.querySelectorAll('.mermaid');
        for (let i = 0; i < diagrams.length; i++) {
            const el  = diagrams[i];
            const src = el.textContent;
            const id  = 'mmd-' + i;
            try {
                const { svg } = await mermaid.render(id, src);
                el.innerHTML = svg;
            } catch (e) {
                const section = el.closest('section');
                const title   = section?.querySelector('h2')?.textContent ?? 'Unknown';
                const esc = s => String(s).replace(/[<>&]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c]));
                el.innerHTML = `
                    <div style="text-align:left;padding:16px;background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;color:#991b1b">
                        <p style="font-weight:600;margin-bottom:6px">⚠ Render gagal di: ${esc(title)}</p>
                        <p style="font-size:12px;margin-bottom:8px;color:#7f1d1d">${esc(e.message || e)}</p>
                        <details style="font-size:11px;cursor:pointer">
                            <summary>Lihat source diagram</summary>
                            <pre style="margin-top:8px;background:#fff;padding:8px;border-radius:4px;overflow-x:auto;font-size:10px">${esc(src)}</pre>
                        </details>
                    </div>
                `;
                console.warn('[Mermaid render error]', title, e);
            }
        }
    });

    // TOC scroll-spy
    const tocLinks = document.querySelectorAll('.flow-toc-link');
    const sections = document.querySelectorAll('.flow-section');
    const observer = new IntersectionObserver(entries => {
        entries.forEach(e => {
            if (e.isIntersecting) {
                const id = e.target.id;
                tocLinks.forEach(l => l.classList.toggle('active', l.getAttribute('href') === '#' + id));
            }
        });
    }, { rootMargin: '-30% 0px -60% 0px' });
    sections.forEach(s => observer.observe(s));
</script>
@endsection
