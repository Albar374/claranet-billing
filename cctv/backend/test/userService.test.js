import assert from "node:assert/strict";
import { mkdtemp, readFile, writeFile } from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import test from "node:test";
import { JsonStore } from "../src/core/jsonStore.js";
import { createUserService } from "../src/modules/users/userService.js";

async function makeService() {
  const dir = await mkdtemp(path.join(os.tmpdir(), "cctv-users-"));
  const file = path.join(dir, "users.json");
  const store = new JsonStore(file, []);
  return { file, service: createUserService({ store }) };
}

test("fresh user storage is empty until the first admin is created", async () => {
  const { service } = await makeService();

  assert.deepEqual(await service.setupStatus(), { required: true });
  assert.deepEqual(await service.listUsers(), []);
});

test("first admin setup is atomic and can only run once", async () => {
  const { service } = await makeService();

  const created = await service.createInitialAdmin({
    username: "owner",
    password: "rahasia-ku",
  });

  assert.equal(created.user.username, "owner");
  assert.equal(created.user.role, "admin");
  assert.equal(created.user.password, undefined);
  assert.equal(typeof created.token, "string");
  assert.deepEqual(await service.setupStatus(), { required: false });

  await assert.rejects(
    service.createInitialAdmin({ username: "other", password: "password" }),
    (error) => error?.status === 409,
  );

  const login = await service.login("owner", "rahasia-ku");
  assert.equal(login.ok, true);
  const operator = await service.createUser({
    username: "operator",
    password: "operator-secret",
    role: "guest",
  });
  assert.equal(operator.username, "operator");
});

test("user responses never expose passwords and blank update preserves the stored password", async () => {
  const { file, service } = await makeService();
  const created = await service.createInitialAdmin({
    username: "admin",
    password: "secret-one",
  });

  const updated = await service.updateUser(created.user.id, {
    username: "admin",
    password: "",
  });
  const stored = JSON.parse(await readFile(file, "utf8"));

  assert.equal(updated.password, undefined);
  assert.equal((await service.listUsers())[0].password, undefined);

  /*
    Yang tersimpan adalah hash, bukan sandinya.

    Tes ini dulu menuntut `stored[0].password === "secret-one"`, yang berarti
    ikut menjamin penyimpanan sandi POLOS. Niat aslinya — update dengan sandi
    kosong tidak boleh menghapus sandi yang sudah ada — tetap diuji di bawah,
    tetapi diungkapkan lewat perilakunya: sandi lama masih bisa dipakai login.
  */
  assert.ok(!stored[0].password.includes("secret-one"), "sandi tidak boleh tersimpan apa adanya");
  assert.ok(stored[0].password.startsWith("scrypt$"), "sandi harus tersimpan sebagai hash");
  assert.equal((await service.login("admin", "secret-one")).ok, true);
});

test("legacy users receive empty preferences and pinned cameras are normalized", async () => {
  const { service } = await makeService();
  const created = await service.createInitialAdmin({
    username: "admin",
    password: "secret-one",
  });

  assert.deepEqual(created.user.preferences, { pinnedCameraIds: [] });

  const updated = await service.updatePreferences(created.user.id, {
    pinnedCameraIds: ["cam-2", "cam-1", "cam-2", "", 42],
  });

  assert.deepEqual(updated.preferences, {
    pinnedCameraIds: ["cam-2", "cam-1"],
  });
  assert.deepEqual((await service.getUserById(created.user.id)).preferences, {
    pinnedCameraIds: ["cam-2", "cam-1"],
  });
});

test("users can change their own password only with the current password", async () => {
  const { service } = await makeService();
  const created = await service.createInitialAdmin({
    username: "admin",
    password: "secret-one",
  });

  await assert.rejects(
    service.changePassword(created.user.id, "wrong-password", "secret-two"),
    (error) => error?.status === 400,
  );

  const changed = await service.changePassword(
    created.user.id,
    "secret-one",
    "secret-two",
  );
  assert.equal(changed.username, "admin");
  assert.equal(changed.password, undefined);
  /*
    `login` MELEMPAR 401 untuk kredensial salah, tidak mengembalikan
    `{ ok: false }`. Rute mengandalkan gaya melempar itu untuk memetakan status
    HTTP, jadi tesnya yang disesuaikan — bukan kontraknya.
  */
  await assert.rejects(
    service.login("admin", "secret-one"),
    (error) => error?.status === 401,
    "sandi lama harus berhenti berlaku setelah diganti",
  );
  assert.equal((await service.login("admin", "secret-two")).ok, true);
});

