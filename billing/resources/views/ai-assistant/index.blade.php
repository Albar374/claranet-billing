@extends('layouts.app')
@section('title', 'AI Assistant')
@section('breadcrumb')
<span class="text-gray-600"><i class="fas fa-robot mr-1"></i> AI Assistant</span>
@endsection

@section('content')
<div class="max-w-3xl mx-auto h-[calc(100vh-9rem)] flex flex-col">

    <div class="flex items-center justify-between mb-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800 flex items-center gap-2">
                <i class="fas fa-robot text-blue-500"></i> AI Assistant
            </h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Model: <span class="font-mono">{{ $model }}</span> · via 9Router
            </p>
        </div>
        <button type="button" onclick="aiClear()"
                class="text-xs text-gray-500 hover:text-gray-700 px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50">
            <i class="fas fa-eraser mr-1"></i> Bersihkan
        </button>
    </div>

    @unless($configured)
    <div class="mb-3 px-4 py-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-xs">
        <i class="fas fa-triangle-exclamation mr-1"></i>
        9Router belum dikonfigurasi. Set <code>AI_ASSISTANT_BASE_URL</code> &amp; <code>AI_ASSISTANT_API_KEY</code> di <code>.env</code>, lalu <code>php artisan config:clear</code>.
    </div>
    @endunless

    {{-- Area pesan --}}
    <div id="ai-messages" class="flex-1 overflow-y-auto rounded-2xl border border-gray-100 bg-gray-50 p-4 space-y-4">
        <div id="ai-empty" class="h-full flex flex-col items-center justify-center text-center text-gray-400">
            <i class="fas fa-robot text-5xl mb-3 text-gray-300"></i>
            <p class="text-sm">Tanya apa saja seputar pengelolaan ISP.</p>
            <div class="mt-4 flex flex-wrap gap-2 justify-center max-w-lg">
                <button type="button" onclick="aiSuggest(this)" class="px-3 py-1.5 text-xs bg-white border border-gray-200 rounded-full hover:bg-blue-50 hover:border-blue-300 text-gray-600">Buatkan draft WA penagihan yang sopan</button>
                <button type="button" onclick="aiSuggest(this)" class="px-3 py-1.5 text-xs bg-white border border-gray-200 rounded-full hover:bg-blue-50 hover:border-blue-300 text-gray-600">Jelaskan output /interface print MikroTik</button>
                <button type="button" onclick="aiSuggest(this)" class="px-3 py-1.5 text-xs bg-white border border-gray-200 rounded-full hover:bg-blue-50 hover:border-blue-300 text-gray-600">Cara isolir pelanggan menunggak?</button>
            </div>
        </div>
    </div>

    {{-- Input --}}
    <div class="mt-3 flex items-end gap-2 bg-white border border-gray-200 rounded-2xl p-2 shadow-sm">
        <textarea id="ai-input" rows="1" placeholder="Tulis pertanyaan… (Enter kirim, Shift+Enter baris baru)"
                  class="flex-1 resize-none max-h-32 px-3 py-2 text-sm focus:outline-none bg-transparent"
                  onkeydown="aiKey(event)" oninput="aiAutoGrow(this)"></textarea>
        <button type="button" id="ai-send" onclick="aiSend()"
                class="w-10 h-10 grid place-items-center rounded-xl bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 flex-shrink-0">
            <i class="fas fa-paper-plane"></i>
        </button>
    </div>
</div>
@endsection

@push('scripts')
<script>
const AI_CHAT_URL = '{{ route('ai-assistant.chat') }}';
const AI_CSRF     = '{{ csrf_token() }}';
let aiHistory = [];   // [{role, content}] — hanya utk render bubble; riwayat asli dikelola controller via DB
let aiSession = null; // id sesi dari controller (dipakai lanjutan percakapan)
let aiBusy    = false;

