import http from "node:http";
import crypto from "node:crypto";

/**
 * Klien ISAPI Hikvision seperlunya — untuk membaca dan mengubah setelan
 * encoding kanal pada DVR/XVR/NVR.
 *
 * Kenapa ini ada: sebagian DVR Hikvision mengeluarkan live H.265 yang
 * bitstream-nya tidak bisa diurai ffmpeg (parameter set tidak valid), sehingga
 * gambar tidak pernah tampil — atau tampil sebagai frame hijau/abu-abu karena
 * didekode tanpa keyframe. Sumber H.264 pada perangkat yang sama bekerja
 * normal. Daripada menyuruh pengguna menelusuri menu DVR satu per satu,
 * dashboard bisa membaca dan mengubah setelannya langsung.
 *
 * Autentikasi digest ditulis manual karena modul http bawaan Node tidak
 * menyediakannya, dan backend ini sengaja tidak menambah dependensi HTTP baru.
 */

function md5(value) {
  return crypto.createHash("md5").update(value).digest("hex");
}

/** Urai header WWW-Authenticate menjadi pasangan kunci-nilai. */
function parseDigestChallenge(header) {
  const out = {};
  const body = String(header || "").replace(/^Digest\s+/i, "");
  for (const part of body.match(/(\w+)=("[^"]*"|[^,]*)/g) || []) {
    const eq = part.indexOf("=");
    const key = part.slice(0, eq).trim();
    const raw = part.slice(eq + 1).trim();
    out[key] = raw.startsWith('"') ? raw.slice(1, -1) : raw;
  }
  return out;
}

function buildDigestHeader({ challenge, username, password, method, uri, nc = "00000001" }) {
  const cnonce = crypto.randomBytes(8).toString("hex");
  const qop = challenge.qop ? String(challenge.qop).split(",")[0].trim() : null;
  const ha1 = md5(`${username}:${challenge.realm}:${password}`);
  const ha2 = md5(`${method}:${uri}`);
  const response = qop
    ? md5(`${ha1}:${challenge.nonce}:${nc}:${cnonce}:${qop}:${ha2}`)
    : md5(`${ha1}:${challenge.nonce}:${ha2}`);

  const fields = [
    `username="${username}"`,
    `realm="${challenge.realm}"`,
    `nonce="${challenge.nonce}"`,
    `uri="${uri}"`,
    `response="${response}"`,
  ];
  if (challenge.opaque) fields.push(`opaque="${challenge.opaque}"`);
  if (qop) fields.push(`qop=${qop}`, `nc=${nc}`, `cnonce="${cnonce}"`);
  return `Digest ${fields.join(", ")}`;
}

function rawRequest({ host, port, path, method, headers = {}, body, timeoutMs, binary = false }) {
  return new Promise((resolve, reject) => {
    const req = http.request(
      { host, port, path, method, headers, timeout: timeoutMs },
      (res) => {
        // Endpoint /picture mengembalikan JPEG. Menguraikannya sebagai utf8
        // akan merusak byte-nya, jadi respons biner dikumpulkan apa adanya.
        if (binary) {
          const chunks = [];
          res.on("data", (chunk) => { chunks.push(chunk); });
          res.on("end", () => resolve({ status: res.statusCode, headers: res.headers, body: Buffer.concat(chunks) }));
          return;
        }
        let data = "";
        res.setEncoding("utf8");
        res.on("data", (chunk) => { data += chunk; });
        res.on("end", () => resolve({ status: res.statusCode, headers: res.headers, body: data }));
      },
    );
    req.once("timeout", () => { req.destroy(new Error("ISAPI timeout")); });
    req.once("error", reject);
    if (body) req.write(body);
    req.end();
  });
}

/*
  Nonce digest BISA dipakai ulang per perangkat (RFC 7616 §3.4: nc dinaikkan tiap
  permintaan dengan nonce yang sama), seperti klien digest umumnya — mis.
  HTTPDigestAuth milik python-requests.

  Tanpa ini SETIAP snapshot butuh dua perjalanan: 401 berisi tantangan, lalu
  permintaan berotorisasi. Pada polling 5 fps itu dua kali lipat waktu tunggu
  per frame — dan karena feeder hanya menjalankan satu tarikan sekaligus,
  waktu itu langsung memotong fps dan membuat jaraknya tidak rata.

  Nonce yang ditolak (kedaluwarsa, stale=true) tidak pernah sampai ke pemanggil
  sebagai 401: tantangan barunya langsung dipakai sekali lagi.

  Satu nonce per PATH (per kanal), bukan per perangkat: feeder tiap kanal
  menarik satu per satu, jadi nc-nya pasti tiba berurutan. Nonce bersama untuk
  16 kanal yang ditarik serentak lewat soket berbeda bisa tiba tidak urut, dan
  perangkat yang ketat menolaknya. Hanya bila
  tantangan SEGAR pun ditolak, 401 diteruskan — itu baru sandi yang salah, dan
  penjaga penguncian akun (core/authBackoff.js) bekerja seperti sebelumnya.

  PEMAKAIAN ULANG KINI MATI SECARA BAWAAN. Terukur 6 Nov pada PATUHA
  (DS-7216HQHI-K1/E, 16 kanal ditarik terus-menerus): DVR mengunci IP VPS
  (<lockStatus>lock</lockStatus>, 30 menit) dua kali, masing-masing sekitar
  10 menit setelah start, padahal sandinya BENAR. Firmware ini mengirim
  stale="FALSE" pada setiap tantangan, jadi nonce yang ia tolak — kedaluwarsa,
  terdesak dari tabelnya, atau nc yang tiba tidak urut (permintaan timeout
  saat DVR sibuk, atau feeder lama dan baru tumpang tindih saat sesi
  dibangun ulang; terukur ke-16 sesi dibangun ulang serentak 3 menit sebelum
  kuncian kedua) — tak bisa dibedakan dari sandi salah, dan DVR menghitungnya
  sebagai login gagal. Mana dari ketiganya yang terjadi belum terbukti — untuk
  memastikannya DVR harus dibiarkan terkunci lagi; yang terukur hanyalah bahwa
  membatasi umur nonce ke 30 detik TIDAK mencegah kuncian kedua. Setiap 401
  atas permintaan berkredensial kini dicatat ke log beserta sisa percobaan
  (retryLoginTime) yang dilaporkan DVR; lihat catatPenolakan.

  Kini setiap permintaan memakai tantangan sendiri: 401 tanpa kredensial (tidak
  dihitung sebagai login) lalu satu jawaban dengan nonce yang baru terbit dan
  nc=1 — tidak ada yang bisa basi atau tidak urut. Biayanya satu perjalanan
  LAN tambahan per tarikan. ISAPI_NONCE_REUSE_MS=<ms> menyalakan pemakaian
  ulang lagi untuk perangkat jauh yang latensinya mahal.
*/
const nonceTersimpan = new Map();
let umurNonceMaksMs = Math.max(0, Number(process.env.ISAPI_NONCE_REUSE_MS) || 0);

function kunciNonce(host, port, username, path) {
  return `${host}:${port}:${username}:${path}`;
}

/** Hanya untuk pengujian. */
export function _lupakanNonce() {
  nonceTersimpan.clear();
}

/** Hanya untuk pengujian. */
export function _aturUmurNonce(ms) {
  umurNonceMaksMs = ms;
}

/**
 * Sisa kuncian (detik) dari isi 401 Hikvision, atau null bila perangkat tidak
 * sedang mengunci. Isinya:
 *   <userCheck><lockStatus>lock</lockStatus><unlockTime>788</unlockTime>...
 */
export function bacaKuncian(body) {
  const teks = Buffer.isBuffer(body) ? body.toString("utf8", 0, Math.min(body.length, 4096)) : String(body || "");
  if (tag(teks, "lockStatus") !== "lock") return null;
  const detik = Number(tag(teks, "unlockTime"));
  return Number.isFinite(detik) && detik > 0 ? detik : 0;
}

/*
  Sensor login gagal. Hikvision menyertakan sisa percobaan sebelum mengunci
  (<retryLoginTime>) di isi 401 untuk permintaan BERKREDENSIAL. Satu baris per
  perangkat per 10 detik, dengan jumlahnya, supaya penolakan yang dihitung DVR
  terlihat jauh sebelum kunciannya — dan tidak membanjiri log saat terkunci.
*/
const penolakanTercatat = new Map(); // host -> { sejak, jumlah }
function catatPenolakan(host, path, res) {
  const teks = Buffer.isBuffer(res.body) ? res.body.toString("utf8", 0, Math.min(res.body.length, 4096)) : String(res.body || "");
  const s = penolakanTercatat.get(host) || { sejak: 0, jumlah: 0 };
  s.jumlah += 1;
  penolakanTercatat.set(host, s);
  const sekarang = Date.now();
  if (sekarang - s.sejak < 10_000) return;
  console.warn(`[ISAPI] ${host} menolak permintaan berkredensial ${path.split("?")[0]}: ${s.jumlah}x dalam jendela ini; `
    + `kunci=${tag(teks, "lockStatus") || "?"} sisaPercobaan=${tag(teks, "retryLoginTime") ?? "?"} unlockTime=${tag(teks, "unlockTime") ?? "?"}`);
  s.sejak = sekarang;
  s.jumlah = 0;
}

/** Sifat galat untuk respons gagal: 401 tetap 401, plus sisa kuncian bila ada. */
function sifatGalat(res) {
  if (res.status !== 401) return { status: 502 };
  const kunciDetik = bacaKuncian(res.body);
  return kunciDetik === null ? { status: 401 } : { status: 401, kunciDetik };
}

/** Satu permintaan ISAPI lengkap dengan alur digest (401 -> ulang berotorisasi). */
async function isapiRequest(device, path, { method = "GET", body = null, timeoutMs = 12000, binary = false, jalur = 0 } = {}) {
  const host = String(device.ip || "").trim();
  if (!host) throw Object.assign(new Error("IP perangkat belum diisi"), { status: 400 });
  const port = Number(device.httpPort) || 80;
  const username = String(device.username || "");
  const password = String(device.password || "");
  const headers = body ? { "Content-Type": "application/xml", "Content-Length": Buffer.byteLength(body) } : {};
  /* Satu nonce per jalur: tarikan yang terbang bersamaan pada kanal yang sama
     masing-masing punya urutan nc sendiri. */
  const kunci = kunciNonce(host, port, username, `${path}#${jalur}`);

  const berotorisasi = (simpanan) => {
    simpanan.nc += 1;
    return rawRequest({
      host, port, path, method, body, timeoutMs, binary,
      headers: {
        ...headers,
        Authorization: buildDigestHeader({
          challenge: simpanan.challenge, username, password, method, uri: path,
          nc: simpanan.nc.toString(16).padStart(8, "0"),
        }),
      },
    });
  };

  let tersimpan = nonceTersimpan.get(kunci);
  if (tersimpan && Date.now() - tersimpan.dibuatAt > umurNonceMaksMs) {
    nonceTersimpan.delete(kunci);
    tersimpan = null;
  }
  if (tersimpan) {
    const res = await berotorisasi(tersimpan);
    if (res.status !== 401) return res;
    catatPenolakan(host, path, res);
    nonceTersimpan.delete(kunci);
    /* Perangkat sedang mengunci: mencoba lagi hanya menambah hitungan gagal. */
    if (bacaKuncian(res.body) !== null) return res;
    /* Tantangan baru ada di 401 ini sendiri; tidak perlu perjalanan tambahan. */
    const segar = parseDigestChallenge(res.headers["www-authenticate"]);
    if (!segar.nonce) return res;
    const simpanan = { challenge: segar, nc: 0, dibuatAt: Date.now() };
    const ulang = await berotorisasi(simpanan);
    if (ulang.status === 401) catatPenolakan(host, path, ulang);
    else if (umurNonceMaksMs > 0) nonceTersimpan.set(kunci, simpanan);
    return ulang;
  }

  // Tantangan digest dibaca sebagai teks walau respons akhirnya biner.
  const first = await rawRequest({ host, port, path, method, headers, body, timeoutMs });
  if (first.status !== 401) {
    if (!binary) return first;
    // Perangkat menjawab tanpa minta otorisasi; ulangi agar isinya utuh sebagai biner.
    return rawRequest({ host, port, path, method, headers, body, timeoutMs, binary });
  }

  const challenge = parseDigestChallenge(first.headers["www-authenticate"]);
  if (!challenge.nonce) {
    throw Object.assign(new Error("Perangkat menolak autentikasi dan tidak menawarkan digest"), { status: 401 });
  }

  const simpanan = { challenge, nc: 0, dibuatAt: Date.now() };
  const res = await berotorisasi(simpanan);
  if (res.status === 401) catatPenolakan(host, path, res);
  else if (umurNonceMaksMs > 0) nonceTersimpan.set(kunci, simpanan);
  return res;
}

/** Ambil isi satu tag XML sederhana. */
function tag(xml, name) {
  const m = new RegExp(`<${name}>([^<]*)</${name}>`).exec(String(xml || ""));
  return m ? m[1] : null;
}

/** "H.265"/"H265" -> "hevc"; "H.264" -> "h264". */
export function normalizeIsapiCodec(value) {
  const v = String(value || "").toLowerCase().replace(/[.\s_-]/g, "");
  if (v === "h265" || v === "hevc") return "hevc";
  if (v === "h264") return "h264";
  return v || "";
}

/** ID stream ISAPI: kanal 2 main -> "201", kanal 2 sub -> "202". */
function streamId(channel, sub = false) {
  return `${Number(channel)}0${sub ? 2 : 1}`;
}

export async function readChannelEncoding(device, channel, { sub = false } = {}) {
  const id = streamId(channel, sub);
  const res = await isapiRequest(device, `/ISAPI/Streaming/channels/${id}`);
  if (res.status !== 200) {
    throw Object.assign(
      new Error(`Gagal membaca setelan kanal ${channel} (HTTP ${res.status})`),
      sifatGalat(res),
    );
  }
  return {
    id,
    xml: res.body,
    codec: normalizeIsapiCodec(tag(res.body, "videoCodecType")),
    rawCodec: tag(res.body, "videoCodecType"),
    width: Number(tag(res.body, "videoResolutionWidth")) || null,
    height: Number(tag(res.body, "videoResolutionHeight")) || null,
  };
}

/**
 * Ubah codec satu kanal menjadi H.264.
 *
 * Perangkat hanya menerima dokumen XML utuh, jadi konfigurasi dibaca lebih
 * dulu lalu satu tag diganti — bukan mengirim XML minimal buatan sendiri,
 * yang akan menghapus setelan lain (bitrate, resolusi, frame rate).
 */
export async function setChannelCodecH264(device, channel, { sub = false } = {}) {
  const current = await readChannelEncoding(device, channel, { sub });
  if (current.codec === "h264") {
    return { changed: false, from: "h264", to: "h264", reason: "sudah H.264" };
  }
  if (!current.rawCodec) {
    throw Object.assign(new Error(`Kanal ${channel} tidak melaporkan videoCodecType`), { status: 502 });
  }

  const nextXml = current.xml.replace(
    /<videoCodecType>[^<]*<\/videoCodecType>/,
    "<videoCodecType>H.264</videoCodecType>",
  );
  if (nextXml === current.xml) {
    throw Object.assign(new Error(`Gagal menyusun konfigurasi baru untuk kanal ${channel}`), { status: 500 });
  }

  const res = await isapiRequest(device, `/ISAPI/Streaming/channels/${current.id}`, {
    method: "PUT",
    body: nextXml,
    timeoutMs: 15000,
  });
  if (res.status !== 200) {
    throw Object.assign(
      new Error(`Perangkat menolak perubahan kanal ${channel} (HTTP ${res.status})`),
      { status: 502 },
    );
  }

  const statusString = tag(res.body, "statusString");
  if (statusString && !/ok/i.test(statusString)) {
    throw Object.assign(new Error(`Perangkat menjawab: ${statusString}`), { status: 502 });
  }

  // Baca ulang: jawaban "OK" saja tidak cukup jadi bukti perubahan tersimpan.
  const after = await readChannelEncoding(device, channel, { sub });
  if (after.codec !== "h264") {
    throw Object.assign(
      new Error(`Perubahan kanal ${channel} tidak tersimpan (masih ${after.rawCodec})`),
      { status: 502 },
    );
  }

  return { changed: true, from: current.codec, to: "h264" };
}

/**
 * Ambil satu frame JPEG live dari kanal perangkat.
 *
 * Dipakai sebagai sumber video alternatif ketika RTSP live perangkat
 * mengeluarkan bitstream H.264 yang tidak bisa didekode (lihat snapshotFeeder).
 * Endpoint ini melewati encoder streaming DVR sepenuhnya: JPEG dihasilkan dari
 * jalur yang berbeda, sehingga tetap utuh walau RTSP-nya rusak.
 */
export async function fetchSnapshot(device, channel, { sub = false, timeoutMs = 8000, width = 0, height = 0, jalur = 0 } = {}) {
  const id = streamId(channel, sub);
  /*
    Tanpa parameter, perangkat mengirim ukuran snapshot bawaannya — pada
    DVR-216G-K1 itu 704x576, jauh di bawah resolusi main-stream yang sebenarnya
    dikodekan (960x1080). Meminta ukuran secara eksplisit menaikkannya 3,1 kali
    lipat dengan laju yang praktis sama (diukur 5,9 fps vs 6,1 fps).
  */
  const query = width > 0 && height > 0
    ? `?videoResolutionWidth=${width}&videoResolutionHeight=${height}`
    : "";
  const res = await isapiRequest(device, `/ISAPI/Streaming/channels/${id}/picture${query}`, {
    timeoutMs,
    binary: true,
    jalur,
  });
  if (res.status !== 200) {
    throw Object.assign(
      new Error(`Snapshot kanal ${channel} gagal (HTTP ${res.status})`),
      sifatGalat(res),
    );
  }
  const jpeg = res.body;
  // Tolak isi yang bukan JPEG (mis. halaman error HTML berstatus 200), supaya
  // data rusak tidak masuk ke ffmpeg dan tampil sebagai frame cacat.
  if (!Buffer.isBuffer(jpeg) || jpeg.length < 1024 || jpeg[0] !== 0xff || jpeg[1] !== 0xd8) {
    throw Object.assign(
      new Error(`Snapshot kanal ${channel} bukan JPEG yang sah (${jpeg?.length || 0} byte)`),
      { status: 502 },
    );
  }
  return jpeg;
}

/**
 * Ubah panjang GOP (jarak antar keyframe) satu kanal.
 *
 * KENAPA PENTING UNTUK LATENSI
 * Dalam mode copy, ffmpeg hanya bisa memotong segmen HLS tepat di keyframe.
 * Jadi panjang segmen tidak pernah bisa lebih pendek dari jarak antar keyframe
 * milik sumbernya, berapa pun "hls_time" diminta. Pemutar menahan beberapa
 * segmen sebagai buffer, sehingga keterlambatan di layar kira-kira sebanding
 * dengan jarak keyframe itu: GOP 4 detik berarti tertinggal belasan detik.
 *
 * Nilainya dinyatakan dalam JUMLAH FRAME, bukan detik. Pada kanal 25 fps,
 * GOP 50 berarti keyframe tiap 2 detik.
 *
 * Biayanya: keyframe lebih sering berarti bitrate naik sedikit, karena
 * keyframe jauh lebih besar dari frame antara.
 */
export async function setChannelGopLength(device, channel, frames, { sub = false } = {}) {
  const target = Math.round(Number(frames));
  if (!Number.isFinite(target) || target < 1) {
    throw Object.assign(new Error("Panjang GOP tidak valid"), { status: 400 });
  }
  const current = await readChannelEncoding(device, channel, { sub });
  const now = Number(tag(current.xml, "GovLength"));
  if (now === target) return { changed: false, from: now, to: target, reason: "sudah sesuai" };
  if (!tag(current.xml, "GovLength")) {
    throw Object.assign(new Error(`Kanal ${channel} tidak melaporkan GovLength`), { status: 502 });
  }

  const nextXml = current.xml.replace(
    /<GovLength>[^<]*<\/GovLength>/,
    `<GovLength>${target}</GovLength>`,
  );
  const res = await isapiRequest(device, `/ISAPI/Streaming/channels/${current.id}`, {
    method: "PUT", body: nextXml, timeoutMs: 15000,
  });
  if (res.status !== 200) {
    throw Object.assign(new Error(`Perangkat menolak GOP kanal ${channel} (HTTP ${res.status})`), { status: 502 });
  }
  // Baca ulang: jawaban "OK" saja bukan bukti nilainya tersimpan.
  const after = await readChannelEncoding(device, channel, { sub });
  const saved = Number(tag(after.xml, "GovLength"));
  if (saved !== target) {
    throw Object.assign(
      new Error(`GOP kanal ${channel} tidak tersimpan (masih ${saved})`),
      { status: 502 },
    );
  }
  return { changed: true, from: now, to: target };
}

/**
 * Status masukan video setiap kanal analog: Map kanal -> { adaVideo, keterangan }.
 *
 * DVR Turbo HD melaporkan `resDesc` "NO VIDEO" untuk kanal tanpa kamera
 * tersambung (selain itu resolusinya, mis. "1080P25"). Terbaca 24 Okt pada
 * ketiga DVR snapshot dan cocok dengan gambar hitam-ber-OSD di kanal tersebut.
 */
export async function readVideoInputs(device) {
  const res = await isapiRequest(device, "/ISAPI/System/Video/inputs/channels", { timeoutMs: 8000 });
  if (res.status !== 200) {
    throw Object.assign(
      new Error(`Gagal membaca status masukan video (HTTP ${res.status})`),
      sifatGalat(res),
    );
  }
  const hasil = new Map();
  for (const blok of String(res.body).split("<VideoInputChannel").slice(1)) {
    const id = Number(tag(blok, "id"));
    const keterangan = (tag(blok, "resDesc") || "").trim();
    if (!Number.isFinite(id) || !keterangan) continue;
    hasil.set(id, { adaVideo: !/no\s*video/i.test(keterangan), keterangan });
  }
  return hasil;
}

/** Identitas perangkat dari /ISAPI/System/deviceInfo. */
export async function getDeviceInfo(device) {
  const res = await isapiRequest(device, "/ISAPI/System/deviceInfo", { timeoutMs: 8000 });
  if (res.status !== 200) {
    throw Object.assign(
      new Error(`Gagal membaca identitas perangkat (HTTP ${res.status})`),
      sifatGalat(res),
    );
  }
  return {
    name: tag(res.body, "deviceName"),
    model: tag(res.body, "model"),
    serialNumber: tag(res.body, "serialNumber"),
    firmware: tag(res.body, "firmwareVersion"),
    macAddress: tag(res.body, "macAddress"),
  };
}

/**
 * Daftar kanal IP pada NVR dari ContentMgmt InputProxy, digabung status
 * online-nya. DVR analog tidak punya InputProxy — endpoint ini menjawab
 * 404 di sana dan pemanggilnya jatuh ke daftar Streaming channels.
 */
export async function listInputProxyChannels(device) {
  const res = await isapiRequest(device, "/ISAPI/ContentMgmt/InputProxy/channels", { timeoutMs: 10000 });
  if (res.status !== 200) {
    throw Object.assign(
      new Error(`Daftar kanal InputProxy tidak tersedia (HTTP ${res.status})`),
      sifatGalat(res),
    );
  }
  const status = new Map();
  try {
    const sres = await isapiRequest(device, "/ISAPI/ContentMgmt/InputProxy/channels/status", { timeoutMs: 10000 });
    if (sres.status === 200) {
      for (const blok of String(sres.body).split("<InputProxyChannelStatus").slice(1)) {
        const id = Number(tag(blok, "id"));
        if (!Number.isFinite(id)) continue;
        status.set(id, /<online>\s*true\s*<\/online>/i.test(blok));
      }
    }
  } catch { /* status hanya pelengkap; daftar kanal tetap berguna tanpanya */ }

  const hasil = [];
  for (const blok of String(res.body).split("<InputProxyChannel").slice(1)) {
    const id = Number(tag(blok, "id"));
    if (!Number.isFinite(id)) continue;
    hasil.push({
      channel: id,
      name: (tag(blok, "name") || "").trim() || null,
      online: status.has(id) ? status.get(id) : null,
    });
  }
  return hasil;
}

/**
 * Peta kanal dari /ISAPI/Streaming/channels: nomor kanal -> setelan main/sub
 * seperti yang dilaporkan perangkat (codec + resolusi). ID stream memakai
 * pola kanal*100 + 1 (main) / + 2 (sub): kanal 2 -> 201/202.
 */
export async function listStreamingChannels(device) {
  const res = await isapiRequest(device, "/ISAPI/Streaming/channels", { timeoutMs: 10000 });
  if (res.status !== 200) {
    throw Object.assign(
      new Error(`Daftar Streaming channels tidak tersedia (HTTP ${res.status})`),
      sifatGalat(res),
    );
  }
  const perKanal = new Map();
  for (const blok of String(res.body).split("<StreamingChannel").slice(1)) {
    const id = Number(tag(blok, "id"));
    if (!Number.isFinite(id) || id < 100) continue;
    const channel = Math.floor(id / 100);
    const jenis = id % 100 === 2 ? "sub" : "main";
    const info = {
      codec: normalizeIsapiCodec(tag(blok, "videoCodecType")),
      width: Number(tag(blok, "videoResolutionWidth")) || null,
      height: Number(tag(blok, "videoResolutionHeight")) || null,
    };
    const entri = perKanal.get(channel) || { channel, main: null, sub: null };
    entri[jenis] = info;
    perKanal.set(channel, entri);
  }
  return [...perKanal.values()].sort((a, b) => a.channel - b.channel);
}

export const __testing = { parseDigestChallenge, buildDigestHeader, normalizeIsapiCodec, streamId, tag };
