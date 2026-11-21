import { listCameras } from "./cameraService.js";
import { startHls, setBackgroundKeepAlive } from "../stream/streamManager.js";
import { planBackgroundStreams } from "../core/backgroundStream.js";
import { config } from "../core/config.js";
import { isSnapshotSource } from "../core/cctv.js";
import { penjagaAutentikasi, kunciPerangkat } from "../core/authBackoff.js";

let monitorInterval = null;

export function startMotionDetectionWorker() {
  if (monitorInterval) return;

  // Run the checker loop every 10 seconds
  monitorInterval = setInterval(() => void checkSmartCameras(), 10000);
  void checkSmartCameras();
  console.log("[Motion Detection] Service initialized successfully.");
}

export function stopMotionDetectionWorker() {
  if (monitorInterval) {
    clearInterval(monitorInterval);
    monitorInterval = null;
  }
  console.log("[Motion Detection] Service stopped.");
}

async function checkSmartCameras() {
  try {
    const cameras = await listCameras({ revealSecret: true });

    const { jaga, lepas } = planBackgroundStreams(cameras, { semua: config.prewarmAllCameras });
    const namaDari = new Map(cameras.map((c) => [c.id, c.name]));

    /*
      Melepas dikerjakan LEBIH DULU, supaya kamera yang tidak lagi perlu
      berhenti sebelum yang baru dinyalakan — beban puncaknya jadi lebih rendah.
    */
    for (const id of lepas) {
      if (setBackgroundKeepAlive(id, false)) {
        console.log(`[Motion Detection] ${namaDari.get(id) || id}: penanda jaga-hidup dilepas, aliran akan berhenti saat menganggur.`);
      }
    }

    for (const id of jaga) {
      try {
        const camera = cameras.find((c) => c.id === id);
        /*
          Perangkat yang sedang menolak kredensial (atau mengunci IP ini) tidak
          dinyalakan ulang tiap 10 detik: sesinya pasti mati tanpa frame, dan
          status kamera hanya berkedip starting/offline. Begitu jedanya habis,
          putaran berikutnya menyalakannya dan satu kanal menguji perangkat.
        */
        if (isSnapshotSource(camera) && penjagaAutentikasi.dalamJeda(kunciPerangkat(camera))) continue;
        const session = await startHls(id, camera.streamType, { preferProfile: "sub" });
        if (session) session.keepAlive = true;
      } catch (err) {
        console.error(`[Motion Detection] HLS failed to start for ${namaDari.get(id) || id}:`, err.message);
      }
    }
  } catch (err) {
    console.error("[Motion Detection] Error in smart camera check loop:", err);
  }
}
