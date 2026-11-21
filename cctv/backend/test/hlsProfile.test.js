import test from "node:test";
import assert from "node:assert/strict";
import { profileForStart, needsProfileRestart } from "../src/core/hlsProfile.js";

test("tanpa preferensi, sesi dimulai di main seperti sebelumnya", () => {
  assert.equal(profileForStart(), "main");
  assert.equal(profileForStart({}), "main");
  assert.equal(profileForStart({ preferProfile: "main" }), "main");
});

test("preferensi sub dituruti selama belum pernah gagal", () => {
  assert.equal(profileForStart({ preferProfile: "sub" }), "sub");
  assert.equal(profileForStart({ preferProfile: "sub", subFailed: false }), "sub");
});

test("kamera yang substream-nya terbukti gagal kembali ke main", () => {
  // Tanpa ini, kamera tanpa kanal sub kehilangan deteksi sepenuhnya, bukan
  // sekadar berjalan lebih berat.
  assert.equal(profileForStart({ preferProfile: "sub", subFailed: true }), "main");
});

test("nilai profil yang aneh tidak pernah menghasilkan sub", () => {
  for (const aneh of [null, undefined, "", "SUBB", "utama", 0, 1, {}, []]) {
    assert.equal(profileForStart({ preferProfile: aneh }), "main", String(aneh));
  }
});

test("penulisan huruf besar tetap dikenali sebagai sub", () => {
  assert.equal(profileForStart({ preferProfile: "SUB" }), "sub");
  assert.equal(profileForStart({ preferProfile: "Sub" }), "sub");
});

test("naik dari sub ke main memicu restart", () => {
  assert.equal(needsProfileRestart("sub", "main"), true);
});

test("turun dari main ke sub TIDAK memicu restart", () => {
  // Inilah yang mencegah penonton dan deteksi latar saling membongkar sesi.
  assert.equal(needsProfileRestart("main", "sub"), false);
});

test("profil yang sama tidak pernah memicu restart", () => {
  assert.equal(needsProfileRestart("main", "main"), false);
  assert.equal(needsProfileRestart("sub", "sub"), false);
});

test("sesi lama tanpa catatan profil dianggap main, jadi tidak direstart", () => {
  // Sesi yang sudah hidup sebelum pembaruan ini tidak punya `session.profile`.
  assert.equal(needsProfileRestart(undefined, "main"), false);
  assert.equal(needsProfileRestart(null, "sub"), false);
});

test("peralihan tidak bisa berosilasi: sekali di main, tetap di main", () => {
  /*
    Mensimulasikan selang-seling permintaan penonton (main) dan pemeriksa
    deteksi (sub) pada satu sesi. Setelah naik ke main, tidak boleh ada
    permintaan berikutnya yang memicu restart lagi.
  */
  let profil = "sub";
  let jumlahRestart = 0;
  for (const diminta of ["main", "sub", "main", "sub", "sub", "main"]) {
    if (needsProfileRestart(profil, diminta)) {
      jumlahRestart += 1;
      profil = diminta;
    }
  }
  assert.equal(jumlahRestart, 1, "hanya satu kali naik, lalu tidak pernah lagi");
  assert.equal(profil, "main");
});
