import { Router } from "express";
import { createInitialAdmin, setupStatus } from "../services/userService.js";
import { auditRequest } from "../modules/audit/auditService.js";
import { config } from "../core/config.js";
import { bacaAuth } from "../middleware/authMiddleware.js";
import { isSsoPayload } from "../core/ssoAuth.js";

export const setupRoutes = Router();

setupRoutes.get("/status", async (_req, res, next) => {
  try {
    /* `required` hanya informasi untuk UI lokal; API tidak pernah diblokir
       oleh setup — token SSO billing langsung bisa dipakai. */
    res.json({ ...(await setupStatus()), ssoOnly: config.setupRequiresSso });
  } catch (error) {
    next(error);
  }
});

setupRoutes.post("/admin", async (req, res, next) => {
  try {
    /*
      Di stack billing tidak ada akun lokal, jadi setup wizard akan terbuka
      selamanya: siapa pun yang mencapai /cctv-engine bisa menjadi admin mesin.
      Dengan SETUP_REQUIRES_SSO=true, akun darurat pertama hanya bisa dibuat
      oleh admin billing (token SSO admin).
    */
    if (config.setupRequiresSso) {
      const hasil = await bacaAuth(req);
      if (hasil.error || !isSsoPayload(hasil.auth) || hasil.auth.role !== "admin") {
        return res.status(403).json({ error: "Setup akun lokal hanya lewat admin billing (SSO)" });
      }
      req.auth = hasil.auth;
    }
    const result = await createInitialAdmin(req.body);
    await auditRequest(req, {
      actor: result.user,
      action: "auth.setup",
      outcome: "success",
      target: { type: "user", id: result.user.id, label: result.user.username },
    });
    res.status(201).json(result);
  } catch (error) {
    await auditRequest(req, {
      actor: { username: String(req.body?.username || "anonymous") },
      action: "auth.setup",
      outcome: "failure",
      target: { type: "user", label: String(req.body?.username || "") },
      details: { error: error?.message || "Setup gagal" },
    });
    next(error);
  }
});
