FROM golang:1.26-alpine AS build
WORKDIR /src
RUN apk add --no-cache ca-certificates tzdata git
COPY go.mod go.sum ./
RUN go mod download
COPY . .
RUN CGO_ENABLED=0 go build -trimpath -ldflags "-s -w" -o /out/myasistant ./cmd/myasistant

FROM alpine:3.21
RUN apk add --no-cache ca-certificates tzdata && adduser -D -u 10001 myasistant
WORKDIR /app
COPY --from=build /out/myasistant /app/myasistant
# Buat /data milik user non-root SEBELUM deklarasi VOLUME, agar named volume
# yang baru mewarisi kepemilikan ini (kalau tidak, volume jadi milik root dan
# proses non-root gagal "mkdir /data/media: permission denied").
RUN mkdir -p /data && chown myasistant:myasistant /data
USER myasistant
ENV DATA_DIR=/data LISTEN_ADDR=:8080 TZ_NAME=Asia/Jakarta
VOLUME /data
EXPOSE 8080
ENTRYPOINT ["/app/myasistant"]
