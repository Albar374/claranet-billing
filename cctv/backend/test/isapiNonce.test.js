import assert from "node:assert/strict";
import test from "node:test";
import http from "node:http";
import crypto from "node:crypto";
import { fetchSnapshot, _lupakanNonce, _aturUmurNonce, bacaKuncian } from "../src/modules/devices/hikvisionIsapi.js";

/*
  DVR tiruan dengan digest sungguhan: memeriksa hash, menolak nc yang tidak
  naik, dan bisa menandai nonce kedaluwarsa. Menghitung permintaan supaya
  jumlah perjalanan per snapshot bisa dipastikan.
*/
const md5 = (v) => crypto.createHash("md5").update(v).digest("hex");
const JPEG = Buffer.concat([Buffer.from([0xff, 0xd8]), Buffer.alloc(2000, 7)]);

function dvrTiruan({ sandi = "rahasia", kunci = false } = {}) {
  const st = { permintaan: 0, tantangan: 0, berkredensial: 0, terbit: [], ncTerakhir: new Map(), basi: new Set() };
  const tantang = (res, stale = false) => {
    st.tantangan += 1;
    // Seperti perangkat sungguhan: nonce baru untuk tiap tantangan.
    const nonce = `n${st.tantangan}`;
    st.terbit.push(nonce);
    res.writeHead(401, { "WWW-Authenticate": `Digest realm="DVR", qop="auth", nonce="${nonce}"${stale ? ", stale=TRUE" : ""}` });
    res.end();
  };
  const server = http.createServer((req, res) => {
    st.permintaan += 1;
    const h = req.headers.authorization;
    if (!h) return tantang(res);
    st.berkredensial += 1;
    if (kunci) {
      // Seperti DS-7216HQHI-K1/E yang terkunci: 401 dengan stale=FALSE dan isi userCheck.
      res.writeHead(401, { "WWW-Authenticate": `Digest realm="DVR", qop="auth", nonce="k${st.permintaan}", stale="FALSE"` });
      return res.end("<?xml version=\"1.0\"?><userCheck><statusValue>401</statusValue><lockStatus>lock</lockStatus><unlockTime>788</unlockTime></userCheck>");
    }
    const f = {};
    for (const p of h.replace(/^Digest\s+/, "").match(/(\w+)=("[^"]*"|[^,]*)/g)) {
      const i = p.indexOf("="); const v = p.slice(i + 1).trim();
      f[p.slice(0, i)] = v.startsWith('"') ? v.slice(1, -1) : v;
    }
    if (st.basi.has(f.nonce)) return tantang(res, true);
    const ha1 = md5(`${f.username}:DVR:${sandi}`), ha2 = md5(`GET:${f.uri}`);
    const benar = md5(`${ha1}:${f.nonce}:${f.nc}:${f.cnonce}:${f.qop}:${ha2}`);
    const nc = parseInt(f.nc, 16);
    if (f.response !== benar || nc <= (st.ncTerakhir.get(f.nonce) || 0)) return tantang(res);
    st.ncTerakhir.set(f.nonce, nc);
    res.writeHead(200, { "Content-Type": "image/jpeg" });
    res.end(JPEG);
  });
  return { server, st };
}

/* Pemakaian ulang nonce mati secara bawaan; tes yang mengujinya menyalakannya sendiri. */
async function denganDvr(opsi, fn) {
  _lupakanNonce();
  _aturUmurNonce(opsi.umurNonce ?? 30_000);
  const { server, st } = dvrTiruan(opsi);
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const device = { ip: "127.0.0.1", httpPort: server.address().port, username: "admin", password: "rahasia" };
  try { await fn(device, st); } finally {
    _aturUmurNonce(0);
    server.closeAllConnections?.(); await new Promise((r) => server.close(r));
  }
}

test("snapshot berikutnya memakai ulang nonce: satu perjalanan, bukan dua", async () => {
  await denganDvr({}, async (device, st) => {
    assert.deepEqual(await fetchSnapshot(device, 1), JPEG);
    assert.equal(st.permintaan, 2, "yang pertama tetap tantangan + otorisasi");
    for (let i = 0; i < 5; i++) assert.deepEqual(await fetchSnapshot(device, 1), JPEG);
    assert.equal(st.permintaan, 7, "lima berikutnya masing-masing satu permintaan");
    assert.equal(st.tantangan, 1);
  });
});

test("nonce kedaluwarsa diperbarui diam-diam, pemanggil tetap dapat gambar", async () => {
  await denganDvr({}, async (device, st) => {
    await fetchSnapshot(device, 1);
    for (const n of st.terbit) st.basi.add(n);
    assert.deepEqual(await fetchSnapshot(device, 1), JPEG);
    assert.deepEqual(await fetchSnapshot(device, 1), JPEG);
    // 2 awal + (ditolak + ulang) + 1 dengan nonce baru.
    assert.equal(st.permintaan, 5);
  });
});

test("sandi salah tetap jadi 401 untuk penjaga penguncian akun", async () => {
  await denganDvr({ sandi: "lain" }, async (device, st) => {
    await assert.rejects(fetchSnapshot(device, 1), (e) => e.status === 401);
    await assert.rejects(fetchSnapshot(device, 1), (e) => e.status === 401);
    // Nonce dari percobaan gagal tidak disimpan: tiap percobaan mulai dari tantangan.
    assert.equal(st.permintaan, 4);
  });
});

test("tiap kanal punya nonce sendiri: tarikan serentak tidak saling menolak", async () => {
  await denganDvr({}, async (device, st) => {
    // Putaran pertama serentak: masing-masing kanal tantangan sendiri.
    const pertama = await Promise.all([1, 2, 3, 4].map((ch) => fetchSnapshot(device, ch)));
    assert.equal(pertama.length, 4);
    assert.equal(st.tantangan, 4);
    // Putaran-putaran berikutnya serentak juga: tidak ada lagi tantangan.
    const awal = st.permintaan;
    for (let i = 0; i < 3; i++) await Promise.all([1, 2, 3, 4].map((ch) => fetchSnapshot(device, ch)));
    assert.equal(st.permintaan - awal, 12);
    assert.equal(st.tantangan, 4);
  });
});

test("nonce disegarkan sebelum menua, lewat tantangan tanpa kredensial", async () => {
  await denganDvr({ umurNonce: 50 }, async (device, st) => {
    await fetchSnapshot(device, 1);
    await fetchSnapshot(device, 1);
    assert.equal(st.tantangan, 1);
    await new Promise((r) => setTimeout(r, 80));
    assert.deepEqual(await fetchSnapshot(device, 1), JPEG);
    assert.equal(st.tantangan, 2, "nonce tua dibuang, bukan dikirim");
    assert.equal(st.berkredensial, 3, "tidak ada satu pun permintaan berkredensial yang ditolak");
  });
});

test("perangkat yang mengunci: sisa kuncian ikut di galat, dan tidak dicoba ulang", async () => {
  await denganDvr({ kunci: true }, async (device, st) => {
    await assert.rejects(fetchSnapshot(device, 1), (e) => e.status === 401 && e.kunciDetik === 788);
    assert.equal(st.berkredensial, 1, "satu percobaan berkredensial, bukan dua");
  });
});

test("bacaKuncian membaca userCheck Hikvision, juga dari Buffer", () => {
  const xml = "<userCheck><statusValue>401</statusValue><lockStatus>lock</lockStatus><unlockTime>788</unlockTime></userCheck>";
  assert.equal(bacaKuncian(xml), 788);
  assert.equal(bacaKuncian(Buffer.from(xml)), 788);
  assert.equal(bacaKuncian("<userCheck><lockStatus>unlock</lockStatus></userCheck>"), null);
  assert.equal(bacaKuncian("Unauthorized"), null);
});

test("bawaan: tiap tarikan memakai tantangan sendiri, jadi tak satu pun login ditolak", async () => {
  await denganDvr({ umurNonce: 0 }, async (device, st) => {
    for (let i = 0; i < 3; i++) assert.deepEqual(await fetchSnapshot(device, 1), JPEG);
    assert.equal(st.permintaan, 6, "tantangan + jawaban untuk setiap tarikan");
    assert.equal(st.berkredensial, 3);
  });
});

/*
  Pola yang mengunci PATUHA: banyak tarikan serentak pada kanal dan jalur yang
  SAMA (feeder lama dan baru tumpang tindih saat sesi dibangun ulang). Dengan
  nonce dipakai ulang, nc-nya bisa tiba tidak urut dan DVR menolaknya; dengan
  tantangan sendiri-sendiri, tidak ada yang ditolak.
*/
test("tarikan serentak pada jalur yang sama tidak menghasilkan login gagal", async () => {
  await denganDvr({ umurNonce: 0 }, async (device, st) => {
    const hasil = await Promise.all(Array.from({ length: 12 }, () => fetchSnapshot(device, 1, { jalur: 0 })));
    assert.equal(hasil.length, 12);
    assert.equal(st.berkredensial, 12, "setiap permintaan berkredensial diterima pada percobaan pertama");
  });
});
