package ai

import (
	"bytes"
	"encoding/base64"
	"encoding/json"
	"image"
	"image/color"
	"image/jpeg"
	"image/png"
	"math/rand"
	"strings"
	"testing"
)

// photo builds a believable picture: a smooth gradient with per-pixel noise on
// top, so JPEG cannot compress it down to nothing and the size limits are
// actually exercised.
func photo(t *testing.T, w, h int) []byte {
	t.Helper()
	img := image.NewRGBA(image.Rect(0, 0, w, h))
	rnd := rand.New(rand.NewSource(1))
	for y := 0; y < h; y++ {
		for x := 0; x < w; x++ {
			n := uint8(rnd.Intn(60))
			img.SetRGBA(x, y, color.RGBA{
				R: uint8(x*255/w) ^ n,
				G: uint8(y*255/h) ^ n,
				B: uint8((x + y) % 256),
				A: 0xff,
			})
		}
	}
	var buf bytes.Buffer
	if err := jpeg.Encode(&buf, img, &jpeg.Options{Quality: 95}); err != nil {
		t.Fatalf("encode fixture: %v", err)
	}
	return buf.Bytes()
}

func TestEncodeImageDownscalesAndStaysUnderCap(t *testing.T) {
	raw := photo(t, 2600, 1800)
	img, err := EncodeImage(raw)
	if err != nil {
		t.Fatalf("EncodeImage: %v", err)
	}
	if img.MIME != "image/jpeg" {
		t.Errorf("mime = %q, want image/jpeg", img.MIME)
	}
	cfg, _, err := image.DecodeConfig(bytes.NewReader(img.Data))
	if err != nil {
		t.Fatalf("result is not a decodable image: %v", err)
	}
	if cfg.Width != MaxImageEdge {
		t.Errorf("long edge = %d, want %d", cfg.Width, MaxImageEdge)
	}
	// 2600x1800 reduced to a 1024 long edge is 1024x709 (rounded).
	if cfg.Height != 709 {
		t.Errorf("short edge = %d, want the aspect ratio preserved (709)", cfg.Height)
	}
	if img.PayloadBytes() > MaxImagePayload {
		t.Errorf("payload = %d bytes of base64, over the %d cap", img.PayloadBytes(), MaxImagePayload)
	}
	if len(img.Data) >= len(raw) {
		t.Errorf("shrinking made it bigger: %d -> %d bytes", len(raw), len(img.Data))
	}
}

// The downscale must average, not sample: a checkerboard reduced by sampling
// comes out a flat colour, by averaging it comes out mid-grey everywhere.
func TestDownscaleAveragesInsteadOfSampling(t *testing.T) {
	src := image.NewRGBA(image.Rect(0, 0, 64, 64))
	for y := 0; y < 64; y++ {
		for x := 0; x < 64; x++ {
			c := color.RGBA{A: 0xff}
			if (x+y)%2 == 0 {
				c = color.RGBA{R: 0xff, G: 0xff, B: 0xff, A: 0xff}
			}
			src.SetRGBA(x, y, c)
		}
	}
	dst := downscale(src, 8)
	if dst.Bounds().Dx() != 8 || dst.Bounds().Dy() != 8 {
		t.Fatalf("size = %v, want 8x8", dst.Bounds())
	}
	for y := 0; y < 8; y++ {
		for x := 0; x < 8; x++ {
			got := dst.RGBAAt(x, y).R
			if got < 100 || got > 155 {
				t.Fatalf("pixel (%d,%d) = %d; a sampled checkerboard, not an averaged one", x, y, got)
			}
		}
	}
}

func TestEncodeImageShrinksUntilItFits(t *testing.T) {
	old := imagePayloadCap
	imagePayloadCap = 60 << 10 // 60 KiB of base64
	defer func() { imagePayloadCap = old }()

	img, err := EncodeImage(photo(t, 2000, 2000))
	if err != nil {
		t.Fatalf("EncodeImage: %v", err)
	}
	if img.PayloadBytes() > imagePayloadCap {
		t.Fatalf("payload = %d, over the %d cap", img.PayloadBytes(), imagePayloadCap)
	}
	cfg, _, err := image.DecodeConfig(bytes.NewReader(img.Data))
	if err != nil {
		t.Fatalf("result is not a decodable image: %v", err)
	}
	if cfg.Width >= MaxImageEdge {
		t.Fatalf("width = %d; the cap should have forced a smaller size than %d", cfg.Width, MaxImageEdge)
	}
}

func TestEncodeImageRefusesWhatItCannotShrink(t *testing.T) {
	old := imagePayloadCap
	imagePayloadCap = 8 // nothing can fit in eight characters
	defer func() { imagePayloadCap = old }()

	if _, err := EncodeImage(photo(t, 900, 900)); err == nil {
		t.Fatal("an image that cannot be made to fit must be refused, not sent")
	}
}

func TestEncodeImageRejectsJunk(t *testing.T) {
	cases := map[string][]byte{
		"empty":        nil,
		"not an image": []byte("ini bukan gambar, ini teks biasa"),
		"truncated":    photo(t, 64, 64)[:40],
	}
	for name, raw := range cases {
		t.Run(name, func(t *testing.T) {
			if _, err := EncodeImage(raw); err == nil {
				t.Fatal("expected an error so the caller skips the picture")
			}
		})
	}
}

