(function () {
  'use strict';
  const MODEL_URL = 'vendor/models';
  const send = (id, payload) => FaceNative.onResult(id, JSON.stringify(payload));

  async function boot() {
    try {
      // WebGL lebih cepat; WebView tanpa GPU jatuh ke CPU.
      try { await faceapi.tf.setBackend('webgl'); await faceapi.tf.ready(); }
      catch (e) { await faceapi.tf.setBackend('cpu'); await faceapi.tf.ready(); }
      await Promise.all([
        faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),
        faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),
        faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL),
      ]);
      // Pemanasan agar scan pertama tidak lambat.
      const c = document.createElement('canvas'); c.width = c.height = 64;
      await faceapi.detectSingleFace(c, new faceapi.TinyFaceDetectorOptions({ inputSize: 160 }));
      FaceNative.onReady(faceapi.tf.getBackend());
    } catch (e) {
      FaceNative.onError(String((e && e.message) || e));
    }
  }

  window.describeFace = function (id, base64Jpeg) {
    const img = new Image();
    img.onload = async function () {
      try {
        const det = await faceapi
          .detectSingleFace(img, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }))
          .withFaceLandmarks()
          .withFaceDescriptor();
        if (!det) return send(id, { error: 'no_face' });
        send(id, { descriptor: Array.from(det.descriptor), score: det.detection.score });
      } catch (e) {
        send(id, { error: String((e && e.message) || e) });
      }
    };
    img.onerror = function () { send(id, { error: 'bad_image' }); };
    img.src = 'data:image/jpeg;base64,' + base64Jpeg;
  };

  boot();
})();
