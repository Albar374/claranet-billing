# Mesin CCTV untuk stack billing (Node 22 LTS + ffmpeg, Ubuntu 24.04).
# Salinan backend CCTV Monitoring Lite — HANYA API/stream; UI dibuat di billing,
# jadi frontend React (dist) TIDAK disalin.
#
# Dua tahap: modul native (tfjs-node, onnxruntime-node) dibangun di tahap
# "bangun" yang punya python3/make/g++; image akhir hanya membawa hasilnya.
# Saat berjalan mesin hanya memanggil ffmpeg, ffprobe dan df.
#
# BELUM Node 24: @tensorflow/tfjs-node 4.22 memanggil util.isNullOrUndefined
# yang dihapus sejak Node 23. Naikkan hanya setelah tfjs-node memperbaikinya.
ARG NODE_MAJOR=22

FROM ubuntu:24.04 AS dasar
ARG NODE_MAJOR
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
 && apt-get install -y --no-install-recommends curl ca-certificates gnupg tzdata \
 && curl -fsSL https://deb.nodesource.com/setup_${NODE_MAJOR}.x | bash - \
 && apt-get install -y --no-install-recommends nodejs \
 && rm -rf /var/lib/apt/lists/*

FROM dasar AS bangun
RUN apt-get update \
 && apt-get install -y --no-install-recommends python3 make g++ unzip \
 && rm -rf /var/lib/apt/lists/*
WORKDIR /app/backend
COPY backend/package.json backend/package-lock.json ./
# Tanpa GPU: penyedia CUDA/TensorRT onnxruntime (~285 MB) dan biner platform
# lain (~250 MB) tidak pernah dimuat. Mesin CPU tetap utuh.
ENV ONNXRUNTIME_NODE_INSTALL_CUDA=skip
RUN npm ci --omit=dev --no-audit --no-fund \
 && cd node_modules/onnxruntime-node/bin \
 && rm -rf napi-v*/darwin napi-v*/win32 napi-v*/linux/arm64 \
 && rm -f napi-v*/linux/x64/libonnxruntime_providers_cuda.so napi-v*/linux/x64/libonnxruntime_providers_tensorrt.so \
 && npm cache clean --force

FROM dasar
RUN apt-get update \
 && apt-get install -y --no-install-recommends ffmpeg tini \
 && rm -rf /var/lib/apt/lists/*
WORKDIR /app/backend
COPY --from=bangun /app/backend/node_modules ./node_modules
COPY backend/package.json backend/package-lock.json ./
COPY backend/src ./src
COPY backend/models ./models
RUN mkdir -p data storage logs
ENV NODE_ENV=production \
    PORT=4200 \
    HOST=0.0.0.0 \
    FRONTEND_DIST= \
    SETUP_REQUIRES_SSO=true \
    TZ=Asia/Jakarta
EXPOSE 4200
HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
  CMD curl -fs http://127.0.0.1:4200/api/health || exit 1
ENTRYPOINT ["/usr/bin/tini", "--"]
CMD ["node", "src/server.js"]
