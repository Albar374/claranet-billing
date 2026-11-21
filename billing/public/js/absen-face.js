/*
 * Modul Absensi — perekaman & verifikasi wajah di browser (face-api.js).
 * Port dari face_bridge Pandawa HR: deteksi wajah, liveness (kedip + gerak kepala),
 * lalu ambil descriptor 128-d. Pencocokan wajah dilakukan di server.
 *
 *   AbsenFace.capture({ mode: 'enroll' | 'scan', sampleCount: 3 })
 *     → Promise<{ descriptor, detectionScore, livenessScore, livenessPassed, descriptorModel, samples }>
 */
(function () {
  const DESCRIPTOR_MODEL = 'face-api-js-v1';
  const DEFAULT_MODEL_URL = (document.querySelector('meta[name="face-model-url"]') || {}).content || '/lib/face-api/models';

  let modelsReady = false;
  let modelPromise = null;
  let activeStream = null;

  function assertFaceApi() {
    if (!window.faceapi) throw new Error('Library face-api.js belum dimuat. Muat ulang halaman lalu coba lagi.');
  }

  function ensureReady(modelUrl) {
    assertFaceApi();
    if (modelsReady) return Promise.resolve(true);
    if (modelPromise) return modelPromise;
    const url = (modelUrl || DEFAULT_MODEL_URL).replace(/\/$/, '');
    modelPromise = Promise.all([
      faceapi.nets.tinyFaceDetector.loadFromUri(url),
      faceapi.nets.faceLandmark68Net.loadFromUri(url),
      faceapi.nets.faceRecognitionNet.loadFromUri(url),
    ]).then(() => { modelsReady = true; return true; })
      .catch((e) => { modelPromise = null; throw new Error((e && e.message) || 'Model face recognition gagal dimuat.'); });
    return modelPromise;
  }

  function stopStream() {
    if (!activeStream) return;
    activeStream.getTracks().forEach((t) => t.stop());
    activeStream = null;
  }

  const dist = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
  const ear = (p) => (dist(p[1], p[5]) + dist(p[2], p[4])) / (2 * dist(p[0], p[3]));
  const clamp = (v, lo, hi) => Math.min(Math.max(v, lo), hi);

  function createOverlay(mode, sampleCount) {
    const el = document.createElement('div');
    el.className = 'absen-face-overlay';
    el.innerHTML = `
      <style>
        .absen-face-overlay{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(15,23,42,.6);font-family:inherit}
        .absen-face-card{width:min(920px,100%);max-height:100%;overflow:auto;background:#fff;border-radius:16px;box-shadow:0 25px 50px -12px rgba(0,0,0,.35);display:grid;grid-template-columns:minmax(0,1.25fr) minmax(250px,.75fr)}
        .absen-face-video{position:relative;background:#0f172a;aspect-ratio:4/3;border-radius:16px 0 0 16px;overflow:hidden}
        .absen-face-video video{width:100%;height:100%;object-fit:cover;transform:scaleX(-1)}
        .absen-face-frame{position:absolute;inset:12% 20%;border:3px solid rgba(255,255,255,.55);border-radius:50% / 42%;transition:border-color .2s}
        .absen-face-frame.ok{border-color:#22c55e;box-shadow:0 0 0 9999px rgba(15,23,42,.25)}
        .absen-face-side{padding:20px;display:flex;flex-direction:column;gap:14px}
        .absen-face-title{margin:0;font-size:18px;font-weight:700;color:#1f2937}
        .absen-face-sub{margin:0;font-size:13px;color:#6b7280;line-height:1.5}
        .absen-face-steps{display:grid;gap:8px}
        .absen-face-step{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:10px;background:#f3f4f6;color:#6b7280;font-size:13px;font-weight:500}
        .absen-face-step i{width:16px;text-align:center}
        .absen-face-step.done{background:#ecfdf5;color:#047857}
        .absen-face-msg{font-size:13px;color:#374151;min-height:38px;line-height:1.5;padding:10px 12px;border-radius:10px;background:#eff6ff;border:1px solid #dbeafe}
        .absen-face-actions{display:flex;gap:8px;margin-top:auto}
        .absen-face-actions button{flex:1;border:0;border-radius:10px;padding:11px 14px;font-size:14px;font-weight:600;cursor:pointer}
        .absen-face-primary{background:#1d4ed8;color:#fff}
        .absen-face-primary:disabled{background:#cbd5e1;color:#fff;cursor:not-allowed}
        .absen-face-secondary{background:#fff;color:#4b5563;border:1px solid #d1d5db !important}
        @media (max-width:760px){.absen-face-card{grid-template-columns:1fr}.absen-face-video{aspect-ratio:3/4;border-radius:16px 16px 0 0}}
      </style>
      <div class="absen-face-card">
        <div class="absen-face-video"><video autoplay muted playsinline></video><div class="absen-face-frame"></div></div>
        <div class="absen-face-side">
          <div>
            <h2 class="absen-face-title">${mode === 'enroll' ? 'Rekam Wajah' : 'Verifikasi Wajah'}</h2>
            <p class="absen-face-sub">${mode === 'enroll' ? 'Ambil beberapa sampel wajah di tempat dengan cahaya cukup.' : 'Selesaikan pemeriksaan liveness, lalu kirim absensi.'}</p>
          </div>
          <div class="absen-face-steps">
            <div class="absen-face-step" data-step="face"><i class="fas fa-user"></i><span>Wajah terdeteksi</span></div>
            <div class="absen-face-step" data-step="blink"><i class="fas fa-eye"></i><span>Kedipan terdeteksi</span></div>
            <div class="absen-face-step" data-step="head"><i class="fas fa-arrows-left-right"></i><span>Gerakkan kepala sedikit</span></div>
            <div class="absen-face-step" data-step="sample"><i class="fas fa-camera"></i><span>Sampel 0/${sampleCount}</span></div>
          </div>
          <div class="absen-face-msg">Memuat kamera...</div>
          <div class="absen-face-actions">
            <button type="button" class="absen-face-secondary">Batal</button>
            <button type="button" class="absen-face-primary" disabled>Ambil sampel</button>
          </div>
        </div>
      </div>`;
    document.body.appendChild(el);
    return el;
  }

  async function waitForVideo(video) {
    if (video.readyState >= 2) return;
    await new Promise((resolve, reject) => {
      const timer = setTimeout(() => reject(new Error('Video kamera terlalu lama dimuat.')), 10000);
      const done = () => { clearTimeout(timer); resolve(); };
      video.addEventListener('loadeddata', done, { once: true });
      video.addEventListener('canplay', done, { once: true });
      video.addEventListener('error', () => reject(new Error('Video kamera gagal dimuat.')), { once: true });
    });
  }

  async function capture(options) {
    options = options || {};
    const mode = options.mode || 'scan';
    const sampleCount = Math.max(1, Math.min(Number(options.sampleCount || 1), 10));

    if (!window.isSecureContext) {
      throw new Error('Kamera hanya bisa dipakai lewat HTTPS. Buka portal ini menggunakan alamat https://');
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      throw new Error('Browser belum mendukung akses kamera.');
    }

    const overlay = createOverlay(mode, sampleCount);
    const video = overlay.querySelector('video');
    const frame = overlay.querySelector('.absen-face-frame');
    const primary = overlay.querySelector('.absen-face-primary');
    const cancel = overlay.querySelector('.absen-face-secondary');
    const message = overlay.querySelector('.absen-face-msg');
    const sampleLabel = overlay.querySelector('[data-step="sample"] span');
    const steps = {};
    overlay.querySelectorAll('[data-step]').forEach((s) => { steps[s.dataset.step] = s; });

    let active = true, lastDetection = null, faceDetected = false, blinkDetected = false, headMoved = false;
    let baseline = null, closedFrames = 0, primed = false;
    const samples = [];

    function updateUi() {
      steps.face.classList.toggle('done', faceDetected);
      steps.blink.classList.toggle('done', blinkDetected);
      steps.head.classList.toggle('done', headMoved);
      steps.sample.classList.toggle('done', samples.length >= sampleCount);
      sampleLabel.textContent = `Sampel ${samples.length}/${sampleCount}`;
      frame.classList.toggle('ok', faceDetected);
      const ready = faceDetected && blinkDetected && headMoved;
      primary.disabled = !ready;
      primary.textContent = mode === 'enroll' ? `Ambil sampel ${Math.min(samples.length + 1, sampleCount)}` : 'Gunakan untuk absensi';
      if (!faceDetected) message.textContent = 'Arahkan wajah ke dalam bingkai kamera.';
      else if (!blinkDetected) message.textContent = 'Kedipkan mata sekali, lalu buka lagi.';
      else if (!headMoved) message.textContent = 'Gerakkan kepala sedikit ke kanan atau kiri.';
      else message.textContent = mode === 'enroll' ? 'Liveness selesai. Ambil sampel wajah.' : 'Liveness selesai. Absensi siap dikirim.';
    }

    function updateBlink(l, r) {
      const avg = (l + r) / 2;
      const base = baseline ?? avg;
      const close = clamp(base * 0.82, 0.14, 0.24);
      const reopen = clamp(Math.max(close + 0.018, base * 0.9), close + 0.018, 0.36);
      if (!primed && avg > close) baseline = baseline === null ? avg : base * 0.9 + avg * 0.1;
      if (avg <= close) { closedFrames += 1; primed = true; return; }
      if (primed && avg >= reopen) {
        if (closedFrames >= 1) blinkDetected = true;
        closedFrames = 0; primed = false;
      }
    }

    async function monitor() {
      while (active) {
        try {
          const det = await faceapi.detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.5 }))
            .withFaceLandmarks().withFaceDescriptor();
          if (!active) return;
          lastDetection = det;
          faceDetected = Boolean(det);
          if (det) {
            updateBlink(ear(det.landmarks.getLeftEye()), ear(det.landmarks.getRightEye()));
            const nose = det.landmarks.getNose();
            const jaw = det.landmarks.getJawOutline();
            if (Math.abs(nose[3].x - jaw[8].x) > 8) headMoved = true;
          }
          updateUi();
        } catch (_) { /* frame berikutnya akan mencoba lagi */ }
        await new Promise((r) => setTimeout(r, 120));
      }
    }

    try {
      message.textContent = 'Memuat model pengenal wajah...';
      await ensureReady(options.modelUrl);
      message.textContent = 'Meminta izin kamera...';
      activeStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
      video.srcObject = activeStream;
      await video.play();
      await waitForVideo(video);
    } catch (e) {
      overlay.remove();
      stopStream();
      const name = e && e.name;
      throw new Error(name === 'NotAllowedError' ? 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser.' : ((e && e.message) || 'Kamera tidak dapat diakses.'));
    }

    updateUi();
    monitor();

    return new Promise((resolve, reject) => {
      function cleanup() { active = false; stopStream(); overlay.remove(); }

      cancel.addEventListener('click', () => { cleanup(); reject(new Error('Proses rekam wajah dibatalkan.')); });

      primary.addEventListener('click', async () => {
        try {
          if (!(faceDetected && blinkDetected && headMoved)) return;
          const det = lastDetection || await faceapi.detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({ inputSize: 320 }))
            .withFaceLandmarks().withFaceDescriptor();
          if (!det) throw new Error('Wajah tidak terdeteksi. Dekatkan kamera dan tambah pencahayaan.');

          const sample = {
            descriptor: Array.from(det.descriptor),
            confidence: Number(det.detection.score || 0),
            livenessScore: 1,
            descriptorModel: DESCRIPTOR_MODEL,
            createdAt: new Date().toISOString(),
          };
          samples.push(sample);
          updateUi();

          if (samples.length >= sampleCount) {
            cleanup();
            resolve({
              descriptor: sample.descriptor,
              detectionScore: sample.confidence,
              livenessScore: 1,
              livenessPassed: true,
              descriptorModel: DESCRIPTOR_MODEL,
              samples,
            });
          } else {
            // Sampel berikutnya wajib kedip & gerak lagi agar variasinya cukup.
            blinkDetected = false; headMoved = false; primed = false; closedFrames = 0;
            updateUi();
          }
        } catch (e) {
          message.textContent = (e && e.message) || 'Gagal mengambil sampel wajah.';
        }
      });
    });
  }

  window.AbsenFace = { ensureReady, capture, DESCRIPTOR_MODEL };
})();
