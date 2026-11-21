# Terminal SSH MikroTik (xterm.js + WebSocket) — Deployment

Fitur ini menjalankan **terminal SSH interaktif penuh** di browser, dengan stack:

- **xterm.js** (frontend) — emulator terminal di browser
- **Workerman 5** (backend) — WebSocket daemon PHP
- **phpseclib3** (backend) — klien SSH untuk MikroTik

Klien (browser) konek via WebSocket → daemon → SSH ke MikroTik → output dipantulkan balik via WebSocket.

---

## 1. Aktifkan SSH di MikroTik

Di tiap router yang ingin dibuka terminalnya:

```
/ip service set ssh disabled=no port=22
/ip service set ssh address=<IP_SERVER_BILLING>/32
```

(`address=...` membatasi SSH hanya bisa dari IP server billing — sangat dianjurkan.)

User SSH = user yang sama dengan API. Pastikan user MikroTik punya hak `ssh`:

```
/user group set <grup-billing> policy=ssh,read,write,policy,test,api,...
```

Set kolom **Port SSH** pada form perangkat MikroTik di portal (default 22).

---

## 2. Jalankan daemon WebSocket

### Manual (dev):

```bash
php artisan mikrotik:ws-server --host=0.0.0.0 --port=8090 --workers=2
```

### Supervisor (produksi):

`/etc/supervisor/conf.d/mikrotik-ws.conf`:

```ini
[program:mikrotik-ws]
process_name=%(program_name)s
command=php /var/www/billing/artisan mikrotik:ws-server --host=127.0.0.1 --port=8090 --workers=2
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/log/supervisor/mikrotik-ws.log
stopwaitsecs=5
```

Aktifkan:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start mikrotik-ws
sudo supervisorctl status mikrotik-ws
```

---

## 3. Reverse-proxy WebSocket via Nginx (HTTPS)

Bind daemon ke `127.0.0.1:8090`, ekspos via Nginx pada `wss://mypandawa.pgt.net.id/mt-term` agar:

- Browser di HTTPS bisa konek (browser blok `ws://` dari halaman `https://`).
- Token Laravel + sesi cookie tetap di domain yang sama.

Tambahkan ke server block existing:

```nginx
location /mt-term {
    proxy_pass http://127.0.0.1:8090/;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_read_timeout  3600s;
    proxy_send_timeout  3600s;
}
```

Reload:

```bash
sudo nginx -t && sudo nginx -s reload
```

---

## 4. Set env Laravel

Tambah ke `.env`:

```
MIKROTIK_TERM_WS_URL=wss://mypandawa.pgt.net.id/mt-term
```

Tanpa env ini, Laravel akan otomatis tebak `ws(s)://{host}:8090` (cocok untuk dev/lokal).

```bash
php artisan config:clear
```

---

## 5. Cara pakai

1. Buka **Sidebar → Router** → klik perangkat.
2. Tombol **⚡ Terminal SSH** (header kanan) → modal terminal terbuka.
3. Ketik perintah RouterOS langsung, contoh:
   - `/interface print`
   - `/ip address print`
   - `/ppp active print`
   - `/system resource print`
4. Tutup dengan tombol **×** atau **Esc** (otomatis kirim FIN ke daemon).

Token sesi WS **hanya berlaku 60 detik dan sekali pakai** — diregenerasi tiap kali modal dibuka.

---

## Troubleshooting

| Gejala | Kemungkinan penyebab |
|---|---|
| `[koneksi WebSocket bermasalah]` | Daemon mati / port salah / nginx proxy belum aktif |
| `Token tidak valid atau sudah kadaluarsa` | Lebih dari 60s antara klik tombol dan WS open, atau cache driver bermasalah |
| `Login SSH gagal` | Username/password salah, atau user MikroTik tidak punya policy `ssh` |
| `Device tidak ditemukan` | Token diterbitkan utk DB lain (A vs B). Pastikan login user sesuai company |
| Mixed-content (browser blok) | `wss://` belum di-proxy nginx; env `MIKROTIK_TERM_WS_URL` masih `ws://` |

Cek log daemon: `/var/log/supervisor/mikrotik-ws.log`
Cek log Laravel: `storage/logs/laravel.log` (cari `[Mikrotik SSH]`).

---

## Catatan keamanan

- Daemon mendengar di `127.0.0.1` saja (di-proxy nginx) — **jangan** expose 8090 langsung ke internet.
- Tiap sesi WS butuh token dari Laravel (user harus login) — tidak bisa konek anonim.
- Password SSH disimpan di kolom `mikrotik_devices.password` (sudah `hidden` di model untuk JSON, tapi plaintext di DB — sama seperti API password).
- Audit log: `[Mikrotik SSH] new session` dan `token issued` tercatat di `storage/logs/laravel.log`.
