package wa

import (
	"encoding/json"
	"strings"
	"testing"

	"go.mau.fi/whatsmeow/proto/waCommon"
	"go.mau.fi/whatsmeow/proto/waE2E"
	"go.mau.fi/whatsmeow/types/events"
	"google.golang.org/protobuf/proto"

	"github.com/ragil/myasistant/internal/store"
)

func TestValidateCoordinates(t *testing.T) {
	cases := []struct {
		name    string
		lat     float64
		lon     float64
		wantErr string // substring the error must mention, empty means no error
	}{
		{name: "jakarta", lat: -6.2, lon: 106.816666},
		{name: "null island", lat: 0, lon: 0},
		{name: "north pole", lat: 90, lon: 0},
		{name: "south pole", lat: -90, lon: 0},
		{name: "date line east", lat: 0, lon: 180},
		{name: "date line west", lat: 0, lon: -180},
		{name: "latitude too high", lat: 90.000001, lon: 0, wantErr: "lintang"},
		{name: "latitude far too high", lat: 120, lon: 0, wantErr: "lintang"},
		{name: "latitude too low", lat: -91, lon: 0, wantErr: "lintang"},
		{name: "longitude too high", lat: 0, lon: 181, wantErr: "bujur"},
		{name: "longitude too low", lat: 0, lon: -200.5, wantErr: "bujur"},
		{name: "both out of range reports latitude first", lat: 1000, lon: 1000, wantErr: "lintang"},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			err := validateCoordinates(tc.lat, tc.lon)
			if tc.wantErr == "" {
				if err != nil {
					t.Fatalf("expected %v,%v to be accepted, got %v", tc.lat, tc.lon, err)
				}
				return
			}
			if err == nil {
				t.Fatalf("expected %v,%v to be rejected", tc.lat, tc.lon)
			}
			if !strings.Contains(err.Error(), tc.wantErr) {
				t.Fatalf("error should name the offending axis in Indonesian, got %q", err.Error())
			}
		})
	}
}

func TestLocationMeta(t *testing.T) {
	cases := []struct {
		name string
		loc  Location
		want map[string]any
	}{
		{
			name: "coordinates only",
			loc:  Location{Latitude: -6.2, Longitude: 106.8},
			want: map[string]any{"lat": -6.2, "lon": 106.8},
		},
		{
			name: "full label",
			loc: Location{Latitude: -6.2, Longitude: 106.8, Name: "Kantor", Address: "Jl. Sudirman",
				URL: "https://maps.example/1", Accuracy: 25},
			want: map[string]any{"lat": -6.2, "lon": 106.8, "name": "Kantor", "address": "Jl. Sudirman",
				"map_url": "https://maps.example/1", "accuracy": 25},
		},
		{
			name: "blank labels are dropped so the dashboard can test for presence",
			loc:  Location{Latitude: 1, Longitude: 2, Name: "   ", Address: "", URL: " "},
			want: map[string]any{"lat": float64(1), "lon": float64(2)},
		},
		{
			name: "live flag only when live",
			loc:  Location{Latitude: 1, Longitude: 2, Live: true},
			want: map[string]any{"lat": float64(1), "lon": float64(2), "live": true},
		},
		{
			name: "non positive accuracy is meaningless",
			loc:  Location{Latitude: 1, Longitude: 2, Accuracy: 0},
			want: map[string]any{"lat": float64(1), "lon": float64(2)},
		},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			got := locationMeta(tc.loc)
			if len(got) != len(tc.want) {
				t.Fatalf("meta keys differ:\n got %v\nwant %v", got, tc.want)
			}
			for k, want := range tc.want {
				if got[k] != want {
					t.Fatalf("meta[%q] = %v (%T), want %v (%T)", k, got[k], got[k], want, want)
				}
			}

			// A meta object has to survive the trip through the database column.
			raw := encodeMeta(got)
			if len(raw) == 0 {
				t.Fatal("a location always has coordinates, so the column must not be empty")
			}
			var probe map[string]any
			if err := json.Unmarshal(raw, &probe); err != nil {
				t.Fatalf("stored meta is not a JSON object: %v", err)
			}
			back, ok := metaLocation(decodeMeta(raw))
			if !ok {
				t.Fatal("round-tripped meta lost its coordinates")
			}
			if back.Latitude != tc.loc.Latitude || back.Longitude != tc.loc.Longitude {
				t.Fatalf("coordinates changed: got %v,%v want %v,%v",
					back.Latitude, back.Longitude, tc.loc.Latitude, tc.loc.Longitude)
			}
			if back.Live != tc.loc.Live || back.Accuracy != tc.loc.Accuracy {
				t.Fatalf("flags changed: %+v", back)
			}
		})
	}
}

