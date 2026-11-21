import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";

/*
  Menjaga SAMBUNGAN di streamManager lewat teks sumbernya, karena mengimpor
  modul itu di tes menyalakan mesin aliran dan prosesnya tidak pernah selesai.
  Aturannya sendiri diuji di tes modul masing-masing; di sini yang dijaga
  hanya bahwa aturan itu benar-benar dipakai, dan di urutan yang benar.
*/
const src = fs.readFileSync(new URL("../src/stream/streamManager.js", import.meta.url), "utf8");

test("pengendara dan benda diam dibuang SEBELUM penyaringan mode", () => {
  const baris = src.split("\n").find((l) => l.includes("isWantedByModes(p, modes)"));
  assert.ok(baris, "penyaringan mode tidak ditemukan");
  assert.match(baris, /tanpaBendaDiam\.filter\(\(p\) => isWantedByModes\(p, modes\)\)/);
  assert.match(src, /const tanpaBendaDiam = saringBendaDiam\(\s*buangPengendara\(predictions \|\| \[\]\),\s*\(bbox, fw, fh\) => engine\.buktiGerak\(bbox, fw, fh, \{ jendelaMs: JENDELA_BUKTI_MS \}\),/);
});

test("bukti gerak diambil dari mesin gerak KAMERA INI", () => {
  const i = src.indexOf("const tanpaBendaDiam");
  assert.match(src.slice(i - 200, i), /const engine = getMotionEngine\(id\);/);
});

test("potongan AI hanya dari gerakan frame yang sama", () => {
  assert.match(src, /session\.potonganGerak = pixelMotionDetected\s*\? \{ pada: nowMs, wilayah: wilayahPotongan\(result\.boxes, result\.width, result\.height\) \}\s*: null;/);
  assert.match(src, /const potongan = session\.potonganGerak\?\.pada === nowMs \? session\.potonganGerak\.wilayah : \[\];/);
  assert.match(src, /ai\.detectObjects\(frame, threshold, \{ potongan \}\)/);
});

test("AI dijaga gerbang gerak, bukan berjalan terus", () => {
  assert.match(src, /perluInferensi\(\{/);
  assert.match(src, /gerakTerakhir: session\.lastMotionActivity/);
  assert.match(src, /adaPenonton: hasAiListeners/);
});

test("waktu AI dicatat saat inferensi dimulai, bukan selesai", () => {
  const i = src.indexOf("session.aiBusy = true;");
  assert.ok(i > 0);
  assert.match(src.slice(i, i + 120), /session\.lastAiProcess = nowMs;/);
  assert.doesNotMatch(src, /session\.lastAiProcess = Date\.now\(\)/);
});

test("mesin gerak memakai kelonggaran jeda (bukan pembanding ketat)", () => {
  assert.match(src, /sudahWaktunya\(session\.lastMotionProcess, nowMs, jedaGerak\)/);
  assert.doesNotMatch(src, /nowMs - session\.lastMotionProcess > jedaGerak/);
});

test("rekaman pintar hanya diperpanjang oleh gerakan yang diminta mode kamera", () => {
  const awal = src.indexOf("async function handleMotionDetected");
  const fn = src.slice(awal, src.indexOf("\n}\n", awal));
  const cek = fn.indexOf("if (!shouldTrigger)");
  const segar = fn.indexOf("updateLastMotionAt(camera.id, now)");
  assert.ok(cek > 0 && segar > 0);
  assert.ok(segar > cek, "updateLastMotionAt dipanggil sebelum pemeriksaan mode");
});

test("gerbang AI dibuka oleh kotak gerak, bukan derau satu blok", () => {
  assert.match(src, /if \(pixelMotionDetected\) session\.lastMotionActivity = nowMs;/);
  assert.doesNotMatch(src, /activity > 0\) session\.lastMotionActivity/);
});

test("bukti sumber tanpa audio dicatat dan dipakai pada percobaan berikutnya", () => {
  assert.match(src, /audioTidakAdaDiSumber\(session\.rawError\)/);
  assert.match(src, /audioAbsent: audioAbsent\.has\(id\)/);
});

test("mengubah laju deteksi memulai ulang aliran, karena lajunya ada di argumen ffmpeg", () => {
  const rute = fs.readFileSync(new URL("../src/routes/cameraRoutes.js", import.meta.url), "utf8");
  const daftar = rute.slice(rute.indexOf("const streamFields"), rute.indexOf("];", rute.indexOf("const streamFields")));
  assert.match(daftar, /"detectFps"/);
});

test("laju snapshot diselaraskan saat penonton datang, saat sesi dibuat, dan di putaran pembersih", () => {
  const rv = src.slice(src.indexOf("export function recordViewer"), src.indexOf("\n}\n", src.indexOf("export function recordViewer")));
  assert.match(rv, /selaraskanLajuSnapshot\(id, hlsSessions\.get\(id\)\)/);
  assert.match(src, /if \(alive\) selaraskanLajuSnapshot\(id, session\);/);
  assert.match(src, /session\.lajuSnapshotPenuh = normalizeSnapshotFps\(camera\.snapshotFps\);[\s\S]{0,500}selaraskanLajuSnapshot\(id, session\);/);
  /* Kanal yang dilaporkan NO VIDEO ikut menentukan laju; lihat core/videoInputStatus.js. */
  assert.match(src, /session\.perangkatSnapshot = \{[\s\S]{0,200}kanal: resolveSnapshotChannel\(camera\),/);
  assert.match(src, /tanpaVideo: p \? statusMasukan\.tanpaVideo\(kunciPerangkat\(p\.device\), p\.device, p\.kanal\) === true : false,/);
});

test("kotak AI membawa waktu frame-nya, dan playlist diluruskan sebelum dikirim", () => {
  /* Tanpa keduanya pemutar HLS tidak bisa menahan kotak sampai gambarnya
     tampil — kotak muncul detik-detik sebelum orangnya terlihat. */
  const emit = src.slice(src.indexOf("motionEmitter.emit(`ai-motion-${id}`"), src.indexOf("predictions: finalPredictions"));
  assert.match(emit, /frameAt: nowMs,/);
  const rute = fs.readFileSync(new URL("../src/routes/streamRoutes.js", import.meta.url), "utf8");
  const playlist = rute.slice(rute.indexOf('streamRoutes.get("/:id/index.m3u8"'), rute.indexOf('streamRoutes.get("/:id/info"'));
  assert.match(playlist, /const raw = await luruskanPdt\(\s*await fs\.promises\.readFile\(session\.playlist, "utf8"\),\s*\(nama\) => fs\.promises\.stat\(path\.join\(path\.dirname\(session\.playlist\), nama\)\)/);
  assert.match(playlist, /res\.send\(rewritten\)/);
  assert.ok(playlist.indexOf("luruskanPdt(") < playlist.indexOf("const rewritten"));
});