function aiEsc(s) {
    return String(s ?? '').replace(/[&<>]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
}
// Markdown ringan: **bold**, `code`, baris baru. Aman (escape dulu).
function aiRender(text) {
    let h = aiEsc(text);
    h = h.replace(/```([\s\S]*?)```/g, (m, c) => '<pre class="bg-gray-900 text-gray-100 rounded-lg p-3 my-2 overflow-x-auto text-xs"><code>' + c.trim() + '</code></pre>');
    h = h.replace(/`([^`]+)`/g, '<code class="bg-gray-100 px-1 py-0.5 rounded text-xs">$1</code>');
    h = h.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    h = h.replace(/\n/g, '<br>');
    return h;
}

function aiBubble(role) {
    document.getElementById('ai-empty')?.remove();
    const wrap = document.getElementById('ai-messages');
    const isUser = role === 'user';
    const row = document.createElement('div');
    row.className = 'flex ' + (isUser ? 'justify-end' : 'justify-start');
    const bubble = document.createElement('div');
    bubble.className = isUser
        ? 'max-w-[80%] bg-blue-600 text-white rounded-2xl rounded-br-sm px-4 py-2.5 text-sm whitespace-pre-wrap'
        : 'max-w-[85%] bg-white border border-gray-200 text-gray-800 rounded-2xl rounded-bl-sm px-4 py-2.5 text-sm leading-relaxed';
    row.appendChild(bubble);
    wrap.appendChild(row);
    wrap.scrollTop = wrap.scrollHeight;
    return bubble;
}

function aiAutoGrow(el) {
    el.style.height = 'auto';
    el.style.height = Math.min(el.scrollHeight, 128) + 'px';
}
function aiKey(e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); aiSend(); }
}
function aiSuggest(btn) {
    const input = document.getElementById('ai-input');
    input.value = btn.textContent.trim();
    input.focus(); aiAutoGrow(input);
}
function aiClear() {
    aiHistory = []; aiSession = null;
    const wrap = document.getElementById('ai-messages');
    wrap.innerHTML = '<div id="ai-empty" class="h-full flex flex-col items-center justify-center text-center text-gray-400">'
        + '<i class="fas fa-robot text-5xl mb-3 text-gray-300"></i><p class="text-sm">Percakapan dibersihkan.</p></div>';
}

async function aiSend() {
    if (aiBusy) return;
    const input = document.getElementById('ai-input');
    const text = (input.value || '').trim();
    if (!text) return;

    aiBusy = true;
    document.getElementById('ai-send').disabled = true;
    input.value = ''; aiAutoGrow(input);

    // Bubble user
    aiBubble('user').textContent = text;
    aiHistory.push({ role: 'user', content: text });

    // Bubble asisten (diisi streaming)
    const aBubble = aiBubble('assistant');
    aBubble.innerHTML = '<span class="text-gray-400"><i class="fas fa-circle-notch fa-spin"></i> mengetik…</span>';
    let acc = '';

    try {
        const res = await fetch(AI_CHAT_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': AI_CSRF, 'Accept': 'text/event-stream' },
            credentials: 'same-origin',
            body: JSON.stringify({ message: text, session_id: aiSession }),
        });
        if (!res.ok || !res.body) throw new Error('HTTP ' + res.status);

        const reader = res.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        while (true) {
            const { value, done } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });

            // SSE: event dipisah baris kosong
            const parts = buffer.split('\n\n');
            buffer = parts.pop();
            for (const part of parts) {
                const line = part.split('\n').find(l => l.startsWith('data:'));
                if (!line) continue;
                const payload = line.slice(5).trim();
                if (payload === '[DONE]') continue;
                try {
                    const obj = JSON.parse(payload);
                    if (obj.session_id) aiSession = obj.session_id;
                    if (obj.error) { acc += '\n\n⚠️ ' + obj.error; continue; }
                    const delta = obj.choices?.[0]?.delta?.content
                               ?? obj.choices?.[0]?.message?.content ?? '';
                    if (delta) { acc += delta; aBubble.innerHTML = aiRender(acc); }
                } catch (e) { /* potongan belum lengkap, abaikan */ }
            }
            document.getElementById('ai-messages').scrollTop = document.getElementById('ai-messages').scrollHeight;
        }

        if (!acc.trim()) acc = '(tidak ada respons)';
        aBubble.innerHTML = aiRender(acc);
        aiHistory.push({ role: 'assistant', content: acc });
    } catch (e) {
        aBubble.innerHTML = '<span class="text-red-500"><i class="fas fa-triangle-exclamation mr-1"></i> Gagal: ' + aiEsc(e.message)
            + '. Pastikan 9Router berjalan & konfigurasi benar.</span>';
    } finally {
        aiBusy = false;
        document.getElementById('ai-send').disabled = false;
        input.focus();
    }
}

// Prefill dari query ?q= (mis. tombol "Analisa AI" di detail pelanggan) → isi & kirim otomatis.
(function () {
    const q = new URLSearchParams(location.search).get('q');
    if (!q) return;
    const input = document.getElementById('ai-input');
    const send  = document.getElementById('ai-send');
    if (!input) return;
    input.value = q;
    aiAutoGrow(input);
    input.focus();
    // Kirim otomatis hanya jika AI aktif (tombol kirim tidak disabled).
    if (send && !send.disabled && typeof aiSend === 'function') setTimeout(aiSend, 200);
})();
</script>
@endpush