func TestEncodeAndDecodeMeta(t *testing.T) {
	if raw := encodeMeta(nil); raw != nil {
		t.Fatalf("an empty meta must stay nil so the JSON key disappears, got %q", raw)
	}
	if raw := encodeMeta(map[string]any{}); raw != nil {
		t.Fatalf("an empty map must stay nil, got %q", raw)
	}
	if got := decodeMeta(nil); got == nil || len(got) != 0 {
		t.Fatalf("decodeMeta must always return a usable map, got %v", got)
	}
	if got := decodeMeta(json.RawMessage(`{"broken":`)); len(got) != 0 {
		t.Fatalf("a corrupt column must decode to an empty map, got %v", got)
	}
	if _, ok := metaLocation(decodeMeta(json.RawMessage(`{"lat":200,"lon":0}`))); ok {
		t.Fatal("an impossible latitude in the column must not be read back as a location")
	}
	if _, ok := metaLocation(map[string]any{"lon": 1.0}); ok {
		t.Fatal("a half written location must not be read back")
	}
}

func TestBuildForward(t *testing.T) {
	locMeta := encodeMeta(locationMeta(Location{Latitude: -6.2, Longitude: 106.8, Name: "Kantor"}))

	t.Run("text keeps its body and is marked forwarded", func(t *testing.T) {
		msg, meta, err := buildForward(&store.Message{Body: "Halo tim"}, "Budi")
		if err != nil {
			t.Fatalf("forward text: %v", err)
		}
		if got := msg.GetExtendedTextMessage().GetText(); got != "Halo tim" {
			t.Fatalf("body changed: %q", got)
		}
		ci := msg.GetExtendedTextMessage().GetContextInfo()
		if !ci.GetIsForwarded() || ci.GetForwardingScore() != 1 {
			t.Fatalf("context info not set: forwarded=%v score=%d", ci.GetIsForwarded(), ci.GetForwardingScore())
		}
		if meta[metaKeyForwarded] != true || meta[metaKeyForwardScore] != 1 || meta[metaKeyForwardFrom] != "Budi" {
			t.Fatalf("meta not set: %v", meta)
		}
	})

	t.Run("an already forwarded message increments the score", func(t *testing.T) {
		src := &store.Message{Body: "Halo", Meta: json.RawMessage(`{"forwarded":true,"forward_score":3}`)}
		msg, meta, err := buildForward(src, "Tim Ops")
		if err != nil {
			t.Fatalf("forward: %v", err)
		}
		if got := msg.GetExtendedTextMessage().GetContextInfo().GetForwardingScore(); got != 4 {
			t.Fatalf("score = %d, want 4", got)
		}
		if meta[metaKeyForwardScore] != 4 {
			t.Fatalf("meta score = %v, want 4", meta[metaKeyForwardScore])
		}
	})

	t.Run("a location is rebuilt from meta", func(t *testing.T) {
		src := &store.Message{Body: "[lokasi] Kantor", MediaType: "location", Meta: locMeta}
		msg, meta, err := buildForward(src, "Kantor Pusat")
		if err != nil {
			t.Fatalf("forward location: %v", err)
		}
		loc := msg.GetLocationMessage()
		if loc == nil {
			t.Fatal("a location row must be forwarded as a LocationMessage")
		}
		if loc.GetDegreesLatitude() != -6.2 || loc.GetDegreesLongitude() != 106.8 {
			t.Fatalf("coordinates changed: %v,%v", loc.GetDegreesLatitude(), loc.GetDegreesLongitude())
		}
		if !loc.GetContextInfo().GetIsForwarded() {
			t.Fatal("a forwarded location must carry the forwarded marker")
		}
		if meta[metaKeyLat] != -6.2 || meta[metaKeyForwarded] != true {
			t.Fatalf("meta lost the coordinates or the marker: %v", meta)
		}
	})

	t.Run("media is refused", func(t *testing.T) {
		for _, mediaType := range []string{"image", "video", "document", "audio", "sticker", "ptt"} {
			_, _, err := buildForward(&store.Message{Body: "keterangan", MediaType: mediaType}, "Budi")
			if err == nil {
				t.Fatalf("%s should not be forwardable: the file was never downloaded", mediaType)
			}
			if !strings.Contains(err.Error(), mediaType) || !strings.Contains(err.Error(), "diteruskan") {
				t.Fatalf("error must say in Indonesian which media type was refused, got %q", err.Error())
			}
		}
	})

	t.Run("an empty text is refused", func(t *testing.T) {
		if _, _, err := buildForward(&store.Message{Body: "   "}, "Budi"); err == nil {
			t.Fatal("an empty message must not be forwarded")
		}
		if _, _, err := buildForward(nil, "Budi"); err == nil {
			t.Fatal("a missing source message must not be forwarded")
		}
	})

	t.Run("a location without coordinates is refused", func(t *testing.T) {
		src := &store.Message{Body: "[lokasi]", MediaType: "location"}
		if _, _, err := buildForward(src, "Budi"); err == nil {
			t.Fatal("a location row without meta must not be forwarded")
		}
	})
}

