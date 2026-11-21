import assert from "node:assert/strict";
import test from "node:test";
import { __testing, normalizeIsapiCodec } from "../src/modules/devices/hikvisionIsapi.js";

const { parseDigestChallenge, buildDigestHeader, streamId, tag } = __testing;

test("tantangan digest diurai termasuk nilai berkoma", () => {
  const c = parseDigestChallenge(
    'Digest realm="DS-7216", qop="auth,auth-int", nonce="abc123", opaque="xyz", stale=FALSE',
  );
  assert.equal(c.realm, "DS-7216");
  assert.equal(c.nonce, "abc123");
  assert.equal(c.opaque, "xyz");
  // qop punya koma di dalam tanda kutip — tidak boleh terpotong saat diurai.
  assert.equal(c.qop, "auth,auth-int");
});

test("header digest memakai qop pertama dan menyertakan nc/cnonce", () => {
  const header = buildDigestHeader({
    challenge: { realm: "r", nonce: "n", qop: "auth,auth-int" },
    username: "admin",
    password: "secret",
    method: "PUT",
    uri: "/ISAPI/Streaming/channels/201",
  });
  assert.match(header, /^Digest /);
  // Koma sesudah "auth" adalah pemisah antar-field header, bukan bagian nilai.
  // Yang penting: "auth-int" dari tantangan TIDAK ikut terbawa.
  assert.equal(/auth-int/.test(header), false, "hanya qop pertama yang dipakai");
  assert.match(header, /qop=auth[,\s]/);
  assert.match(header, /nc=00000001/);
  assert.match(header, /cnonce="[0-9a-f]{16}"/);
  assert.match(header, /uri="\/ISAPI\/Streaming\/channels\/201"/);
  // Password tidak boleh muncul mentah di header.
  assert.equal(/secret/.test(header), false);
});

test("nama codec dari perangkat dinormalkan", () => {
  for (const v of ["H.265", "H265", "hevc", "HEVC"]) assert.equal(normalizeIsapiCodec(v), "hevc");
  for (const v of ["H.264", "H264", "h264"]) assert.equal(normalizeIsapiCodec(v), "h264");
  assert.equal(normalizeIsapiCodec(""), "");
  assert.equal(normalizeIsapiCodec(null), "");
});

test("id stream ISAPI: main 01, sub 02", () => {
  assert.equal(streamId(1), "101");
  assert.equal(streamId(2), "201");
  assert.equal(streamId(2, true), "202");
  assert.equal(streamId(8), "801");
});

test("pembacaan tag XML mengambil nilai yang tepat", () => {
  const xml = "<a><videoCodecType>H.265</videoCodecType><videoResolutionWidth>960</videoResolutionWidth></a>";
  assert.equal(tag(xml, "videoCodecType"), "H.265");
  assert.equal(tag(xml, "videoResolutionWidth"), "960");
  assert.equal(tag(xml, "tidakAda"), null);
});
