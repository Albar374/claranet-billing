# WhatsApp Gateway (Baileys) untuk molbe-billing — dijalankan sebagai service internal Docker.
# Sesi login WA & metadata disimpan di volume /app/data (tidak hilang saat rebuild).
FROM node:20-bookworm-slim
WORKDIR /app
ENV NODE_ENV=production \
    SESSION_PATH=/app/data/sessions \
    PORT=3001
COPY package.json package-lock.json ./
RUN npm ci --omit=dev && npm cache clean --force
COPY server.js ./
# server.js menyimpan metadata di __dirname/sessions.json → arahkan ke volume.
RUN mkdir -p /app/data && ln -s /app/data/sessions.json /app/sessions.json && chown -R node:node /app
USER node
EXPOSE 3001
CMD ["node", "server.js"]