func TestIsSameChatRefusesForwardLoop(t *testing.T) {
	target, err := resolveJID("628123456789@s.whatsapp.net")
	if err != nil {
		t.Fatalf("resolve: %v", err)
	}
	group, err := resolveJID("120363021234567890@g.us")
	if err != nil {
		t.Fatalf("resolve group: %v", err)
	}

	cases := []struct {
		name         string
		srcDeviceID  string
		srcChatJID   string
		deviceID     string
		target       string
		wantSameChat bool
	}{
		{name: "same device and chat", srcDeviceID: "dev1", srcChatJID: "628123456789@s.whatsapp.net",
			deviceID: "dev1", target: "user", wantSameChat: true},
		{name: "same chat written as a bare number", srcDeviceID: "dev1", srcChatJID: "08123456789",
			deviceID: "dev1", target: "user", wantSameChat: true},
		{name: "same chat written as a legacy jid", srcDeviceID: "dev1", srcChatJID: "628123456789@c.us",
			deviceID: "dev1", target: "user", wantSameChat: true},
		{name: "another chat on the same device", srcDeviceID: "dev1", srcChatJID: "628999999999@s.whatsapp.net",
			deviceID: "dev1", target: "user"},
		{name: "a group is not the private chat", srcDeviceID: "dev1", srcChatJID: "628123456789@s.whatsapp.net",
			deviceID: "dev1", target: "group"},
		{name: "same number through another device is another thread", srcDeviceID: "dev1",
			srcChatJID: "628123456789@s.whatsapp.net", deviceID: "dev2", target: "user"},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			to := target
			if tc.target == "group" {
				to = group
			}
			if got := isSameChat(tc.srcDeviceID, tc.srcChatJID, tc.deviceID, to); got != tc.wantSameChat {
				t.Fatalf("isSameChat = %v, want %v", got, tc.wantSameChat)
			}
		})
	}
}

