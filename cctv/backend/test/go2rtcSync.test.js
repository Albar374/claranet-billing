import assert from "node:assert/strict";
import test from "node:test";
import {
  desiredStreams, findCameraByRtcName, go2rtcStatus, resetGo2rtcState, rtcAuthorizeStatus,
  rtcName, rtcNamesFor, rtcSources, syncGo2rtc, withRtc,
} from "../src/stream/go2rtcSync.js";

const ON = { GO2RTC_URL: "http://go2rtc:1984/" };
const OFF = { GO2RTC_URL: "" };

const hik = {
  id: "cam_abc.1", site: "DVR GRAND", enabled: true, sourceType: "RTSP", ip: "10.0.0.5",
  rtspPort: 554, sourcePath: "/Streaming/Channels/101", username: "admin", password: "p@ss#1",
};
const tanpaSub = { ...hik, id: "x2", sourcePath: "/live" };
const mjpeg = { ...hik, id: "m1", sourceType: "MJPEG" };
const snap = { ...hik, id: "s1", sourceType: "SNAPSHOT" };
const mati = { ...hik, id: "d1", enabled: false };

test("rtcName: karakter asing jadi _, sub diberi akhiran", () => {
  assert.equal(rtcName("cam_abc.1"), "cam_cam_abc_1");
  assert.equal(rtcName("cam_abc.1", "sub"), "cam_cam_abc_1_sub");
  assert.equal(rtcName("a/b c?d", "main"), "cam_a_b_c_d");
  assert.equal(rtcName("A-z_9"), "cam_A-z_9");
});

test("rtc hanya untuk RTSP/ONVIF aktif saat GO2RTC_URL diisi", () => {
  assert.deepEqual(rtcNamesFor(hik, ON), { main: "cam_cam_abc_1", sub: "cam_cam_abc_1_sub" });
  assert.deepEqual(rtcNamesFor(tanpaSub, ON), { main: "cam_x2", sub: "cam_x2" });
  assert.equal(rtcNamesFor({ ...hik, sourceType: "RTSP+ONVIF" }, ON).main, "cam_cam_abc_1");
  for (const c of [mjpeg, snap, mati, { ...hik, ip: "" }]) assert.equal(rtcNamesFor(c, ON), null);
  assert.equal(rtcNamesFor(hik, OFF), null);
  assert.equal(withRtc(mjpeg, ON).rtc, null);
  assert.equal(withRtc(hik, OFF).rtc, null);
});

test("sumber: URL RTSP lengkap kredensial; transcode menambah ffmpeg h264", () => {
  assert.deepEqual(rtcSources(hik), ["rtsp://admin:p%40ss%231@10.0.0.5:554/Streaming/Channels/101"]);
  assert.deepEqual(rtcSources(hik, "sub"), ["rtsp://admin:p%40ss%231@10.0.0.5:554/Streaming/Channels/102"]);
  const t = rtcSources({ ...hik, hlsMode: "transcode" });
  assert.equal(t.length, 2);
  assert.equal(t[1], `ffmpeg:${t[0]}#video=h264`);
  const want = desiredStreams([hik, tanpaSub, mjpeg, mati], ON);
  assert.deepEqual([...want.keys()], ["cam_cam_abc_1", "cam_cam_abc_1_sub", "cam_x2"]);
  assert.equal(desiredStreams([hik], OFF).size, 0);
});

