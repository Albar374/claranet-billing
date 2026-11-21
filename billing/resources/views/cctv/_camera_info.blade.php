{{-- Rincian kamera di samping pratinjau (dipakai cameras.blade.php; konteks Alpine: c = kamera). --}}
<div class="text-xs text-gray-500 space-y-1.5 bg-white p-4 rounded-xl border border-gray-200 min-w-0">
    <p class="font-semibold text-gray-800">Pratinjau stream</p>
    <p>Pratinjau hanya aktif saat tombol mata dibuka. Tutup pratinjau agar FFmpeg idle dan berhenti otomatis.</p>
    <p>Stream: <span class="font-mono text-gray-700" x-text="c.streamType"></span> · HLS: <span class="font-mono text-gray-700" x-text="c.hlsMode || 'copy'"></span> · Kualitas: <span class="font-mono text-gray-700" x-text="c.streamQuality || 'Auto'"></span></p>
    <p>Sumber: <span class="font-mono text-gray-700" x-text="c.sourceType"></span> · Codec: <span class="font-mono text-gray-700" x-text="codecLabel(c.videoCodec)"></span> · Transport: <span class="font-mono text-gray-700" x-text="c.rtspTransport || 'tcp'"></span></p>
    <p>Audio: <span class="font-mono text-gray-700" x-text="c.audioMode"></span> · PTZ: <span class="font-mono text-gray-700" x-text="c.enablePTZ ? 'aktif' : 'nonaktif'"></span> · Rekam: <span class="font-mono text-gray-700" x-text="c.enableRecording ? (c.recordingMode === 'event' ? 'event' : '24/7') : 'mati'"></span></p>
    <p>Status: <span class="font-mono text-gray-700" x-text="statusLabel(c)"></span> · Penonton: <span class="font-mono text-gray-700" x-text="c.viewerCount || 0"></span> · Latency: <span class="font-mono text-gray-700" x-text="(c.latencyMs || 0) + ' ms'"></span></p>
    <p>Tarikan CCTV: <span class="font-mono text-gray-700" x-text="pullRate(c)"></span> · Keluaran penonton: <span class="font-mono text-gray-700" x-text="outRate(c)"></span></p>
    <p x-show="c.lastSeen">Terakhir terlihat: <span class="font-mono text-gray-700" x-text="fmtTime(c.lastSeen)"></span></p>
    <template x-if="c.recorderName">
        <p>Perekam: <span class="font-mono text-gray-700" x-text="(c.deviceType || '') + ' ' + c.recorderName + (c.channel ? ' · CH' + c.channel : '')"></span></p>
    </template>
    <template x-if="(c.activeViewers || []).length">
        <div class="pt-1">
            <p class="font-semibold text-gray-700">Penonton aktif</p>
            <template x-for="v in c.activeViewers" :key="v.id">
                <p class="font-mono text-[11px] text-gray-600 truncate" x-text="v.username + ' · ' + v.output + ' · ' + (v.lastSeenAgoSeconds || 0) + ' dtk lalu'"></p>
            </template>
        </div>
    </template>
    <template x-if="lastError(c)">
        <div class="mt-2 p-2 rounded-lg bg-red-50 border border-red-100">
            <p class="font-semibold text-red-700">Error terakhir</p>
            <p class="text-red-600 font-mono text-[11px] mt-0.5 break-words" x-text="lastError(c)"></p>
        </div>
    </template>
</div>
