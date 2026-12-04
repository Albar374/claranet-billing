{{-- Isi dokumentasi API mitra (dipakai halaman admin & halaman publik). Variabel: $baseUrl. Tanpa data rahasia. --}}
@php
    $pre = 'text-xs bg-gray-900 text-gray-100 rounded-lg p-3 overflow-x-auto';
    $h2 = 'text-lg font-bold text-gray-800 mt-2';
    $card = 'bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3 text-sm text-gray-700';
    $code = 'font-mono text-xs bg-gray-100 rounded px-1';
@endphp
<div class="space-y-5">
    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">1. Ringkasan</h2>
        <p>API ini memberi akses <b>baca-saja</b> ke data pelanggan, tagihan, pembayaran dan tiket, serta pembuatan tiket gangguan. Semua respons berformat JSON (UTF-8). Waktu memakai format ISO-8601 (zona waktu server), tanggal <span class="{{ $code }}">YYYY-MM-DD</span>.</p>
        <p>Base URL: <span class="{{ $code }}">{{ $baseUrl }}</span></p>
        <p>Data yang terlihat hanya milik perusahaan yang menerbitkan kunci API Anda.</p>
    </div>

    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">2. Autentikasi</h2>
        <p>Kirim kunci API di setiap permintaan pada header <span class="{{ $code }}">Authorization</span>:</p>
<pre class="{{ $pre }}">@verbatim
GET /api/partner/v1/customers HTTP/1.1
Authorization: Bearer mk_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
Accept: application/json
@endverbatim</pre>
        <p>Kunci hanya ditampilkan sekali saat dibuat — simpan di tempat aman (jangan di aplikasi mobile/frontend). Kunci dapat memiliki tanggal kedaluwarsa dan daftar IP yang diizinkan.</p>
        <p><b>Scope</b> menentukan endpoint yang boleh diakses:</p>
        <ul class="list-disc list-inside">
            @foreach(\App\Support\Features\PartnerApi\PartnerApi::SCOPES as $s => $label)
            <li><span class="{{ $code }}">{{ $s }}</span> — {{ $label }}</li>
            @endforeach
        </ul>
        <p>Tanpa scope <span class="{{ $code }}">nominal.read</span>, field nominal (harga paket, total/terbayar tagihan, jumlah pembayaran) tidak disertakan.</p>
    </div>

    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">3. Batas permintaan &amp; kode galat</h2>
        <p>Setiap kunci memiliki batas permintaan per menit. Header respons <span class="{{ $code }}">X-RateLimit-Limit</span> dan <span class="{{ $code }}">X-RateLimit-Remaining</span> menunjukkan sisa kuota; bila terlampaui server menjawab <b>429</b> dengan header <span class="{{ $code }}">Retry-After</span> (detik).</p>
        <table class="w-full text-xs">
            <tbody class="divide-y divide-gray-100">
                <tr><td class="py-1 font-mono">200 / 201</td><td>Berhasil</td></tr>
                <tr><td class="py-1 font-mono">401</td><td>Kunci tidak ada, salah, nonaktif, atau kedaluwarsa</td></tr>
                <tr><td class="py-1 font-mono">403</td><td>Scope tidak cukup atau IP tidak diizinkan</td></tr>
                <tr><td class="py-1 font-mono">404</td><td>Data tidak ditemukan</td></tr>
                <tr><td class="py-1 font-mono">422</td><td>Parameter/isi tidak valid (lihat <span class="{{ $code }}">errors</span>)</td></tr>
                <tr><td class="py-1 font-mono">429</td><td>Batas permintaan terlampaui</td></tr>
                <tr><td class="py-1 font-mono">503</td><td>API sedang dinonaktifkan oleh penyedia</td></tr>
            </tbody>
        </table>
