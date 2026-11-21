import test from "node:test";
import assert from "node:assert/strict";
import { hashPassword, verifyPassword, isHashed, needsRehash } from "../src/core/passwordHash.js";

test("sandi yang benar terverifikasi, yang salah tidak", async () => {
  const hash = await hashPassword("admin123");
  assert.equal(await verifyPassword("admin123", hash), true);
  assert.equal(await verifyPassword("admin124", hash), false);
  assert.equal(await verifyPassword("", hash), false);
  assert.equal(await verifyPassword("ADMIN123", hash), false);
});

test("hash tidak memuat sandinya", async () => {
  const hash = await hashPassword("sandi-rahasia-sekali");
  assert.ok(!hash.includes("sandi-rahasia-sekali"));
  assert.ok(isHashed(hash));
});

test("sandi sama menghasilkan hash berbeda karena salt acak", async () => {
  const a = await hashPassword("sama");
  const b = await hashPassword("sama");
  assert.notEqual(a, b, "salt harus acak, kalau tidak hash bisa dibandingkan antar akun");
  assert.equal(await verifyPassword("sama", a), true);
  assert.equal(await verifyPassword("sama", b), true);
});

test("sandi polos warisan masih diterima selama masa perpindahan", async () => {
  // Tanpa ini, setiap pengguna di users.json langsung terkunci di luar.
  assert.equal(await verifyPassword("admin123", "admin123"), true);
  assert.equal(await verifyPassword("salah", "admin123"), false);
  assert.equal(needsRehash("admin123"), true);
});

test("hash dengan skema sekarang tidak perlu ditulis ulang", async () => {
  assert.equal(needsRehash(await hashPassword("x")), false);
});

test("nilai tersimpan yang rusak ditolak, tidak dianggap cocok", async () => {
  for (const rusak of ["scrypt$", "scrypt$1$2$3", "scrypt$16384$8$1$$", "scrypt$a$b$c$d$e"]) {
    assert.equal(await verifyPassword("apa pun", rusak), false, rusak);
  }
});

test("nilai tersimpan kosong atau bukan string selalu ditolak", async () => {
  for (const kosong of ["", null, undefined, 0, {}, []]) {
    assert.equal(await verifyPassword("admin123", kosong), false, String(kosong));
  }
});

test("parameter di luar batas tidak membuat proses jatuh", async () => {
  // N raksasa akan melewati maxmem; harus ditolak rapi, bukan melempar.
  assert.equal(await verifyPassword("x", "scrypt$1048576$32$16$AAAA$AAAA"), false);
});

test("menolak membuat hash dari sandi kosong", async () => {
  await assert.rejects(hashPassword(""), /sandi kosong/);
  await assert.rejects(hashPassword(null), /sandi kosong/);
});

test("sandi polos yang panjangnya beda tidak bikin timingSafeEqual melempar", async () => {
  // timingSafeEqual menolak buffer beda panjang; jalur warisan harus tahan itu.
  assert.equal(await verifyPassword("pendek", "jauh-lebih-panjang-sekali"), false);
  assert.equal(await verifyPassword("jauh-lebih-panjang-sekali", "pendek"), false);
});

test("sandi dengan unicode dan spasi tetap bekerja", async () => {
  const aneh = "sandi dengan spasi & émoji 🔐";
  const hash = await hashPassword(aneh);
  assert.equal(await verifyPassword(aneh, hash), true);
  assert.equal(await verifyPassword("sandi dengan spasi & émoji", hash), false);
});