test("authorize: 204 bila berhak, 403 bila tidak/nama asing/WebRTC mati", () => {
  const cams = [hik, tanpaSub, mjpeg];
  const grand = { role: "viewer", cameraAccess: "selected", allowedGroups: ["DVR GRAND"] };
  const lain = { role: "viewer", cameraAccess: "selected", allowedGroups: ["PATUHA"] };
  assert.equal(rtcAuthorizeStatus(grand, cams, "cam_cam_abc_1", { env: ON }), 204);
  assert.equal(rtcAuthorizeStatus(grand, cams, "cam_cam_abc_1_sub", { env: ON }), 204);
  assert.equal(rtcAuthorizeStatus(lain, cams, "cam_cam_abc_1", { env: ON }), 403);
  assert.equal(rtcAuthorizeStatus({ ...lain, allowedCameras: ["x2"] }, cams, "cam_x2", { env: ON }), 204);
  assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, "cam_m1", { env: ON }), 403); // MJPEG
  assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, "cam_x2_sub", { env: ON }), 403); // tak ada sub
  assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, "rtsp://evil/x", { env: ON }), 403);
  assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, undefined, { env: ON }), 403);
  assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, ["cam_x2", "cam_x2"], { env: ON }), 403);
  assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, "cam_x2", { env: OFF }), 403);
  assert.equal(rtcAuthorizeStatus(undefined, cams, "cam_x2", { env: ON, requireAuth: false }), 204);
  assert.equal(findCameraByRtcName(cams, "cam_x2", ON).id, "x2");
});

function fakeGo2rtc(initial = {}) {
  const streams = { ...initial };
  const calls = [];
  const fetchImpl = async (url, { method }) => {
    const u = new URL(url);
    calls.push({ method, path: u.pathname, query: u.searchParams });
    const ok = (body = "") => ({ ok: true, status: 200, text: async () => body });
    if (u.pathname === "/api") return ok(JSON.stringify({ version: "1.9.15" }));
    if (u.pathname !== "/api/streams") return { ok: false, status: 404, text: async () => "" };
    if (method === "GET") return ok(JSON.stringify(streams));
    if (method === "PUT") { streams[u.searchParams.get("name")] = { producers: [] }; return ok(); }
    if (method === "DELETE") { delete streams[u.searchParams.get("src")]; return ok(); }
    return { ok: false, status: 405, text: async () => "" };
  };
  return { streams, calls, fetchImpl };
}

test("sinkron: PUT yang kurang, lewati yang sama, hapus cam_* basi, biarkan non-cam", async () => {
  resetGo2rtcState();
  const g = fakeGo2rtc({ cam_lama: {}, manual: {} });
  const r1 = await syncGo2rtc([hik, tanpaSub], { env: ON, fetchImpl: g.fetchImpl });
  assert.deepEqual({ put: r1.put, deleted: r1.deleted, ok: r1.ok }, { put: 3, deleted: 1, ok: true });
  assert.deepEqual(Object.keys(g.streams).sort(), ["cam_cam_abc_1", "cam_cam_abc_1_sub", "cam_x2", "manual"]);
  const put = g.calls.find((c) => c.method === "PUT" && c.query.get("name") === "cam_x2");
  assert.deepEqual(put.query.getAll("src"), ["rtsp://admin:p%40ss%231@10.0.0.5:554/live"]);

  const r2 = await syncGo2rtc([hik, tanpaSub], { env: ON, fetchImpl: g.fetchImpl });
  assert.equal(r2.put, 0);

  // go2rtc restart: stream hilang → didaftarkan ulang.
  delete g.streams.cam_x2;
  const r3 = await syncGo2rtc([hik, tanpaSub], { env: ON, fetchImpl: g.fetchImpl });
  assert.equal(r3.put, 1);

  // Password berubah → PUT ulang.
  const r4 = await syncGo2rtc([hik, { ...tanpaSub, password: "baru" }], { env: ON, fetchImpl: g.fetchImpl });
  assert.equal(r4.put, 1);
});