func TestExtractMetaAndText(t *testing.T) {
	cases := []struct {
		name      string
		msg       *waE2E.Message
		wantText  string
		wantMedia string
		wantMeta  map[string]any
	}{
		{
			name:     "plain text has no meta",
			msg:      &waE2E.Message{Conversation: proto.String("Halo")},
			wantText: "Halo",
		},
		{
			name: "location",
			msg: &waE2E.Message{LocationMessage: &waE2E.LocationMessage{
				DegreesLatitude:  proto.Float64(-6.2),
				DegreesLongitude: proto.Float64(106.8),
				Name:             proto.String("Kantor"),
				Address:          proto.String("Jl. Sudirman"),
				AccuracyInMeters: proto.Uint32(12),
			}},
			wantText:  "[lokasi] Kantor — Jl. Sudirman — -6.200000, 106.800000",
			wantMedia: "location",
			wantMeta: map[string]any{"lat": -6.2, "lon": 106.8, "name": "Kantor",
				"address": "Jl. Sudirman", "accuracy": 12},
		},
		{
			name: "live location is flagged",
			msg: &waE2E.Message{LiveLocationMessage: &waE2E.LiveLocationMessage{
				DegreesLatitude:  proto.Float64(1.5),
				DegreesLongitude: proto.Float64(2.5),
				Caption:          proto.String("Menuju kantor"),
			}},
			wantText:  "[lokasi] Menuju kantor — 1.500000, 2.500000",
			wantMedia: "location",
			wantMeta:  map[string]any{"lat": 1.5, "lon": 2.5, "address": "Menuju kantor", "live": true},
		},
		{
			name: "forwarded text",
			msg: &waE2E.Message{ExtendedTextMessage: &waE2E.ExtendedTextMessage{
				Text: proto.String("Teruskan ini"),
				ContextInfo: &waE2E.ContextInfo{
					IsForwarded:     proto.Bool(true),
					ForwardingScore: proto.Uint32(2),
				},
			}},
			wantText: "Teruskan ini",
			wantMeta: map[string]any{"forwarded": true, "forward_score": 2},
		},
		{
			name: "a quote is not a forward",
			msg: &waE2E.Message{ExtendedTextMessage: &waE2E.ExtendedTextMessage{
				Text:        proto.String("Jawaban"),
				ContextInfo: &waE2E.ContextInfo{StanzaID: proto.String("ABC")},
			}},
			wantText: "Jawaban",
		},
		{
			name: "an image caption keeps working",
			msg: &waE2E.Message{ImageMessage: &waE2E.ImageMessage{
				Caption: proto.String("Foto produk"),
			}},
			wantText:  "Foto produk",
			wantMedia: "image",
		},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			text, media := extractText(tc.msg)
			if text != tc.wantText || media != tc.wantMedia {
				t.Fatalf("extractText = %q,%q want %q,%q", text, media, tc.wantText, tc.wantMedia)
			}
			meta := extractMeta(tc.msg)
			if len(tc.wantMeta) == 0 {
				if meta != nil {
					t.Fatalf("expected no meta, got %v", meta)
				}
				return
			}
			if len(meta) != len(tc.wantMeta) {
				t.Fatalf("meta = %v, want %v", meta, tc.wantMeta)
			}
			for k, want := range tc.wantMeta {
				if meta[k] != want {
					t.Fatalf("meta[%q] = %v (%T), want %v (%T)", k, meta[k], meta[k], want, want)
				}
			}
		})
	}
}

func TestEditTarget(t *testing.T) {
	// The shape whatsmeow delivers in evt.RawMessage for an inbound edit.
	raw := &waE2E.Message{EditedMessage: &waE2E.FutureProofMessage{Message: &waE2E.Message{
		ProtocolMessage: &waE2E.ProtocolMessage{
			Key:           &waCommon.MessageKey{ID: proto.String("TARGET1")},
			Type:          waE2E.ProtocolMessage_MESSAGE_EDIT.Enum(),
			EditedMessage: &waE2E.Message{Conversation: proto.String("teks baru")},
		},
	}}}

	cases := []struct {
		name     string
		evt      *events.Message
		wantID   string
		wantText string
	}{
		{
			name:     "raw message as whatsmeow delivers it",
			evt:      &events.Message{RawMessage: raw},
			wantID:   "TARGET1",
			wantText: "teks baru",
		},
		{
			name: "already unwrapped by UnwrapRaw",
			evt: &events.Message{
				Message: raw.GetEditedMessage().GetMessage(),
			},
			wantID:   "TARGET1",
			wantText: "teks baru",
		},
		{name: "an ordinary message has no edit target", evt: &events.Message{
			RawMessage: &waE2E.Message{Conversation: proto.String("Halo")}}},
		{name: "nil event", evt: nil},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			id, content := editTarget(tc.evt)
			if id != tc.wantID {
				t.Fatalf("target id = %q, want %q", id, tc.wantID)
			}
			if tc.wantText == "" {
				if content != nil {
					t.Fatalf("expected no replacement content, got %v", content)
				}
				return
			}
			if text, _ := extractText(content); text != tc.wantText {
				t.Fatalf("replacement text = %q, want %q", text, tc.wantText)
			}
		})
	}
}
