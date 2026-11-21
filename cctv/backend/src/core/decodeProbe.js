import { spawn } from "node:child_process";
import { config } from "./config.js";
import { isJpeg } from "./snapshotFallback.js";

/**
 * Bukti bahwa sebuah sumber benar-benar bisa DIDEKODE menjadi gambar.
 *
 * KENAPA ffprobe SAJA TIDAK CUKUP
 * `ffprobeUrl` di streamDiscovery hanya membaca parameter stream: ada trek
 * video, codec-nya terbaca, dimensinya bukan 0x0. Itu membuktikan SDP dan
 * parameter set bisa diurai — bukan bahwa satu frame pun berhasil dirakit.
 * Perbedaannya nyata: kanal bisa lolos ffprobe lalu menghasilkan layar hitam,
 * dan pengguna melihat kamera yang "terdeteksi" tapi tidak pernah bergambar.
 *
 * Di sini satu frame benar-benar didekode dan dikeluarkan sebagai JPEG. Kalau
 * JPEG-nya sah, tidak ada lagi keraguan: rantai RTSP → demux → decode →
 * gambar sudah terbukti utuh untuk sumber ini.
 *
 * FRAME ITU SEKALIGUS MENJADI PRATINJAU
 * Gambar yang sama dikembalikan untuk ditampilkan di dialog. Satu kali dekode
 * melayani dua kebutuhan — memvalidasi dan memperlihatkan — sehingga tidak ada
 * pekerjaan tambahan dan tidak ada jalur baru yang perlu dibuat.
 *
 * Memakai ffmpeg yang SAMA dengan pipeline utama (`config.ffmpegBin`), jadi
 * bila sebuah sumber lolos di sini, pipeline HLS memakai dekoder yang sama.
 */

/** Lebar pratinjau. Cukup untuk dikenali mata, cukup kecil untuk dikirim. */
const PREVIEW_WIDTH = 480;

/** Mutu JPEG 2..31, makin kecil makin bagus. 6 = tajam tapi tetap ringan. */
const PREVIEW_QUALITY = 6;

export function decodeProbe(url, {
  transport = "tcp",
  timeoutMs = 12000,
  width = PREVIEW_WIDTH,
} = {}) {
  return new Promise((resolve) => {
    const args = [
      "-v", "error",
      "-nostdin",
      ...(transport === "auto" ? [] : ["-rtsp_transport", transport]),
      /*
        `-timeout`, BUKAN `-rw_timeout`.

        Build ffmpeg di server ini menolak `-rw_timeout` dengan "Option not
        found" dan langsung keluar — sehingga pemeriksaan dekode gagal seketika
        untuk SETIAP sumber RTSP, termasuk yang sepenuhnya sehat. Akibatnya
        perekam yang RTSP-nya baik ikut diturunkan diam-diam ke jalur snapshot.
        Seluruh kode lain di proyek ini memakai `-timeout`; di sini pun sama.
        Satuannya mikrodetik.
      */
      "-timeout", String(timeoutMs * 1000),
      "-i", url,
      // Satu frame saja: yang dibuktikan adalah "bisa didekode", bukan kelancaran.
      "-frames:v", "1",
      "-vf", `scale=${width}:-2`,
      "-q:v", String(PREVIEW_QUALITY),
      "-f", "image2",
      "-",
    ];

    const child = spawn(config.ffmpegBin, args, { stdio: ["ignore", "pipe", "pipe"] });
    const potongan = [];
    let err = "";
    let selesai = false;

    const timer = setTimeout(() => child.kill("SIGKILL"), timeoutMs + 2000);

    const akhiri = (hasil) => {
      if (selesai) return;
      selesai = true;
      clearTimeout(timer);
      resolve(hasil);
    };

    child.stdout.on("data", (c) => potongan.push(c));
    child.stderr.on("data", (c) => { err += c.toString(); });

    child.on("close", () => {
      const jpeg = Buffer.concat(potongan);
      if (isJpeg(jpeg)) {
        akhiri({ ok: true, jpeg, bytes: jpeg.length });
        return;
      }
      akhiri({
        ok: false,
        jpeg: null,
        bytes: jpeg.length,
        /*
          Baris stderr TIDAK diteruskan ke pemanggil apa adanya: keluaran ffmpeg
          memuat URL sumber lengkap dengan kata sandinya. Yang dikirim hanya
          keterangan singkat; rinciannya tetap ada di log server.
        */
        error: ringkasKegagalan(err),
      });
    });

    child.on("error", (error) => {
      akhiri({ ok: false, jpeg: null, bytes: 0, error: error.message.slice(0, 120) });
    });
  });
}

/**
 * Ubah keluaran ffmpeg menjadi satu kalimat yang aman ditampilkan.
 *
 * Tidak pernah mengembalikan teks mentah: di dalamnya ada baris seperti
 * `Input #0, rtsp, from 'rtsp://admin:sandi@ip'`.
 */
export function ringkasKegagalan(stderr) {
  const teks = String(stderr || "");
  if (/401|unauthorized|authentication/i.test(teks)) return "Autentikasi ditolak";
  if (/404|not found/i.test(teks)) return "Path stream tidak ditemukan";
  if (/timed out|timeout/i.test(teks)) return "Waktu tunggu habis";
  if (/connection refused/i.test(teks)) return "Koneksi ditolak";
  if (/VPS \d+ does not exist|SPS \d+ does not exist|PPS id out of range|vps_reserved/i.test(teks)) {
    return "Codec proprietary (H.265+/H.264+) — ubah encoding di menu DVR";
  }
  if (/Invalid data found|could not find codec/i.test(teks)) return "Format tidak dikenali";
  if (!teks.trim()) return "Tidak ada frame yang berhasil didekode";
  return "Gagal mendekode frame";
}