test("sinkron & status tidak pernah melempar saat go2rtc mati; kredensial tidak bocor", async () => {
  resetGo2rtcState();
  const warn = console.warn;
  const logged = [];
  console.warn = (...a) => logged.push(a.join(" "));
  try {
    const boom = async () => { throw new Error("connect ECONNREFUSED rtsp://admin:rahasia@10.0.0.5/x"); };
    const r = await syncGo2rtc([hik], { env: ON, fetchImpl: boom });
    assert.equal(r.ok, false);
    const st = await go2rtcStatus({ env: ON, fetchImpl: boom });
    assert.equal(st.enabled, true);
    assert.equal(st.online, false);
    assert.ok(!JSON.stringify(st).includes("rahasia"));
    assert.ok(!logged.join("\n").includes("rahasia"));
  } finally {
    console.warn = warn;
  }
  assert.deepEqual(await go2rtcStatus({ env: OFF }), { enabled: false, online: false, version: null, streams: 0 });
  const g = fakeGo2rtc({ cam_a: {}, other: {} });
  const st = await go2rtcStatus({ env: ON, fetchImpl: g.fetchImpl });
  assert.equal(st.online, true);
  assert.equal(st.version, "1.9.15");
  assert.equal(st.streams, 1);
});

test("sumber tak aman (#, spasi, kutip) → tanpa WebRTC", () => {
  for (const bad of [{ sourcePath: "/live#video=copy" }, { sourcePath: "/a b" }, { ip: "10.0.0.5 -i x" }, { subPath: "/s\"x" }]) {
    assert.equal(rtcNamesFor({ ...hik, ...bad }, ON), null, JSON.stringify(bad));
  }
  // Password bebas karakter: di-encode sehingga tetap aman.
  assert.ok(rtcNamesFor({ ...hik, password: "a b#c\"" }, ON));
});

test("tabrakan nama: kamera pertama menang, kamera kedua rtc:null & tidak didaftarkan", async () => {
  resetGo2rtcState();
  const a = { ...tanpaSub, id: "a.b" };
  const b = { ...tanpaSub, id: "a/b" }; // sama-sama cam_a_b
  const want = desiredStreams([a, b], ON);
  assert.deepEqual([...want.keys()], ["cam_a_b"]);
  assert.equal(findCameraByRtcName([a, b], "cam_a_b", ON).id, "a.b");
  const g = fakeGo2rtc();
  const warn = console.warn;
  console.warn = () => {};
  try {
    const r = await syncGo2rtc([a, b], { env: ON, fetchImpl: g.fetchImpl });
    assert.equal(r.collided, 1);
  } finally { console.warn = warn; }
  assert.equal(withRtc(b, ON).rtc, null);
  assert.deepEqual(withRtc(a, ON).rtc, { main: "cam_a_b", sub: "cam_a_b" });
  resetGo2rtcState();
});

test("PUT/DELETE 400 'read-only file system' (config RO) dianggap sukses", async () => {
  resetGo2rtcState();
  const g = fakeGo2rtc({ cam_basi: {} });
  const inner = g.fetchImpl;
  const fetchImpl = async (url, init) => {
    const res = await inner(url, init);
    if (init.method === "PUT" || init.method === "DELETE") {
      return { ok: false, status: 400, text: async () => "open /config/go2rtc.yaml: read-only file system\n" };
    }
    return res;
  };
  const r = await syncGo2rtc([tanpaSub], { env: ON, fetchImpl });
  assert.deepEqual({ ok: r.ok, put: r.put, deleted: r.deleted }, { ok: true, put: 1, deleted: 1 });
  // 400 lain (sumber ditolak) tetap gagal.
  resetGo2rtcState();
  const warn = console.warn;
  console.warn = () => {};
  try {
    const tolak = async (url, init) => (init.method === "PUT"
      ? { ok: false, status: 400, text: async () => "streams: source not supported" }
      : inner(url, init));
    const r2 = await syncGo2rtc([{ ...tanpaSub, id: "z" }], { env: ON, fetchImpl: tolak });
    assert.equal(r2.ok, false);
  } finally { console.warn = warn; }
});

test("authorize menolak src bukan string / bentuk asing", () => {
  const cams = [tanpaSub];
  assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, "cam_x2", { env: ON }), 204);
  for (const bad of [["cam_x2"], { a: 1 }, "cam_x2&dst=y", "CAM_x2", "cam_", " cam_x2"]) {
    assert.equal(rtcAuthorizeStatus({ role: "admin" }, cams, bad, { env: ON }), 403, String(bad));
  }
});