<pre class="{{ $pre }}">@verbatim
{ "success": false, "message": "Kunci API tidak memiliki scope 'invoices.read'." }
@endverbatim</pre>
    </div>

    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">4. Endpoint</h2>
        <p>Endpoint daftar mendukung <span class="{{ $code }}">page</span>, <span class="{{ $code }}">per_page</span> (1–100, default 25), <span class="{{ $code }}">order</span> (<span class="{{ $code }}">desc</span> default / <span class="{{ $code }}">asc</span>, berdasarkan id) dan <span class="{{ $code }}">updated_since</span> (tanggal/waktu, untuk sinkronisasi bertahap).</p>
        <table class="w-full text-xs">
            <thead class="text-gray-500"><tr><th class="text-left py-1">Metode &amp; Path</th><th class="text-left">Scope</th><th class="text-left">Filter tambahan</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                <tr><td class="py-1 font-mono">GET /customers</td><td class="font-mono">customers.read</td><td><span class="font-mono">status, isolated (1/0), search</span> (nama / kode pelanggan)</td></tr>
                <tr><td class="py-1 font-mono">GET /customers/{id}</td><td class="font-mono">customers.read</td><td>—</td></tr>
                <tr><td class="py-1 font-mono">GET /invoices</td><td class="font-mono">invoices.read</td><td class="font-mono">status, customer_id, period (YYYY-MM)</td></tr>
                <tr><td class="py-1 font-mono">GET /invoices/{id}</td><td class="font-mono">invoices.read</td><td>—</td></tr>
                <tr><td class="py-1 font-mono">GET /payments</td><td class="font-mono">payments.read</td><td class="font-mono">customer_id, invoice_id, from, to (tanggal bayar)</td></tr>
                <tr><td class="py-1 font-mono">GET /payments/{id}</td><td class="font-mono">payments.read</td><td>—</td></tr>
                <tr><td class="py-1 font-mono">GET /tickets</td><td class="font-mono">tickets.read</td><td class="font-mono">status, type, customer_id</td></tr>
                <tr><td class="py-1 font-mono">GET /tickets/{id}</td><td class="font-mono">tickets.read</td><td>—</td></tr>
                <tr><td class="py-1 font-mono">POST /tickets</td><td class="font-mono">tickets.create</td><td>lihat di bawah</td></tr>
            </tbody>
        </table>
        <p class="font-semibold">Contoh respons daftar</p>
<pre class="{{ $pre }}">@verbatim
{
  "success": true,
  "data": [
    {
      "id": 812, "customer_code": "PLG0812", "name": "Budi Santoso",
      "email": null, "phone": "6281234567890",
      "address": "Jl. Melati 5", "installation_address": "Jl. Melati 5",
      "latitude": -7.25, "longitude": 112.75,
      "status": "active", "service_status": "aktif", "isolated": false,
      "package": { "id": 3, "name": "Home 20 Mbps", "price": 200000 },
      "zone": { "id": 2, "name": "Zona Utara" }, "reseller_id": null,
      "billing_date": 5, "join_date": "2026-01-10",
      "created_at": "2026-01-10T09:00:00+07:00", "updated_at": "2026-11-30T10:12:00+07:00"
    }
  ],
  "meta": { "current_page": 1, "per_page": 25, "total": 1, "last_page": 1 }
}
@endverbatim</pre>
        <p class="font-semibold">Tagihan</p>
        <p>Field: <span class="font-mono text-xs">id, invoice_number, customer_id, period_start, period_end, invoice_date, due_date, status (unpaid/partial/paid/overdue/cancelled), payment_method, paid_at, created_at, updated_at</span>; dengan <span class="{{ $code }}">nominal.read</span>: <span class="font-mono text-xs">subtotal, tax_amount, discount_amount, admin_fee, total_amount, paid_amount</span>.</p>
        <p class="font-semibold">Pembayaran</p>
        <p>Field: <span class="font-mono text-xs">id, payment_number, invoice_id, customer_id, method, gateway, paid_at, created_at</span>; dengan <span class="{{ $code }}">nominal.read</span>: <span class="font-mono text-xs">amount</span>.</p>
        <p class="font-semibold">Tiket</p>
        <p>Field: <span class="font-mono text-xs">id, ticket_number, type, customer_id, complaint_type_id, title, description, priority, status (open/in_progress/resolved/closed), resolved_at, closed_at, created_at, updated_at</span>.</p>
        <p class="font-semibold">Membuat tiket gangguan — <span class="font-mono">POST /tickets</span></p>
<pre class="{{ $pre }}">@verbatim
POST /api/partner/v1/tickets
Authorization: Bearer mk_...
Content-Type: application/json

{
  "customer_code": "PLG0812",        // atau "customer_id": 812
  "title": "Internet mati sejak pagi",
  "description": "Lampu LOS merah",  // opsional
  "priority": "high",                // opsional: low | medium | high | critical
  "complaint_type_id": 4             // opsional
}

HTTP/1.1 201 Created
{ "success": true, "message": "Tiket berhasil dibuat.", "data": { "id": 991, "ticket_number": "TKT-20261204-0007", ... } }
@endverbatim</pre>
    </div>

    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">5. Webhook</h2>
        <p>Penyedia dapat mendaftarkan URL Anda untuk menerima event berikut (HTTP <b>POST</b>, JSON):</p>
        <ul class="list-disc list-inside">
            @foreach(\App\Support\Features\PartnerApi\PartnerApi::EVENTS as $ev => $label)
            <li><span class="{{ $code }}">{{ $ev }}</span> — {{ $label }}</li>
            @endforeach
            <li><span class="{{ $code }}">ping</span> — tes dari tombol "Kirim Tes"</li>
        </ul>
