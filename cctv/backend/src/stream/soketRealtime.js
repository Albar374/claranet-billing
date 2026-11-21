/*
  WebSocket yang berperilaku seperti respons HTTP chunked.

  mseStream menulis fMP4 ke "res" dan hanya memakai write/end, writableEnded,
  destroyed, writableLength, dan on("close"). Dengan adaptor ini sesi ffmpeg
  dan pembagian fragmennya dipakai apa adanya untuk penonton WebSocket —
  termasuk aturan membuang fragmen bagi penonton yang tertinggal, yang
  membaca writableLength (di sini: bufferedAmount soket).
*/
/** Bungkus WebSocket agar berperilaku seperti respons HTTP yang dipakai mseStream. */
export function responsDariSoket(ws) {
  let selesai = false;
  return {
    get writableEnded() { return selesai || ws.readyState !== ws.OPEN; },
    get destroyed() { return ws.readyState === ws.CLOSED; },
    /* Antrean kirim yang belum terkirim — dipakai mseStream untuk membuang
       fragmen bagi penonton yang tertinggal, sama seperti pada HTTP. */
    get writableLength() { return ws.bufferedAmount; },
    write(chunk) {
      if (ws.readyState === ws.OPEN) ws.send(chunk, { binary: true });
      return true;
    },
    end() {
      if (selesai) return;
      selesai = true;
      try { ws.close(1000); } catch { /* sudah tertutup */ }
    },
    on(nama, fn) {
      if (nama === "close") ws.on("close", fn);
      return this;
    },
  };
}