/*
  PERPINDAHAN DARI SANDI POLOS.

  Inilah jalur yang paling berisiko di dunia nyata: `users.json` di VPS berisi
  sandi polos yang ditulis sebelum hashing ada. Kalau jalur ini salah, tidak
  ada seorang pun bisa masuk ke dashboard setelah pembaruan dipasang, dan
  memulihkannya butuh menyunting berkas pengguna langsung di server.
*/
test("pengguna warisan bersandi polos masih bisa login, dan sandinya ikut ter-hash", async () => {
  const { file, service } = await makeService();
  await writeFile(file, JSON.stringify([{
    id: "u_warisan",
    username: "albar",
    password: "admin123", // polos, seperti di users.json yang sudah ada
    role: "admin",
    active: true,
    permissions: {},
    allowedGroups: [],
    preferences: { pinnedCameraIds: [] },
  }]));

  const hasil = await service.login("albar", "admin123");
  assert.equal(hasil.ok, true, "sandi polos warisan harus masih diterima sekali");
  assert.equal(hasil.user.password, undefined);

  const setelah = JSON.parse(await readFile(file, "utf8"));
  assert.ok(setelah[0].password.startsWith("scrypt$"), "harus ditulis ulang sebagai hash");
  assert.ok(!setelah[0].password.includes("admin123"));

  // Dan sandi yang sama tetap berlaku sesudah ditulis ulang.
  assert.equal((await service.login("albar", "admin123")).ok, true);
  await assert.rejects(service.login("albar", "admin124"), (e) => e?.status === 401);
});

test("sandi salah pada pengguna warisan tetap ditolak tanpa menulis ulang apa pun", async () => {
  const { file, service } = await makeService();
  await writeFile(file, JSON.stringify([{
    id: "u_warisan",
    username: "albar",
    password: "admin123",
    role: "admin",
    active: true,
    permissions: {},
    allowedGroups: [],
    preferences: { pinnedCameraIds: [] },
  }]));

  await assert.rejects(service.login("albar", "salah"), (e) => e?.status === 401);
  const setelah = JSON.parse(await readFile(file, "utf8"));
  assert.equal(setelah[0].password, "admin123", "login gagal tidak boleh mengubah simpanan");
});

test("username yang tidak terdaftar ditolak 401, bukan 404 atau pesan berbeda", async () => {
  // Pesan dan statusnya harus sama dengan sandi salah, supaya tidak
  // memberitahu username mana yang sah.
  const { service } = await makeService();
  await service.createInitialAdmin({ username: "admin", password: "secret-one" });

  const salahSandi = await service.login("admin", "x").catch((e) => e);
  const takAda = await service.login("tidak-ada", "x").catch((e) => e);
  assert.equal(takAda.status, 401);
  assert.equal(takAda.message, salahSandi.message);
});

test("akun nonaktif ditolak 403 walau sandinya benar", async () => {
  const { service } = await makeService();
  const dibuat = await service.createInitialAdmin({ username: "admin", password: "secret-one" });
  await service.updateUser(dibuat.user.id, { active: false });
  await assert.rejects(service.login("admin", "secret-one"), (e) => e?.status === 403);
});

test("admin mereset sandi pengguna lain, dan hasilnya tersimpan sebagai hash", async () => {
  const { file, service } = await makeService();
  await service.createInitialAdmin({ username: "admin", password: "secret-one" });
  const staf = await service.createUser({ username: "staf", password: "awal-123" });

  await service.updateUser(staf.id, { password: "baru-456" });

  const tersimpan = JSON.parse(await readFile(file, "utf8")).find((u) => u.username === "staf");
  assert.ok(tersimpan.password.startsWith("scrypt$"));
  assert.ok(!tersimpan.password.includes("baru-456"));
  assert.equal((await service.login("staf", "baru-456")).ok, true);
  await assert.rejects(service.login("staf", "awal-123"), (e) => e?.status === 401);
});

test("pengguna warisan TANPA id tidak menimpa sandi pengguna lain saat login", async () => {
  /*
    `users.json` lama bisa memuat baris tanpa `id`. Dengan pencocokan id saja,
    `undefined === undefined` cocok untuk setiap baris dan satu login berhasil
    akan menulis hash satu orang ke seluruh daftar — semua orang lain lalu
    terkunci di luar sekaligus.
  */
  const { file, service } = await makeService();
  await writeFile(file, JSON.stringify([
    { username: "albar", password: "admin123", role: "admin", active: true,
      permissions: {}, allowedGroups: [], preferences: { pinnedCameraIds: [] } },
    { username: "operator", password: "operator-99", role: "guest", active: true,
      permissions: {}, allowedGroups: [], preferences: { pinnedCameraIds: [] } },
  ]));

  assert.equal((await service.login("albar", "admin123")).ok, true);

  const setelah = JSON.parse(await readFile(file, "utf8"));
  const albar = setelah.find((u) => u.username === "albar");
  const operator = setelah.find((u) => u.username === "operator");

  assert.ok(albar.password.startsWith("scrypt$"), "yang login ter-hash");
  assert.equal(operator.password, "operator-99", "yang TIDAK login harus utuh");
  assert.equal((await service.login("operator", "operator-99")).ok, true);
});