<pre class="{{ $pre }}">@verbatim
POST https://mitra.example.com/webhook
Content-Type: application/json
X-Partner-Event: invoice.paid
X-Partner-Event-Id: 5b0f3c1e-8a1d-4c55-9c39-2f0b7d1a9e42
X-Partner-Delivery: 1234
X-Partner-Signature: t=1764826800,v1=8f2c...e91a

{
  "id": "5b0f3c1e-8a1d-4c55-9c39-2f0b7d1a9e42",
  "event": "invoice.paid",
  "created_at": "2026-12-04T10:20:00+07:00",
  "company": "a",
  "data": {
    "invoice": { "id": 5521, "invoice_number": "INV-2612-0042", "customer_id": 812, "status": "paid", "total_amount": 200000, ... },
    "payment": { "id": 7310, "payment_number": "PAY-202612-1234", "amount": 200000, "method": "transfer", ... }
  }
}
@endverbatim</pre>
        <p>Isi <span class="{{ $code }}">data</span>: event <span class="{{ $code }}">invoice.*</span> → <span class="{{ $code }}">invoice</span> (+ <span class="{{ $code }}">payment</span> untuk invoice.paid); <span class="{{ $code }}">customer.*</span> → <span class="{{ $code }}">customer</span>; <span class="{{ $code }}">ticket.*</span> → <span class="{{ $code }}">ticket</span>. Bentuk objek sama dengan respons API (termasuk field nominal).</p>
        <p><b>Balas dengan HTTP 2xx</b> secepatnya (maks. beberapa detik). Selain 2xx/timeout akan dicoba lagi dengan jeda 1, 5, 15, 60, 180, 360 menit, … sampai batas percobaan. Event yang sama bisa terkirim lebih dari sekali — gunakan <span class="{{ $code }}">X-Partner-Event-Id</span> untuk mencegah proses ganda. Pengalihan (redirect 3xx) tidak diikuti.</p>

        <p class="font-semibold">Verifikasi tanda tangan</p>
        <p>Header <span class="{{ $code }}">X-Partner-Signature</span> berisi <span class="{{ $code }}">t</span> (waktu kirim, detik Unix) dan <span class="{{ $code }}">v1</span> = HEX(HMAC-SHA256(secret, <span class="{{ $code }}">t + "." + body mentah</span>)). Hitung ulang dengan secret webhook Anda, bandingkan dengan perbandingan waktu-konstan, dan tolak bila <span class="{{ $code }}">t</span> berselisih lebih dari 5 menit.</p>
        <p class="text-xs text-gray-500">PHP</p>
<pre class="{{ $pre }}">@verbatim
$body = file_get_contents('php://input');
$header = $_SERVER['HTTP_X_PARTNER_SIGNATURE'] ?? '';
parse_str(str_replace(',', '&', $header), $sig);           // ['t' => ..., 'v1' => ...]
$expected = hash_hmac('sha256', $sig['t'] . '.' . $body, $secret);
if (abs(time() - (int) $sig['t']) > 300 || !hash_equals($expected, $sig['v1'] ?? '')) {
    http_response_code(401); exit;
}
$event = json_decode($body, true);
http_response_code(200);
@endverbatim</pre>
        <p class="text-xs text-gray-500">Node.js (Express)</p>
<pre class="{{ $pre }}">@verbatim
const crypto = require('crypto');
app.post('/webhook', express.raw({ type: 'application/json' }), (req, res) => {
  const parts = Object.fromEntries(String(req.get('X-Partner-Signature') || '').split(',').map(p => p.split('=')));
  const expected = crypto.createHmac('sha256', SECRET).update(parts.t + '.' + req.body.toString('utf8')).digest('hex');
  const ok = parts.v1 && parts.v1.length === expected.length &&
             crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(parts.v1)) &&
             Math.abs(Date.now() / 1000 - Number(parts.t)) <= 300;
  if (!ok) return res.sendStatus(401);
  const event = JSON.parse(req.body.toString('utf8'));
  res.sendStatus(200);
});
@endverbatim</pre>
        <p class="text-xs text-gray-500">Python</p>
<pre class="{{ $pre }}">@verbatim
import hmac, hashlib, time
def verify(raw_body: bytes, header: str, secret: str) -> bool:
    parts = dict(p.split('=', 1) for p in header.split(','))
    expected = hmac.new(secret.encode(), (parts['t'] + '.').encode() + raw_body, hashlib.sha256).hexdigest()
    return abs(time.time() - int(parts['t'])) <= 300 and hmac.compare_digest(expected, parts.get('v1', ''))
@endverbatim</pre>
    </div>
</div>
