import test from "node:test";
import assert from "node:assert/strict";
import { EventEmitter } from "node:events";
import { stopAllRealtime, __testing } from "../src/stream/mseStream.js";

/*
  Sesi realtime yang tidak ikut dihentikan saat proses berakhir meninggalkan
  ffmpeg yatim yang berjalan selamanya. Dua proses seperti itu ditemukan di
  produksi berumur tiga hari, masing-masing ~28 menit waktu CPU.
*/
function sesiTiruan(id) {
  const child = new EventEmitter();
  child.exitCode = null;
  child.signalCode = null;
  child.killed = [];
  child.kill = (sig) => { child.killed.push(sig); return true; };
  return { id, key: id, profile: "main", child, clients: new Set(), idleTimer: null };
}

test("semua sesi realtime dihentikan dan petanya dibersihkan", () => {
  const { sessions } = __testing;
  sessions.clear();
  const a = sesiTiruan("cam-a");
  const b = sesiTiruan("cam-b");
  sessions.set("cam-a:main", a);
  sessions.set("cam-b:main", b);

  const jumlah = stopAllRealtime();

  assert.equal(jumlah, 2);
  assert.equal(sessions.size, 0, "peta sesi harus kosong");
  assert.ok(a.child.killed.includes("SIGTERM"), "ffmpeg sesi A harus dihentikan");
  assert.ok(b.child.killed.includes("SIGTERM"), "ffmpeg sesi B harus dihentikan");
});

test("tanpa sesi apa pun, aman dipanggil dan mengembalikan nol", () => {
  __testing.sessions.clear();
  assert.equal(stopAllRealtime(), 0);
});

test("proses yang sudah mati tidak dibunuh dua kali", () => {
  const { sessions } = __testing;
  sessions.clear();
  const mati = sesiTiruan("cam-mati");
  mati.child.exitCode = 0;
  sessions.set("cam-mati:main", mati);

  stopAllRealtime();

  assert.equal(sessions.size, 0);
  assert.deepEqual(mati.child.killed, [], "yang sudah keluar tidak perlu disignal");
});

test("stopAllStreams memang memanggil stopAllRealtime", async () => {
  /*
    Diperiksa dari KODE SUMBERNYA, bukan dengan menjalankannya.

    Mengimpor streamManager menyalakan seluruh mesin stream beserta
    interval-intervalnya, sehingga proses tes tidak pernah berakhir — itulah
    sebabnya proyek ini memisahkan modul inti yang murni. Pemeriksaan tekstual
    memang kasar, tetapi ia menjaga satu hal yang nyata: pemanggilan ini pernah
    tidak ada, dan ketiadaannya meninggalkan ffmpeg yatim pada setiap restart
    tanpa membuat satu tes pun merah.
  */
  const { readFile } = await import("node:fs/promises");
  const url = new URL("../src/stream/streamManager.js", import.meta.url);
  const sumber = await readFile(url, "utf8");

  const blok = sumber.slice(sumber.indexOf("export async function stopAllStreams"));
  const badan = blok.slice(0, blok.indexOf(String.fromCharCode(10) + "}"));

  assert.match(badan, /stopAllRealtime\(\)/, "shutdown harus menghentikan sesi realtime");
  assert.match(badan, /stopHls\(\)/, "dan tetap menghentikan sesi HLS");
});
