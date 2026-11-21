import test from "node:test";
import assert from "node:assert/strict";
import http from "node:http";
import { WebSocketServer, WebSocket } from "ws";
import { responsDariSoket } from "../src/stream/soketRealtime.js";

/* Pasangan WebSocket sungguhan lewat localhost: sisi server dibungkus adaptor. */
async function pasangan() {
  const server = http.createServer();
  const wss = new WebSocketServer({ server, perMessageDeflate: false });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const sisiServer = new Promise((r) => wss.once("connection", r));
  const klien = new WebSocket(`ws://127.0.0.1:${server.address().port}`);
  const diterima = [];
  klien.on("message", (data) => diterima.push(Buffer.from(data)));
  await new Promise((r) => klien.once("open", r));
  const ws = await sisiServer;
  const tutup = async () => { klien.terminate(); for (const c of wss.clients) c.terminate(); wss.close(); server.closeAllConnections?.(); await new Promise((r) => server.close(r)); };
  return { ws, klien, diterima, tutup };
}

test("adaptor: byte yang ditulis tiba utuh dan berurutan sebagai pesan biner", async () => {
  const { ws, diterima, tutup } = await pasangan();
  const res = responsDariSoket(ws);
  const potongan = [Buffer.from("ftypmoov"), Buffer.alloc(5000, 7), Buffer.from("moofmdat")];
  for (const p of potongan) res.write(p);
  await new Promise((r) => setTimeout(r, 200));
  assert.deepEqual(Buffer.concat(diterima), Buffer.concat(potongan));
  assert.equal(res.writableEnded, false);
  await tutup();
});

test("adaptor: penonton menutup -> 'close' terpanggil dan penulisan berikutnya diabaikan", async () => {
  const { ws, klien, tutup } = await pasangan();
  const res = responsDariSoket(ws);
  let ditutup = false;
  res.on("close", () => { ditutup = true; });
  klien.close();
  await new Promise((r) => setTimeout(r, 200));
  assert.equal(ditutup, true);
  assert.equal(res.writableEnded, true);
  assert.equal(res.destroyed, true);
  assert.doesNotThrow(() => res.write(Buffer.from("x")));
  await tutup();
});

test("adaptor: end() dari server menutup soket sekali saja", async () => {
  const { ws, klien, tutup } = await pasangan();
  const res = responsDariSoket(ws);
  const kode = new Promise((r) => klien.once("close", (c) => r(c)));
  res.end();
  res.end();
  assert.equal(await kode, 1000);
  assert.equal(res.writableEnded, true);
  await tutup();
});

test("adaptor: writableLength mencerminkan antrean kirim (dasar pembuangan fragmen penonton lambat)", async () => {
  const { ws, klien, tutup } = await pasangan();
  const res = responsDariSoket(ws);
  assert.equal(res.writableLength, 0);
  // Penonton berhenti membaca: antrean kirim harus menumpuk, bukan hilang.
  klien._socket.pause();
  for (let i = 0; i < 16; i++) res.write(Buffer.alloc(4 * 1024 * 1024));
  await new Promise((r) => setTimeout(r, 300));
  assert.ok(res.writableLength > 0, `antrean ${res.writableLength}`);
  await tutup();
});
