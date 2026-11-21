package ai

import (
	"bytes"
	"encoding/base64"
	"errors"
	"fmt"
	"image"
	"image/color"
	"image/jpeg"

	// Decoders for the formats a phone camera and a screenshot produce. They
	// are registered for their side effects only, and they are all standard
	// library: WebP and HEIC are deliberately not supported, because decoding
	// them would mean a new dependency. Such a picture is skipped, never sent
	// raw.
	_ "image/gif"
	_ "image/png"
)

const (
	// MaxImageEdge is the long edge every picture is reduced to before it is
	// sent. A model sees a 1024 px photo as well as it sees a 12 megapixel
	// one, and the difference on the wire is two orders of magnitude.
	MaxImageEdge = 1024

	// MaxImagePayload caps the base64 text of one picture. Base64 costs a
	// third on top of the bytes, so this is roughly 768 KiB of JPEG — far more
	// than a 1024 px photo needs, and small enough that two of them cannot
	// turn one reply into a multi-megabyte upload.
	MaxImagePayload = 1 << 20

	// maxImagePixels refuses an image that would cost too much to decode
	// before a single pixel is read. A decoded frame is four bytes a pixel, so
	// 50 MP is already 200 MB of memory; a file claiming more is a decompression
	// bomb, not a customer's photo.
	maxImagePixels = 50 << 20
)

// jpegQualities and fallbackEdges are walked in order until the payload fits.
// Quality is spent first because it costs the least detail; only when even the
// lowest quality is too big does the picture get smaller.
// imagePayloadCap is the live limit; the constant above is the contract.
// Keeping it a variable lets the tests prove the shrink loop without building
// a megabyte of pixels, the same trick retryBackoff plays.
var (
	jpegQualities   = []int{82, 65, 50}
	fallbackEdges   = []int{MaxImageEdge, 768, 512}
	imagePayloadCap = MaxImagePayload
)

// Image is one picture ready to travel with a Message. Data is the encoded
// file, never base64: the encoding happens once, while the request is being
// serialised.
type Image struct {
	MIME string
	Data []byte
}

// DataURL renders the picture as the data: URL the API expects.
func (i Image) DataURL() string {
	mime := i.MIME
	if mime == "" {
		mime = "image/jpeg"
	}
	return "data:" + mime + ";base64," + base64.StdEncoding.EncodeToString(i.Data)
}

// PayloadBytes is what this picture costs on the wire once base64-encoded.
// Callers log this; they must never log the bytes themselves.
func (i Image) PayloadBytes() int { return base64.StdEncoding.EncodedLen(len(i.Data)) }

// EncodeImage turns the raw bytes of a stored attachment into a picture small
// enough to send: decoded, reduced to MaxImageEdge on its long side and
// re-encoded as JPEG under MaxImagePayload.
//
// It returns an error rather than a best effort for anything it cannot handle
// — an unknown format, a broken file, an image that stays too big even at the
// smallest size — because the caller's answer to all three is the same: skip
// this picture and reply without it.
func EncodeImage(raw []byte) (Image, error) {
	if len(raw) == 0 {
		return Image{}, errors.New("ai: berkas gambar kosong")
	}
	cfg, format, err := image.DecodeConfig(bytes.NewReader(raw))
	if err != nil {
		return Image{}, fmt.Errorf("ai: format gambar tidak dikenal: %w", err)
	}
	if cfg.Width <= 0 || cfg.Height <= 0 {
		return Image{}, fmt.Errorf("ai: ukuran gambar %s tidak valid", format)
	}
	if int64(cfg.Width)*int64(cfg.Height) > maxImagePixels {
		return Image{}, fmt.Errorf("ai: gambar terlalu besar untuk didekode (%dx%d)", cfg.Width, cfg.Height)
	}
	src, _, err := image.Decode(bytes.NewReader(raw))
	if err != nil {
		return Image{}, fmt.Errorf("ai: gambar gagal didekode: %w", err)
	}

	var buf bytes.Buffer
	for _, edge := range fallbackEdges {
		small := downscale(src, edge)
		for _, q := range jpegQualities {
			buf.Reset()
			if err := jpeg.Encode(&buf, small, &jpeg.Options{Quality: q}); err != nil {
				return Image{}, fmt.Errorf("ai: gambar gagal dikecilkan: %w", err)
			}
			if base64.StdEncoding.EncodedLen(buf.Len()) <= imagePayloadCap {
				out := make([]byte, buf.Len())
				copy(out, buf.Bytes())
				return Image{MIME: "image/jpeg", Data: out}, nil
			}
		}
	}
	return Image{}, errors.New("ai: gambar masih terlalu besar setelah dikecilkan")
}

// downscale reduces src so its long edge is at most maxEdge, averaging every
// source pixel that falls inside a destination pixel.
//
// The averaging is the point. Nearest-neighbour sampling (what image/draw
// offers without a dependency) throws away 99% of a 12 MP photo and keeps the
// one pixel it happened to land on, which turns thin text — the serial number
// on a modem label, the error line in a screenshot — into noise. A box filter
// keeps it readable, and a picture the model cannot read is a picture not
// worth sending.
//
// It always produces a fresh opaque image, even when no reduction is needed,
// because JPEG has no alpha channel: a transparent PNG screenshot would
// otherwise be encoded against black.
func downscale(src image.Image, maxEdge int) *image.RGBA {
	b := src.Bounds()
	w, h := b.Dx(), b.Dy()
	if w < 1 {
		w = 1
	}
	if h < 1 {
		h = 1
	}
	dw, dh := w, h
	long := w
	if h > long {
		long = h
	}
	if maxEdge > 0 && long > maxEdge {
		scale := float64(maxEdge) / float64(long)
		dw = int(float64(w)*scale + 0.5)
		dh = int(float64(h)*scale + 0.5)
		if dw < 1 {
			dw = 1
		}
		if dh < 1 {
			dh = 1
		}
	}

	dst := image.NewRGBA(image.Rect(0, 0, dw, dh))
	for dy := 0; dy < dh; dy++ {
		y0 := b.Min.Y + dy*h/dh
		y1 := b.Min.Y + (dy+1)*h/dh
		if y1 <= y0 {
			y1 = y0 + 1
		}
		for dx := 0; dx < dw; dx++ {
			x0 := b.Min.X + dx*w/dw
			x1 := b.Min.X + (dx+1)*w/dw
			if x1 <= x0 {
				x1 = x0 + 1
			}
			var sr, sg, sb, sa, n uint64
			for y := y0; y < y1; y++ {
				for x := x0; x < x1; x++ {
					r, g, bl, a := src.At(x, y).RGBA()
					sr += uint64(r)
					sg += uint64(g)
					sb += uint64(bl)
					sa += uint64(a)
					n++
				}
			}
			if n == 0 {
				n = 1
			}
			r, g, bl, a := sr/n, sg/n, sb/n, sa/n
			// The components are alpha-premultiplied, so compositing over an
			// opaque white page is just adding back the transparent part.
			r += 0xffff - a
			g += 0xffff - a
			bl += 0xffff - a
			dst.SetRGBA(dx, dy, color.RGBA{R: uint8(r >> 8), G: uint8(g >> 8), B: uint8(bl >> 8), A: 0xff})
		}
	}
	return dst
}
