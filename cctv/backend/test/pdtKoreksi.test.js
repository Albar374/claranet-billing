import test from "node:test";
import assert from "node:assert/strict";
import { segmenTerakhir, geserPdt, luruskanPdt } from "../src/stream/pdtKoreksi.js";

/* Bentuk playlist persis seperti tulisan ffmpeg di VPS (PATUHA - CH01). */
const PLAYLIST = [
  "#EXTM3U",
  "#EXT-X-VERSION:6",
  "#EXT-X-TARGETDURATION:1",
  "#EXT-X-MEDIA-SEQUENCE:258",
  "#EXT-X-INDEPENDENT-SEGMENTS",
  "#EXTINF:1.000000,",
  "#EXT-X-PROGRAM-DATE-TIME:2026-10-24T10:23:42.578+0000",
  "seg_000276.ts",
  "#EXTINF:1.500000,",
  "#EXT-X-PROGRAM-DATE-TIME:2026-10-24T10:23:43.578+0000",
  "seg_000277.ts",
  "",
].join("\n");

const pdtDari = (raw) => raw.split("\n")
  .filter((l) => l.startsWith("#EXT-X-PROGRAM-DATE-TIME:"))
  .map((l) => Date.parse(l.slice(25)));

test("segmen terakhir: nama dan akhirnya menurut PDT + durasi", () => {
  assert.deepEqual(segmenTerakhir(PLAYLIST), {
    nama: "seg_000277.ts",
    akhirMs: Date.parse("2026-10-24T10:23:43.578Z") + 1500,
  });
});

test("PDT di depan waktu nyata digeser mundur, jarak antar segmen tetap", async () => {
  // Diukur: berkas terakhir selesai 25 detik SEBELUM akhir menurut PDT.
  const selesai = Date.parse("2026-10-24T10:23:20.078Z");
  const hasil = await luruskanPdt(PLAYLIST, async (nama) => {
    assert.equal(nama, "seg_000277.ts");
    return selesai;
  });
  const [a, b] = pdtDari(hasil);
  assert.equal(b + 1500, selesai, "akhir segmen terakhir = saat berkasnya selesai");
  assert.equal(b - a, 1000, "jarak antarsegmen tidak berubah");
  // Selain baris PDT, isi playlist sama persis.
  const tanpaPdt = (s) => s.split("\n").filter((l) => !l.startsWith("#EXT-X-PROGRAM-DATE-TIME:"));
  assert.deepEqual(tanpaPdt(hasil), tanpaPdt(PLAYLIST));
});

test("tanpa bukti waktu, playlist tidak diubah", async () => {
  assert.equal(await luruskanPdt(PLAYLIST, async () => null), PLAYLIST);
  const tanpaPdt = PLAYLIST.split("\n").filter((l) => !l.startsWith("#EXT-X-PROGRAM")).join("\n");
  assert.equal(await luruskanPdt(tanpaPdt, async () => Date.now()), tanpaPdt);
  assert.equal(await luruskanPdt("#EXTM3U\n", async () => Date.now()), "#EXTM3U\n");
});

test("segmen terakhir tanpa PDT tidak memakai PDT segmen sebelumnya", () => {
  const raw = [
    "#EXTINF:1.0,", "#EXT-X-PROGRAM-DATE-TIME:2026-10-24T10:00:00.000Z", "a.ts",
    "#EXTINF:1.0,", "b.ts",
  ].join("\n");
  assert.equal(segmenTerakhir(raw), null);
});

test("geser nol mengembalikan teks yang sama", () => {
  assert.equal(geserPdt(PLAYLIST, 0), PLAYLIST);
  assert.equal(geserPdt(PLAYLIST, NaN), PLAYLIST);
});
