import test from "node:test";
import assert from "node:assert/strict";
import {
  deriveSubPath,
  pathForProfile,
  normalizeStreamProfile,
  buildSourceUrl,
  normalizeCamera,
} from "../src/core/cctv.js";
import { buildFmp4Args } from "../src/stream/ffmpegArgs.js";
import { defaultGroupSettings, normalizeGroup } from "../src/services/groupService.js";

test("path sub-stream diturunkan sesuai pola tiap merek", () => {
  // Hikvision: digit terakhir ID stream menandai profil.
  assert.equal(deriveSubPath("/Streaming/Channels/101"), "/Streaming/Channels/102");
  assert.equal(deriveSubPath("/Streaming/Channels/1201"), "/Streaming/Channels/1202");
  assert.equal(deriveSubPath("/Streaming/Channels/1501"), "/Streaming/Channels/1502");

  // Dahua/Imou: subtype 0 = main, 1 = sub.
  assert.equal(
    deriveSubPath("/cam/realmonitor?channel=1&subtype=0"),
    "/cam/realmonitor?channel=1&subtype=1",
  );
  // Parameter lain di belakang harus ikut utuh.
  assert.equal(
    deriveSubPath("/cam/realmonitor?channel=1&subtype=0&unicast=true&proto=Onvif"),
    "/cam/realmonitor?channel=1&subtype=1&unicast=true&proto=Onvif",
  );
});

test("pola yang tidak dikenali mengembalikan null, bukan tebakan", () => {
  /* Menebak akan menghasilkan URL yang salah dan kamera tampak mati. Lebih
     baik pemanggil tetap memakai main-stream. */
  assert.equal(deriveSubPath("/live/stream1"), null);
  assert.equal(deriveSubPath("/h264Preview_01_main"), null);
  assert.equal(deriveSubPath(""), null);
  assert.equal(deriveSubPath(undefined), null);
  // Path yang SUDAH menunjuk sub-stream tidak boleh diutak-atik lagi.
  assert.equal(deriveSubPath("/Streaming/Channels/102"), null);
});

test("subPath yang diisi manual menang atas penurunan otomatis", () => {
  const cam = {
    sourcePath: "/Streaming/Channels/101",
    subPath: "/live/lowres",
  };
  assert.equal(pathForProfile(cam, "sub"), "/live/lowres");
  // Main tetap memakai sourcePath apa pun isi subPath.
  assert.equal(pathForProfile(cam, "main"), "/Streaming/Channels/101");
});

test("profil tak dikenal jatuh ke main, bukan error", () => {
  assert.equal(normalizeStreamProfile("sub"), "sub");
  assert.equal(normalizeStreamProfile("SUB"), "sub");
  assert.equal(normalizeStreamProfile("main"), "main");
  assert.equal(normalizeStreamProfile("ngawur"), "main");
  assert.equal(normalizeStreamProfile(undefined), "main");
});

test("URL dibangun sesuai profil yang diminta", () => {
  const cam = normalizeCamera({
    name: "N", ip: "10.0.0.5", sourceType: "RTSP", username: "u", password: "p",
    sourcePath: "/Streaming/Channels/1201",
  }, {});
  assert.match(buildSourceUrl(cam, { profile: "sub" }), /\/Streaming\/Channels\/1202$/);
  assert.match(buildSourceUrl(cam, { profile: "main" }), /\/Streaming\/Channels\/1201$/);
  // Tanpa profil: persis seperti perilaku sebelum fitur ini ada.
  assert.match(buildSourceUrl(cam), /\/Streaming\/Channels\/1201$/);
});

test("codec sub-stream dinilai terpisah dari main", () => {
  /* Pada salah satu kamera di lapangan main-nya H.265 sementara sub-nya
     H.264. Kalau codec main dipakai sebagai acuan, sub yang sebenarnya cukup
     disalin akan ikut dienkode ulang tanpa alasan. */
  const cam = normalizeCamera({
    name: "N", ip: "10.0.0.5", sourceType: "RTSP",
    sourcePath: "/Streaming/Channels/101",
    videoCodec: "hevc", subVideoCodec: "h264", hlsMode: "copy",
  }, {});

  const sub = buildFmp4Args({ camera: cam, profile: "sub" }).join(" ");
  assert.ok(sub.includes("-c:v copy"), "sub H.264 cukup disalin");
  assert.ok(!sub.includes("libx264"));

  const main = buildFmp4Args({ camera: cam, profile: "main" }).join(" ");
  assert.ok(main.includes("libx264"), "main H.265 harus dienkode ulang");
});

test("setelan grup: grid memakai sub, tampilan tunggal memakai main", () => {
  /* Pemisahan inilah yang menentukan lancar-tidaknya dashboard: di grid ada
     banyak kamera yang harus didekode bersamaan, saat dibuka besar hanya satu. */
  const d = defaultGroupSettings("Kantor");
  assert.equal(d.gridProfile, "sub");
  assert.equal(d.singleProfile, "main");
  assert.equal(d.name, "Kantor");
});

test("setelan grup menolak nilai yang tidak sah tanpa gagal", () => {
  const g = normalizeGroup({ name: "  Gudang  ", gridProfile: "ngawur", singleProfile: "sub" });
  assert.equal(g.name, "Gudang");
  assert.equal(g.gridProfile, "main", "nilai tak dikenal jatuh ke main");
  assert.equal(g.singleProfile, "sub", "pilihan sah dihormati");
  assert.ok(g.updatedAt);
});
