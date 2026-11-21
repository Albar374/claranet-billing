@extends('layouts.app')
@section('title', 'Payment Gateway')
@section('breadcrumb')
<span class="text-gray-600">Payment Gateway</span>
@endsection

@section('content')
<div class="space-y-6 max-w-3xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Payment Gateway</h1>
        <p class="text-gray-500 text-sm mt-1">Konfigurasi integrasi payment gateway untuk pembayaran online</p>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-check-circle mr-2"></i>{{ session('success') }}
    </div>
    @endif

    <form method="POST" action="{{ route('payment-gateway.update') }}" class="space-y-5">
        @csrf

        {{-- Midtrans --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-blue-100 rounded-lg flex items-center justify-center">
                        <i class="fas fa-credit-card text-blue-600 text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-800">Midtrans</h3>
                        <p class="text-xs text-gray-500">Payment gateway populer di Indonesia</p>
                    </div>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="midtrans_enabled" value="0">
                    <input type="checkbox" name="midtrans_enabled" value="1" id="midtrans_enabled"
                           {{ ($settings['midtrans_enabled']->value ?? '0') == '1' ? 'checked' : '' }}
                           onchange="toggleSection('midtrans-fields', this.checked)"
                           class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                    <span class="text-sm text-gray-700 font-medium">Aktifkan</span>
                </label>
            </div>
            <div id="midtrans-fields" class="{{ ($settings['midtrans_enabled']->value ?? '0') == '1' ? '' : 'hidden' }} p-6 space-y-4">
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Mode</label>
                    <div class="col-span-2">
                        <select name="midtrans_mode" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="sandbox" {{ ($settings['midtrans_mode']->value ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                            <option value="production" {{ ($settings['midtrans_mode']->value ?? '') === 'production' ? 'selected' : '' }}>Production (Live)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Server Key</label>
                    <div class="col-span-2">
                        <input type="text" name="midtrans_server_key"
                               value="{{ $settings['midtrans_server_key']->value ?? '' }}"
                               placeholder="SB-Mid-server-xxxxx / Mid-server-xxxxx"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Client Key</label>
                    <div class="col-span-2">
                        <input type="text" name="midtrans_client_key"
                               value="{{ $settings['midtrans_client_key']->value ?? '' }}"
                               placeholder="SB-Mid-client-xxxxx / Mid-client-xxxxx"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>
        </div>

        {{-- Xendit --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-purple-100 rounded-lg flex items-center justify-center">
                        <i class="fas fa-bolt text-purple-600 text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-800">Xendit</h3>
                        <p class="text-xs text-gray-500">Platform pembayaran digital</p>
                    </div>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="xendit_enabled" value="0">
                    <input type="checkbox" name="xendit_enabled" value="1" id="xendit_enabled"
                           {{ ($settings['xendit_enabled']->value ?? '0') == '1' ? 'checked' : '' }}
                           onchange="toggleSection('xendit-fields', this.checked)"
                           class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                    <span class="text-sm text-gray-700 font-medium">Aktifkan</span>
                </label>
            </div>
            <div id="xendit-fields" class="{{ ($settings['xendit_enabled']->value ?? '0') == '1' ? '' : 'hidden' }} p-6 space-y-4">
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Secret Key</label>
                    <div class="col-span-2">
                        <input type="password" name="xendit_secret_key"
                               value="{{ $settings['xendit_secret_key']->value ?? '' }}"
                               placeholder="xnd_production_xxxxx / xnd_development_xxxxx"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <div>
                        <label class="text-sm font-medium text-gray-700">Webhook Token</label>
                        <p class="text-xs text-gray-500 mt-0.5">Dari dashboard Xendit → Webhook</p>
                    </div>
                    <div class="col-span-2">
                        <input type="password" name="xendit_webhook_token"
                               value="{{ $settings['xendit_webhook_token']->value ?? '' }}"
                               placeholder="Token verifikasi webhook"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </div>
        </div>

        {{-- DOKU --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 bg-green-100 rounded-lg flex items-center justify-center">
                        <i class="fas fa-wallet text-green-600 text-sm"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-800">DOKU</h3>
                        <p class="text-xs text-gray-500">Solusi pembayaran DOKU</p>
                    </div>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="doku_enabled" value="0">
                    <input type="checkbox" name="doku_enabled" value="1" id="doku_enabled"
                           {{ ($settings['doku_enabled']->value ?? '0') == '1' ? 'checked' : '' }}
                           onchange="toggleSection('doku-fields', this.checked)"
                           class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                    <span class="text-sm text-gray-700 font-medium">Aktifkan</span>
                </label>
            </div>
            <div id="doku-fields" class="{{ ($settings['doku_enabled']->value ?? '0') == '1' ? '' : 'hidden' }} p-6 space-y-4">
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Mode</label>
                    <div class="col-span-2">
                        <select name="doku_mode" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="sandbox" {{ ($settings['doku_mode']->value ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                            <option value="production" {{ ($settings['doku_mode']->value ?? '') === 'production' ? 'selected' : '' }}>Production (Live)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Client ID</label>
                    <div class="col-span-2">
                        <input type="text" name="doku_client_id"
                               value="{{ $settings['doku_client_id']->value ?? '' }}"
                               placeholder="Client ID dari DOKU"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Secret Key</label>
                    <div class="col-span-2">
                        <input type="password" name="doku_secret_key"
                               value="{{ $settings['doku_secret_key']->value ?? '' }}"
                               placeholder="Secret key dari DOKU"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Merchant ID <span class="text-xs text-gray-400">(QRIS)</span></label>
                    <div class="col-span-2">
                        <input type="text" name="doku_merchant_id"
                               value="{{ $settings['doku_merchant_id']->value ?? '' }}"
                               placeholder="Mall ID / Merchant ID dari DOKU (untuk QRIS SNAP)"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Terminal ID <span class="text-xs text-gray-400">(QRIS)</span></label>
                    <div class="col-span-2">
                        <input type="text" name="doku_terminal_id"
                               value="{{ $settings['doku_terminal_id']->value ?? '' }}"
                               placeholder="Terminal ID dari DOKU (untuk QRIS SNAP)"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-center">
                    <label class="text-sm font-medium text-gray-700">Masa Berlaku Link <span class="text-xs text-gray-400">(menit)</span></label>
                    <div class="col-span-2">
                        <input type="number" name="doku_payment_expiry_minutes" min="5" max="10080" step="1"
                               value="{{ $settings['doku_payment_expiry_minutes']->value ?? '60' }}"
                               placeholder="60"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <p class="mt-1 text-[11px] text-gray-500">Default: 60 menit. Min 5 menit, max 10080 menit (7 hari). Berlaku untuk link Checkout, VA, dan QRIS DOKU.</p>
                    </div>
                </div>

                {{-- ═══ DOKU Auto-Sync Settings (untuk skala besar / hindari 429) ═══ --}}
                <div class="border-t border-gray-200 pt-4 mt-2">
                    <div class="flex items-center gap-2 mb-3">
                        <div class="w-7 h-7 bg-amber-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-sync-alt text-amber-600 text-xs"></i>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Auto-Sync Status Pembayaran</p>
                            <p class="text-[11px] text-gray-500">Polling backup kalau webhook DOKU gagal. Atur sesuai volume invoice & rate limit DOKU.</p>
                        </div>
                    </div>
                    <div class="space-y-3 bg-amber-50/40 border border-amber-100 rounded-xl p-4">

                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Interval Polling <span class="text-xs text-gray-400">(menit)</span></label>
                            <div class="col-span-2">
                                <input type="number" name="doku_sync_interval_minutes" min="1" max="60" step="1"
                                       value="{{ $settings['doku_sync_interval_minutes']->value ?? '5' }}"
                                       placeholder="5"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <p class="mt-1 text-[11px] text-gray-500">Default 5 menit. Min 1, max 60. Naikkan ke 7-10 menit kalau volume invoice besar (1000+).</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Max Invoice / Cycle</label>
                            <div class="col-span-2">
                                <input type="number" name="doku_sync_limit_per_cycle" min="50" max="1000" step="50"
                                       value="{{ $settings['doku_sync_limit_per_cycle']->value ?? '200' }}"
                                       placeholder="200"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <p class="mt-1 text-[11px] text-gray-500">Default 200. Naikkan jika invoice unpaid simultan > 500 (jadi 400-600). Max 1000.</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Throttle Antar Call <span class="text-xs text-gray-400">(ms)</span></label>
                            <div class="col-span-2">
                                <input type="number" name="doku_sync_throttle_ms" min="50" max="2000" step="50"
                                       value="{{ $settings['doku_sync_throttle_ms']->value ?? '150' }}"
                                       placeholder="150"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <p class="mt-1 text-[11px] text-gray-500">Default 150ms (~6.6 req/sec). Naikkan ke 200-300ms kalau sering HTTP 429. Max 2000ms.</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Window Recovery <span class="text-xs text-gray-400">(hari)</span></label>
                            <div class="col-span-2">
                                <input type="number" name="doku_sync_recovery_days" min="1" max="30" step="1"
                                       value="{{ $settings['doku_sync_recovery_days']->value ?? '7' }}"
                                       placeholder="7"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-amber-500">
                                <p class="mt-1 text-[11px] text-gray-500">Default 7 hari. Scan invoice yang created_at dalam N×2 hari & updated dalam N hari. Min 1, max 30.</p>
                            </div>
                        </div>

                        <div class="text-[11px] text-amber-700 bg-amber-100/60 rounded-lg px-3 py-2 mt-2">
                            <i class="fas fa-info-circle mr-1"></i>
                            <strong>Tips:</strong> Pastikan <strong>webhook DOKU</strong> aktif (cek <code>php artisan doku:webhook-diagnose</code>) — webhook menjadi sumber utama, polling cuma backup. Kalau webhook jalan, interval polling bisa dibuat longgar (10-15 menit).
                        </div>

                    </div>
                </div>

                {{-- ═══ Prevention Double Payment ═══ --}}
                <div class="border-t border-gray-200 pt-4 mt-2">
                    <div class="flex items-center gap-2 mb-3">
                        <div class="w-7 h-7 bg-rose-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-shield-alt text-rose-600 text-xs"></i>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Cegah Double Payment</p>
                            <p class="text-[11px] text-gray-500">Validasi link lama sebelum buat link retry baru. Mencegah customer punya 2+ link aktif sekaligus.</p>
                        </div>
                    </div>
                    <div class="bg-rose-50/40 border border-rose-100 rounded-xl p-4">
                        <div class="grid grid-cols-3 gap-4 items-center">
                            <span class="text-sm font-medium text-gray-700">Status</span>
                            <div class="col-span-2 flex items-center gap-3">
                                @php $prevEnabled = ($settings['doku_prevent_double_link']->value ?? '1') === '1'; @endphp
                                {{-- hidden input HARUS di luar label supaya tidak ganggu toggle --}}
                                <input type="hidden" name="doku_prevent_double_link" value="0">
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox"
                                           id="doku_prevent_double_link_chk"
                                           name="doku_prevent_double_link"
                                           value="1"
                                           class="sr-only peer"
                                           {{ $prevEnabled ? 'checked' : '' }}
                                           onchange="
                                             const t = document.getElementById('doku_prevent_double_link_track');
                                             const l = document.getElementById('doku_prevent_double_link_label');
                                             t.classList.toggle('bg-green-500', this.checked);
                                             t.classList.toggle('bg-red-500', !this.checked);
                                             l.textContent = this.checked ? 'Aktif' : 'Mati';
                                             l.classList.toggle('text-green-700', this.checked);
                                             l.classList.toggle('text-red-700', !this.checked);">
                                    <div id="doku_prevent_double_link_track"
                                         class="w-10 h-5 {{ $prevEnabled ? 'bg-green-500' : 'bg-red-500' }} rounded-full peer-checked:after:translate-x-5 after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all"></div>
                                    <span id="doku_prevent_double_link_label"
                                          class="ml-3 text-sm font-semibold {{ $prevEnabled ? 'text-green-700' : 'text-red-700' }}">{{ $prevEnabled ? 'Aktif' : 'Mati' }}</span>
                                </label>
                            </div>
                        </div>
                        <div class="text-[11px] text-gray-600 bg-white border border-rose-100 rounded-lg px-3 py-2 mt-3 leading-relaxed">
                            <strong class="text-rose-700">Cara kerja saat aktif:</strong>
                            <ul class="list-disc list-inside mt-1 space-y-0.5">
                                <li>Sebelum buat link retry (-R1, -R2, dst), sistem cek status link sebelumnya di DOKU.</li>
                                <li>Kalau link lama <strong>masih aktif</strong> → kembalikan link itu, jangan buat baru.</li>
                                <li>Kalau <strong>sudah dibayar</strong> di DOKU → block buat baru + sync invoice via polling.</li>
                                <li>Kalau <strong>sudah expired/canceled</strong> di DOKU → boleh buat link retry baru.</li>
                            </ul>
                            <p class="mt-2 text-rose-700"><strong>Disarankan: AKTIF.</strong> Matikan hanya kalau ada masalah & perlu emergency override.</p>
                        </div>
                    </div>
                </div>

                {{-- ═══ DOKU Perusahaan B (multi-company) ═══ --}}
                <div class="border-t border-gray-200 pt-4 mt-2">
                    <div class="flex items-center gap-2 mb-3">
                        <div class="w-7 h-7 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-building text-purple-600 text-xs"></i>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-gray-800">DOKU untuk Perusahaan B <span class="text-xs text-gray-400 font-normal">(opsional)</span></p>
                            <p class="text-[11px] text-gray-500">Isi kalau Perusahaan B punya akun DOKU sendiri. Kosongkan untuk pakai credential di atas.</p>
                        </div>
                    </div>
                    <div class="space-y-3 bg-purple-50/40 border border-purple-100 rounded-xl p-4">
                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Mode B</label>
                            <div class="col-span-2">
                                <select name="doku_mode_b" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white">
                                    <option value="" {{ ($settings['doku_mode_b']->value ?? '') === '' ? 'selected' : '' }}>— Ikuti Perusahaan A —</option>
                                    <option value="sandbox" {{ ($settings['doku_mode_b']->value ?? '') === 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                                    <option value="production" {{ ($settings['doku_mode_b']->value ?? '') === 'production' ? 'selected' : '' }}>Production (Live)</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Client ID B</label>
                            <div class="col-span-2">
                                <input type="text" name="doku_client_id_b"
                                       value="{{ $settings['doku_client_id_b']->value ?? '' }}"
                                       placeholder="Client ID DOKU Perusahaan B"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Secret Key B</label>
                            <div class="col-span-2">
                                <input type="password" name="doku_secret_key_b"
                                       value="{{ $settings['doku_secret_key_b']->value ?? '' }}"
                                       placeholder="Secret key DOKU Perusahaan B"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Merchant ID B</label>
                            <div class="col-span-2">
                                <input type="text" name="doku_merchant_id_b"
                                       value="{{ $settings['doku_merchant_id_b']->value ?? '' }}"
                                       placeholder="Merchant ID DOKU Perusahaan B (QRIS)"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-4 items-center">
                            <label class="text-sm font-medium text-gray-700">Terminal ID B</label>
                            <div class="col-span-2">
                                <input type="text" name="doku_terminal_id_b"
                                       value="{{ $settings['doku_terminal_id_b']->value ?? '' }}"
                                       placeholder="Terminal ID DOKU Perusahaan B (QRIS)"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- FCM Push Notification --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
                <div class="w-9 h-9 bg-orange-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-bell text-orange-600 text-sm"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Firebase Cloud Messaging (FCM)</h3>
                    <p class="text-xs text-gray-500">Push notification ke aplikasi pelanggan Android — menggunakan FCM HTTP v1 API</p>
                </div>
            </div>
            <div class="px-6 py-5 space-y-4">
                <div class="bg-blue-50 border border-blue-200 rounded-lg px-4 py-3 text-xs text-blue-700 space-y-1">
                    <p><strong>Cara mendapatkan Service Account JSON:</strong></p>
                    <ol class="list-decimal list-inside space-y-1 ml-1">
                        <li>Buka <strong>Firebase Console → Project Settings → Service accounts</strong></li>
                        <li>Klik <strong>"Generate new private key"</strong></li>
                        <li>Download file <code>.json</code> yang dihasilkan</li>
                        <li>Buka file tersebut dengan teks editor, lalu <strong>copy seluruh isinya</strong> ke kolom di bawah</li>
                    </ol>
                </div>

                @php $fcmJson = $settings['fcm_service_account_json']->value ?? ''; @endphp
                @if($fcmJson)
                @php
                    $decoded = json_decode($fcmJson, true);
                    $fcmEmail = $decoded['client_email'] ?? null;
                    $fcmProject = $decoded['project_id'] ?? null;
                @endphp
                <div class="flex items-center gap-2 bg-green-50 border border-green-200 rounded-lg px-4 py-3 text-xs text-green-700">
                    <i class="fas fa-check-circle text-green-500"></i>
                    <span>Service account aktif:
                        @if($fcmProject) <strong>{{ $fcmProject }}</strong> @endif
                        @if($fcmEmail) &bull; {{ $fcmEmail }} @endif
                    </span>
                </div>
                @endif

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Service Account JSON</label>
                    <textarea name="fcm_service_account_json" rows="8"
                              placeholder='{ "type": "service_account", "project_id": "...", "private_key": "...", ... }'
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 resize-y">{{ $fcmJson }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">Kosongkan untuk menonaktifkan push notification. Isi JSON langsung dari file yang didownload dari Firebase.</p>
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save"></i> Simpan Pengaturan
            </button>
        </div>
    </form>
</div>

<script>
function toggleSection(id, show) {
    document.getElementById(id).classList.toggle('hidden', !show);
}
</script>
@endsection
