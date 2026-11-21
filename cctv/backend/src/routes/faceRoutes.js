import { Router } from "express";
import { detectFaces, faceUnavailableReason } from "../core/faceDetector.js";
import {
  addSample, deletePerson, listPeople, matchThreshold, upsertPerson,
} from "../services/faceRegistry.js";
import { requirePermission } from "../middleware/authMiddleware.js";

export const faceRoutes = Router();

/** Ubah gambar dalam bentuk data URL / base64 menjadi Buffer. */
function imageBufferFrom(body) {
  const raw = String(body?.image || "");
  if (!raw) return null;
  const base64 = raw.startsWith("data:") ? raw.slice(raw.indexOf(",") + 1) : raw;
  try {
    const buf = Buffer.from(base64, "base64");
    // Tolak isi yang jelas bukan JPEG/PNG sebelum diberikan ke model.
    const isJpeg = buf[0] === 0xff && buf[1] === 0xd8;
    const isPng = buf[0] === 0x89 && buf[1] === 0x50;
    return buf.length > 512 && (isJpeg || isPng) ? buf : null;
  } catch {
    return null;
  }
}

/** Status ketersediaan model wajah — supaya UI bisa jujur saat fitur mati. */
faceRoutes.get("/status", (_req, res) => {
  const reason = faceUnavailableReason();
  res.json({
    available: !reason,
    reason: reason || null,
    matchThreshold: matchThreshold(),
  });
});

faceRoutes.get("/", async (_req, res, next) => {
  try { res.json(await listPeople()); } catch (err) { next(err); }
});

/**
 * Ambil descriptor dari sebuah foto, tanpa menyimpannya.
 *
 * Dipakai layar pendaftaran untuk memeriksa foto SEBELUM disimpan: wajah tidak
 * ketemu atau malah ada dua orang di foto adalah hal yang lebih baik diketahui
 * saat itu juga daripada setelah tersimpan dan gagal mengenali.
 */
faceRoutes.post("/analyze", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    const buffer = imageBufferFrom(req.body);
    if (!buffer) return res.status(400).json({ error: "Gambar tidak sah (harus JPEG atau PNG)" });

    const reason = faceUnavailableReason();
    if (reason) return res.status(503).json({ error: `Model wajah tidak tersedia: ${reason}` });

    const faces = await detectFaces(buffer, { withDescriptors: true, minScore: 0.4 });
    if (faces === null) {
      return res.status(503).json({ error: "Pendeteksi wajah sedang sibuk, coba lagi sebentar" });
    }
    res.json({
      faces: faces.map((f) => ({ box: f.box, score: f.score, descriptor: f.descriptor })),
    });
  } catch (err) { next(err); }
});

faceRoutes.post("/", requirePermission("canEditCamera"), async (req, res, next) => {
  try { res.status(201).json(await upsertPerson(req.body)); } catch (err) { next(err); }
});

faceRoutes.put("/:id", requirePermission("canEditCamera"), async (req, res, next) => {
  try { res.json(await upsertPerson(req.body, req.params.id)); } catch (err) { next(err); }
});

/** Tambah satu contoh wajah pada orang yang sudah terdaftar. */
faceRoutes.post("/:id/samples", requirePermission("canEditCamera"), async (req, res, next) => {
  try { res.json(await addSample(req.params.id, req.body?.descriptor)); } catch (err) { next(err); }
});

faceRoutes.delete("/:id", requirePermission("canEditCamera"), async (req, res, next) => {
  try {
    const ok = await deletePerson(req.params.id);
    if (!ok) return res.status(404).json({ error: "Orang tidak ditemukan" });
    res.json({ deleted: true });
  } catch (err) { next(err); }
});
