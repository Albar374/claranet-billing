# WhatsApp Gateway (Baileys lokal)

Gateway WhatsApp berbasis **Baileys** (Node.js) yang berjalan sebagai container `wa-gateway`.
Di aplikasi muncul sebagai provider WA **"Lokal"** (selain Qiscus).

## Aktivasi

Aktif default via `COMPOSE_PROFILES=radius,wa` di `.env`. Pastikan kunci diisi:

```
WA_GATEWAY_URL=http://wa-gateway:3001
WA_GATEWAY_KEY=<string-acak>
```

> **`WA_GATEWAY_KEY` dipakai DUA sisi** dan harus **identik**:
> - container gateway → sebagai `API_KEY`
> - billing → untuk mengirim request **dan** memvalidasi webhook inbound (`x-api-key`)
>
> Jangan pakai placeholder lama `billing-wa-secret-2024` — gateway menolak start bila kunci
> kosong/placeholder.

```bash
docker compose up -d --build
docker compose logs -f wa-gateway
```

## Cara kerja

- Image `skynet-wa-gateway` dari `billing/wa-gateway/` (Node 20, `PORT=3001`,
  `SESSION_PATH=/app/data/sessions`). Sesi WA disimpan di volume `wa_sessions` (persisten).
- Port `3001` **tidak dipublish** ke host — QR dipindai lewat menu **WhatsApp** di aplikasi
  (aplikasi yang fetch `/api/qr`).
- Webhook pesan masuk dikirim gateway ke `http://web/webhook/wa-inbound` (env `LARAVEL_URL=http://web`).

## Konfigurasi di aplikasi

Billing meresolusi gateway dari **dua tempat** — set **keduanya**:

1. **Env** → `config('services.wa_gateway.url')` & `...key` (dari `WA_GATEWAY_URL`/`WA_GATEWAY_KEY`).
2. **Setting** (menu Pengaturan) → `wa_gateway_url`, `wa_gateway_key`, dan `whatsapp_enabled=1`.

## Menghubungkan nomor WhatsApp (scan QR)

1. Pastikan container `wa-gateway` jalan (`docker compose ps`).
2. Buka aplikasi → menu **WhatsApp**.
3. Tampil QR → scan dari HP (WhatsApp → Perangkat Tertaut → Tautkan perangkat).
4. Status berubah menjadi tersambung; sesi tersimpan di volume (tak perlu scan ulang saat restart).

## Endpoint server gateway

Autentikasi via header `x-api-key` atau query `?api_key=`:

| Endpoint              | Auth | Fungsi                         |
|-----------------------|------|--------------------------------|
| `GET /status`         | —    | health check publik            |
| `GET /api/status`     | ✓    | status koneksi sesi            |
| `GET /api/qr`         | ✓    | QR untuk pairing               |
| `POST /api/send`      | ✓    | kirim pesan teks               |
| `POST /api/send-media`| ✓    | kirim media                    |
| `POST /api/send-bulk` | ✓    | kirim massal                   |
| `/sessions*`          | ✓    | manajemen sesi                 |

## Uji cepat

```bash
# health (publik)
docker compose exec wa-gateway sh -lc 'wget -qO- http://localhost:3001/status'
# → {"status":"ok"}

# status sesi (butuh kunci)
docker compose exec wa-gateway sh -lc 'wget -qO- --header="x-api-key: '"$WA_GATEWAY_KEY"'" http://localhost:3001/api/status'
```

## Troubleshooting

| Gejala | Solusi |
|--------|--------|
| Container exit saat start | `WA_GATEWAY_KEY` kosong / masih placeholder → isi string acak |
| Request dari app `401` | kunci di env ≠ kunci di Setting, atau salah di salah satu sisi |
| QR tidak muncul | cek log `wa-gateway`; pastikan menu WhatsApp bisa mencapai `http://wa-gateway:3001` |
| Pesan masuk tak tercatat | cek webhook `http://web/webhook/wa-inbound` & `x-api-key` cocok |
| Perlu re-login WA | hapus isi volume `wa_sessions` lalu scan QR lagi |
