import path from "node:path";
import { JsonStore } from "../core/jsonStore.js";
import { config } from "../core/config.js";

/*
  Preferensi (kamera yang disematkan) untuk akun SSO billing.

  Akun SSO tidak ada di users.json, jadi preferensinya disimpan terpisah,
  dikunci dengan `sub` token (mis. "billing-12").
*/
const store = new JsonStore(path.join(config.dataDir, "sso-preferences.json"), {});

function normalize(value) {
  const pinnedCameraIds = Array.isArray(value?.pinnedCameraIds)
    ? [...new Set(value.pinnedCameraIds
      .filter((item) => typeof item === "string")
      .map((item) => item.trim())
      .filter(Boolean))]
      .slice(0, 500)
    : [];
  return { pinnedCameraIds };
}

export async function getSsoPreferences(sub) {
  const data = await store.read();
  return normalize(data?.[String(sub)]);
}

export async function setSsoPreferences(sub, preferences) {
  const saved = normalize(preferences);
  await store.update((data) => ({ ...(data || {}), [String(sub)]: saved }));
  return saved;
}