func TestEncodeImageFlattensTransparency(t *testing.T) {
	src := image.NewNRGBA(image.Rect(0, 0, 32, 32))
	for y := 0; y < 32; y++ {
		for x := 0; x < 32; x++ {
			src.SetNRGBA(x, y, color.NRGBA{R: 0, G: 0, B: 0, A: 0}) // fully transparent
		}
	}
	var buf bytes.Buffer
	if err := png.Encode(&buf, src); err != nil {
		t.Fatalf("encode png: %v", err)
	}
	img, err := EncodeImage(buf.Bytes())
	if err != nil {
		t.Fatalf("EncodeImage: %v", err)
	}
	out, err := jpeg.Decode(bytes.NewReader(img.Data))
	if err != nil {
		t.Fatalf("decode result: %v", err)
	}
	r, g, b, _ := out.At(5, 5).RGBA()
	if r>>8 < 240 || g>>8 < 240 || b>>8 < 240 {
		t.Errorf("transparent pixel came out as %d,%d,%d; it must land on white, not black", r>>8, g>>8, b>>8)
	}
}

func TestTextMessageStillSerialisesAsAString(t *testing.T) {
	cases := []struct {
		name string
		msg  Message
		want string
	}{
		{"user", TextMessage("user", "halo kak"), `{"role":"user","content":"halo kak"}`},
		{"empty", TextMessage("assistant", ""), `{"role":"assistant","content":""}`},
		{
			"tool result",
			Message{Role: "tool", Content: `{"outstanding":1500}`, Name: "get_customer", ToolCallID: "call_1"},
			`{"role":"tool","content":"{\"outstanding\":1500}","name":"get_customer","tool_call_id":"call_1"}`,
		},
		{
			"images field empty",
			TextMessage("user", "halo").WithImages(Image{}),
			`{"role":"user","content":"halo"}`,
		},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			got, err := json.Marshal(tc.msg)
			if err != nil {
				t.Fatalf("marshal: %v", err)
			}
			if string(got) != tc.want {
				t.Errorf("wire form changed:\n got %s\nwant %s", got, tc.want)
			}
		})
	}
}

func TestMessageWithImageSerialisesParts(t *testing.T) {
	pic := Image{MIME: "image/jpeg", Data: []byte{0xff, 0xd8, 0xff, 0xd9}}
	raw, err := json.Marshal(TextMessage("user", "ini modem saya").WithImages(pic))
	if err != nil {
		t.Fatalf("marshal: %v", err)
	}
	var got struct {
		Role    string `json:"role"`
		Content []struct {
			Type     string `json:"type"`
			Text     string `json:"text"`
			ImageURL *struct {
				URL string `json:"url"`
			} `json:"image_url"`
		} `json:"content"`
	}
	if err := json.Unmarshal(raw, &got); err != nil {
		t.Fatalf("content is not the multi-part array: %v (%s)", err, raw)
	}
	if len(got.Content) != 2 {
		t.Fatalf("content has %d parts, want 2: %s", len(got.Content), raw)
	}
	if got.Content[0].Type != "text" || got.Content[0].Text != "ini modem saya" {
		t.Errorf("first part = %+v, want the caption", got.Content[0])
	}
	if got.Content[1].Type != "image_url" || got.Content[1].ImageURL == nil {
		t.Fatalf("second part = %+v, want an image_url", got.Content[1])
	}
	url := got.Content[1].ImageURL.URL
	const prefix = "data:image/jpeg;base64,"
	if !strings.HasPrefix(url, prefix) {
		t.Fatalf("url = %q, want a %s URL", url, prefix)
	}
	back, err := base64.StdEncoding.DecodeString(strings.TrimPrefix(url, prefix))
	if err != nil {
		t.Fatalf("payload is not base64: %v", err)
	}
	if !bytes.Equal(back, pic.Data) {
		t.Errorf("the bytes did not survive the round trip")
	}
}

func TestImageOnlyMessageHasNoEmptyTextPart(t *testing.T) {
	raw, err := json.Marshal(TextMessage("user", "").WithImages(Image{MIME: "image/png", Data: []byte{1, 2, 3}}))
	if err != nil {
		t.Fatalf("marshal: %v", err)
	}
	if strings.Contains(string(raw), `"type":"text"`) {
		t.Errorf("an empty caption must not become a text part: %s", raw)
	}
	if !strings.Contains(string(raw), "data:image/png;base64,") {
		t.Errorf("the picture is missing: %s", raw)
	}
}

func TestStripImages(t *testing.T) {
	in := []Message{
		TextMessage("system", "aturan"),
		TextMessage("user", "ini apa?").WithImages(Image{MIME: "image/jpeg", Data: []byte{1}}, Image{MIME: "image/jpeg", Data: []byte{2}}),
	}
	out, dropped := StripImages(in)
	if dropped != 2 {
		t.Errorf("dropped = %d, want 2", dropped)
	}
	if out[1].HasImages() {
		t.Error("the copy still carries pictures")
	}
	if out[1].Content != "ini apa?" {
		t.Errorf("the text must survive, got %q", out[1].Content)
	}
	if !in[1].HasImages() {
		t.Error("StripImages must not mutate the input")
	}
	raw, _ := json.Marshal(out[1])
	if string(raw) != `{"role":"user","content":"ini apa?"}` {
		t.Errorf("stripped turn = %s, want the plain string form", raw)
	}
}
