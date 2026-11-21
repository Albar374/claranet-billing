@php $aiCfg = \App\Http\Controllers\AiSettingController::config(); @endphp
@if($aiCfg['enabled'])
{{-- ════ Floating AI Assistant (tombol mengapung kanan + modal sesi) ════ --}}
<button type="button" id="aiw-fab" onclick="aiwOpen()"
        title="AI Assistant"
        class="fixed top-20 right-6 inline-flex items-center justify-center
               w-11 h-11 p-0 border-0 rounded-full bg-blue-600 text-white shadow-md leading-none
               opacity-30 hover:opacity-100 hover:scale-110 transition-all duration-200
               focus:outline-none focus:ring-2 focus:ring-blue-300"
        style="z-index:99998">
    <i class="fas fa-robot" style="font-size:17px;line-height:1"></i>
</button>

<div id="aiw-modal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-sm p-2 md:p-4"
     style="z-index:99999;align-items:center;justify-content:center"
     onclick="if(event.target===this) aiwClose()">
    {{-- Modal-box pakai inline style supaya tinggi & flex pasti — tidak bergantung kompilasi Tailwind. --}}
    <div class="bg-white w-full max-w-6xl rounded-2xl shadow-2xl overflow-hidden"
         style="height:94vh;max-height:94vh;display:flex;flex-direction:row">

        {{-- Sidebar sesi --}}
        <aside id="aiw-sidebar" class="w-72 border-r border-gray-100 bg-gray-50"
               style="flex:0 0 auto;display:flex;flex-direction:column;min-height:0;height:100%">
            <div class="p-3 border-b border-gray-100" style="flex:0 0 auto">
                <button type="button" onclick="aiwNewSession()"
                        class="w-full flex items-center justify-center gap-2 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-plus text-xs"></i> Chat Baru
                </button>
            </div>
            <div id="aiw-sessions" class="p-2 space-y-1 text-sm"
                 style="flex:1 1 0;min-height:0;overflow-y:auto">
                <p class="text-xs text-gray-400 text-center py-4">Memuat…</p>
            </div>
        </aside>

        {{-- Area chat --}}
        <section style="flex:1 1 0;display:flex;flex-direction:column;min-width:0;min-height:0;height:100%">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100"
                 style="flex:0 0 auto">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 min-w-0">
                    <button type="button" onclick="aiwToggleSidebar()" class="md:hidden text-gray-400 hover:text-gray-600">
                        <i class="fas fa-bars"></i>
                    </button>
                    <i class="fas fa-robot text-blue-500 flex-shrink-0"></i>
                    <span id="aiw-title" class="truncate">AI Assistant</span>
                </h3>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <select id="aiw-model" title="Pilih model AI"
                            class="text-xs font-mono bg-gray-50 border border-gray-200 rounded-lg focus:outline-none focus:ring-1 focus:ring-blue-400"
                            style="display:inline-block;padding:4px 8px;max-width:220px;min-width:130px">
                        @foreach($aiCfg['models'] as $m)
                        <option value="{{ $m }}" {{ $m === $aiCfg['model'] ? 'selected' : '' }}>{{ $m }}</option>
                        @endforeach
                    </select>
                    <button type="button" onclick="aiwClose()"
                            class="inline-flex items-center justify-center w-8 h-8 p-0 border-0 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 leading-none"
                            style="line-height:1">
                        <i class="fas fa-xmark" style="font-size:16px;line-height:1"></i>
                    </button>
                </div>
            </div>

            {{-- AREA PESAN: scroll DI SINI, bukan di modal. --}}
            <div id="aiw-messages" class="p-4 space-y-4 bg-gray-50"
                 style="flex:1 1 0;min-height:0;overflow-y:auto;overscroll-behavior:contain">
                {{-- diisi JS --}}
            </div>

            <div class="p-3 border-t border-gray-100" style="flex:0 0 auto">
                <div class="flex items-end gap-2 bg-gray-50 border border-gray-200 rounded-2xl p-2">
                    <textarea id="aiw-input" rows="1" placeholder="Tulis pesan… (Enter kirim)"
                              class="flex-1 resize-none max-h-28 px-2 py-1.5 text-sm bg-transparent focus:outline-none"
                              onkeydown="aiwKey(event)" oninput="aiwGrow(this)"></textarea>
                    <button type="button" id="aiw-send" onclick="aiwSend()"
                            class="inline-flex items-center justify-center w-9 h-9 p-0 border-0 rounded-xl bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 flex-shrink-0 leading-none"
                            style="line-height:1">
                        <i class="fas fa-paper-plane" style="font-size:14px;line-height:1"></i>
                    </button>
                </div>
            </div>
        </section>
    </div>
</div>

<script>
(function () {
    const CHAT_URL     = '{{ route('ai-assistant.chat') }}';
    const SESSIONS_URL = '{{ route('ai-assistant.sessions') }}';
    const CREATE_URL   = '{{ route('ai-assistant.sessions.create') }}';
    const SESSION_BASE = '{{ url('ai-assistant/sessions') }}';
    const CSRF         = '{{ csrf_token() }}';

    let currentSession = null;   // id sesi aktif (null = belum tersimpan)
    let busy = false;

    const $ = id => document.getElementById(id);

    // Restore model pilihan terakhir (per-browser). Pakai $ yang sudah dideklarasi di atas.
    (function () {
        const m = $('aiw-model');
        if (!m) return;
        const saved = localStorage.getItem('aiw_model');
        if (saved) {
            const opt = [...m.options].find(o => o.value === saved);
            if (opt) m.value = saved;
        }
        m.addEventListener('change', () => localStorage.setItem('aiw_model', m.value));
    })();
    const esc = s => String(s ?? '').replace(/[&<>]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
    function render(text) {
        let h = esc(text);
        h = h.replace(/```([\s\S]*?)```/g, (m,c)=>'<pre class="bg-gray-900 text-gray-100 rounded-lg p-2.5 my-2 overflow-x-auto text-xs"><code>'+c.trim()+'</code></pre>');
        h = h.replace(/`([^`]+)`/g, '<code class="bg-gray-100 px-1 py-0.5 rounded text-xs">$1</code>');
        h = h.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        h = h.replace(/\n/g, '<br>');
        return h;
    }

    // Lazy load Chart.js (sekali saja) lalu render chart spec di bubble baru.
    let _chartJsLoading = null;
    function ensureChartJs() {
        if (window.Chart) return Promise.resolve();
        if (_chartJsLoading) return _chartJsLoading;
        _chartJsLoading = new Promise((res, rej) => {
            const s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js';
            s.onload = () => res();
            s.onerror = () => rej(new Error('Gagal load Chart.js'));
            document.head.appendChild(s);
        });
        return _chartJsLoading;
    }

    let _chartCounter = 0;
    async function renderChartBubble(spec, title) {
        try {
            await ensureChartJs();
        } catch (e) {
            const b = bubble('assistant');
            b.innerHTML = '<span class="text-red-500">⚠️ Gagal load Chart.js: ' + esc(e.message) + '</span>';
            return;
        }
        _chartCounter++;
        const id = 'aiw-chart-' + _chartCounter;
        const b = bubble('assistant');
        b.innerHTML = (title ? '<p class="text-xs font-semibold text-gray-700 mb-2"><i class="fas fa-chart-bar text-blue-500 mr-1"></i>' + esc(title) + '</p>' : '')
            + '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:10px;height:260px"><canvas id="' + id + '"></canvas></div>';
        try {
            new Chart(document.getElementById(id), spec);
        } catch (e) {
            b.innerHTML = '<span class="text-red-500">⚠️ Gagal render chart: ' + esc(e.message) + '</span>';
        }
        $('aiw-messages').scrollTop = $('aiw-messages').scrollHeight;
    }

    window.aiwOpen = function () {
        const modal = $('aiw-modal');
        // Pindah ke <body> sekali agar lepas dari stacking context parent (header/sidebar/main).
        if (modal.parentElement !== document.body) document.body.appendChild(modal);
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
        aiwLoadSessions();
        if (currentSession === null && $('aiw-messages').children.length === 0) aiwShowEmpty();
        $('aiw-input').focus();
    };
    window.aiwClose = function () {
        $('aiw-modal').classList.add('hidden');
        $('aiw-modal').classList.remove('flex');
        document.body.style.overflow = '';
    };
    window.aiwToggleSidebar = function () { $('aiw-sidebar').classList.toggle('hidden'); };
    window.aiwGrow = function (el) { el.style.height='auto'; el.style.height=Math.min(el.scrollHeight,112)+'px'; };
    window.aiwKey = function (e) { if (e.key==='Enter' && !e.shiftKey) { e.preventDefault(); aiwSend(); } };

    function aiwShowEmpty() {
        $('aiw-messages').innerHTML =
            '<div class="h-full flex flex-col items-center justify-center text-center text-gray-400">'
            + '<i class="fas fa-robot text-4xl mb-3 text-gray-300"></i>'
            + '<p class="text-sm">Tanya apa saja seputar pengelolaan ISP.</p>'
            + '<p class="text-xs mt-1 text-gray-300">Bisa membaca data pelanggan, invoice, paket, dll (read-only).</p></div>';
    }

    function bubble(role) {
        const empty = $('aiw-messages').querySelector('.h-full'); if (empty) empty.remove();
        const isUser = role === 'user';
        const row = document.createElement('div');
        row.className = 'flex items-start gap-2.5 ' + (isUser ? 'justify-end' : 'justify-start');

        // Avatar kecil di sisi asisten (kiri).
        if (!isUser) {
            const av = document.createElement('div');
            av.className = 'w-8 h-8 flex-shrink-0 rounded-full bg-blue-100 text-blue-600 inline-flex items-center justify-center mt-1';
            av.innerHTML = '<i class="fas fa-robot text-xs"></i>';
            row.appendChild(av);
        }

        const b = document.createElement('div');
        b.className = isUser
            ? 'max-w-[78%] bg-blue-600 text-white rounded-2xl rounded-br-md px-4 py-2.5 text-[14px] leading-relaxed whitespace-pre-wrap break-words shadow-sm'
            : 'max-w-[82%] bg-white border border-gray-100 text-gray-800 rounded-2xl rounded-tl-md px-4 py-2.5 text-[14px] leading-relaxed break-words shadow-sm';
        row.appendChild(b);
        $('aiw-messages').appendChild(row);
        $('aiw-messages').scrollTop = $('aiw-messages').scrollHeight;
        return b;
    }

    async function aiwLoadSessions() {
        try {
            const r = await fetch(SESSIONS_URL, { headers: {'Accept':'application/json'}, credentials:'same-origin' });
            const d = await r.json();
            const box = $('aiw-sessions');
            if (!d.sessions || !d.sessions.length) { box.innerHTML = '<p class="text-xs text-gray-400 text-center py-4">Belum ada percakapan.</p>'; return; }
            box.innerHTML = '';
            d.sessions.forEach(s => {
                const item = document.createElement('div');
                item.className = 'flex items-center gap-1 rounded-lg pr-1 ' + (s.id===currentSession ? 'bg-blue-100' : 'hover:bg-gray-100');

                const openBtn = document.createElement('button');
                openBtn.type = 'button';
                openBtn.className = 'flex-1 text-left px-2.5 py-2 min-w-0';
                openBtn.innerHTML = '<span class="block truncate text-gray-700 text-[13px]">'+esc(s.title)+'</span>'
                                  + '<span class="block text-[10px] text-gray-400">'+esc(s.time||'')+'</span>';
                openBtn.addEventListener('click', () => aiwOpenSession(s.id));

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.title = 'Hapus percakapan ini';
                delBtn.className = 'inline-flex items-center justify-center w-7 h-7 p-0 border-0 rounded-md text-gray-400 hover:text-red-600 hover:bg-red-50 flex-shrink-0 leading-none';
                delBtn.style.lineHeight = '1';
                delBtn.innerHTML = '<i class="fas fa-trash" style="font-size:11px;line-height:1"></i>';
                delBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    e.preventDefault();
                    aiwConfirmDelete(s.id, s.title);
                });

                item.appendChild(openBtn);
                item.appendChild(delBtn);
                box.appendChild(item);
            });
        } catch (e) { /* abaikan */ }
    }

    window.aiwNewSession = function () {
        currentSession = null;
        $('aiw-title').textContent = 'Percakapan baru';
        aiwShowEmpty();
        aiwLoadSessions();
        $('aiw-input').focus();
    };

    window.aiwOpenSession = async function (id) {
        try {
            const r = await fetch(SESSION_BASE + '/' + id, { headers:{'Accept':'application/json'}, credentials:'same-origin' });
            const d = await r.json();
            currentSession = d.id;
            $('aiw-title').textContent = d.title || 'Percakapan';
            $('aiw-messages').innerHTML = '';
            (d.messages||[]).forEach(m => {
                const b = bubble(m.role);
                b.innerHTML = m.role === 'user' ? esc(m.content) : render(m.content);
            });
            if (!(d.messages||[]).length) aiwShowEmpty();
            aiwLoadSessions();
            if (window.innerWidth < 768) $('aiw-sidebar').classList.add('hidden');
        } catch (e) {}
    };

    // Custom confirm modal (lebih bagus + tidak diblokir browser seperti confirm() bawaan).
    window.aiwConfirmDelete = function (id, title) {
        // Bangun overlay konfirmasi di body
        let cm = document.getElementById('aiw-confirm');
        if (cm) cm.remove();
        cm = document.createElement('div');
        cm.id = 'aiw-confirm';
        cm.style.cssText = 'position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.55);backdrop-filter:blur(2px);padding:1rem';
        cm.innerHTML =
            '<div style="background:#fff;border-radius:16px;max-width:380px;width:100%;box-shadow:0 25px 50px -12px rgba(0,0,0,0.25);overflow:hidden">'
          + '  <div style="padding:20px 20px 12px;display:flex;gap:12px;align-items:flex-start">'
          + '    <div style="width:40px;height:40px;border-radius:9999px;background:#fee2e2;color:#dc2626;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto">'
          + '      <i class="fas fa-trash"></i>'
          + '    </div>'
          + '    <div style="flex:1;min-width:0">'
          + '      <h4 style="margin:0 0 4px;font-weight:600;color:#1f2937">Hapus percakapan?</h4>'
          + '      <p style="margin:0;font-size:13px;color:#6b7280;word-break:break-word">Percakapan <strong>"'+esc(title||'Tanpa judul')+'"</strong> beserta seluruh pesannya akan dihapus permanen.</p>'
          + '    </div>'
          + '  </div>'
          + '  <div style="padding:12px 20px 16px;display:flex;justify-content:flex-end;gap:8px">'
          + '    <button type="button" id="aiw-confirm-cancel" style="padding:8px 14px;border:1px solid #e5e7eb;border-radius:10px;background:#fff;font-size:13px;color:#374151;cursor:pointer">Batal</button>'
          + '    <button type="button" id="aiw-confirm-ok" style="padding:8px 14px;border:0;border-radius:10px;background:#dc2626;color:#fff;font-size:13px;font-weight:600;cursor:pointer">Ya, hapus</button>'
          + '  </div>'
          + '</div>';
        document.body.appendChild(cm);

        cm.addEventListener('click', (e) => { if (e.target === cm) cm.remove(); });
        document.getElementById('aiw-confirm-cancel').addEventListener('click', () => cm.remove());
        document.getElementById('aiw-confirm-ok').addEventListener('click', () => {
            cm.remove();
            aiwDoDelete(id);
        });
    };

    async function aiwDoDelete(id) {
        try {
            const res = await fetch(SESSION_BASE + '/' + id, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': CSRF,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            if (currentSession === id) aiwNewSession();
            else aiwLoadSessions();
            aiwToast('Percakapan dihapus.', 'success');
        } catch (e) {
            console.error('AI Assistant delete failed:', e);
            aiwToast('Gagal menghapus: ' + e.message, 'error');
        }
    }

    // Toast singkat (bawah-kanan, otomatis hilang).
    function aiwToast(msg, kind) {
        const t = document.createElement('div');
        const bg = kind === 'error' ? '#dc2626' : '#16a34a';
        t.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:100001;background:'+bg+';color:#fff;padding:10px 16px;border-radius:10px;font-size:13px;box-shadow:0 10px 25px -5px rgba(0,0,0,0.2);opacity:0;transition:opacity 0.2s';
        t.textContent = msg;
        document.body.appendChild(t);
        requestAnimationFrame(() => t.style.opacity = '1');
        setTimeout(() => { t.style.opacity = '0'; setTimeout(() => t.remove(), 200); }, 2500);
    }

    window.aiwSend = async function () {
        if (busy) return;
        const input = $('aiw-input');
        const text = (input.value||'').trim();
        if (!text) return;
        busy = true; $('aiw-send').disabled = true;
        input.value=''; aiwGrow(input);

        bubble('user').textContent = text;
        const aB = bubble('assistant');
        aB.innerHTML = '<span class="text-gray-400"><i class="fas fa-circle-notch fa-spin"></i></span>';
        let acc = '';

        try {
            const selectedModel = $('aiw-model')?.value || null;
            const res = await fetch(CHAT_URL, {
                method:'POST',
                headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF,'Accept':'text/event-stream'},
                credentials:'same-origin',
                body: JSON.stringify({ session_id: currentSession, message: text, model: selectedModel }),
            });
            if (!res.ok || !res.body) throw new Error('HTTP '+res.status);
            const reader = res.body.getReader();
            const dec = new TextDecoder();
            let buf = '';
            while (true) {
                const { value, done } = await reader.read();
                if (done) break;
                buf += dec.decode(value, {stream:true});
                const parts = buf.split('\n\n'); buf = parts.pop();
                for (const part of parts) {
                    const line = part.split('\n').find(l => l.startsWith('data:'));
                    if (!line) continue;
                    const p = line.slice(5).trim();
                    if (p === '[DONE]') continue;
                    try {
                        const o = JSON.parse(p);
                        if (o.session_id) { currentSession = o.session_id; if (o.title) $('aiw-title').textContent = o.title; }
                        if (o.error) { acc += '\n\n⚠️ ' + o.error; aB.innerHTML = render(acc); continue; }
                        // Chart spec dari tool generate_chart — render canvas inline di chat.
                        if (o.chart) { renderChartBubble(o.chart, o.title || ''); continue; }
                        const delta = o.choices?.[0]?.delta?.content ?? o.choices?.[0]?.message?.content ?? '';
                        if (delta) { acc += delta; aB.innerHTML = render(acc); }
                    } catch (e) {}
                }
                $('aiw-messages').scrollTop = $('aiw-messages').scrollHeight;
            }
            if (!acc.trim()) aB.innerHTML = '<span class="text-gray-400">(tidak ada respons)</span>';
            aiwLoadSessions();
        } catch (e) {
            aB.innerHTML = '<span class="text-red-500"><i class="fas fa-triangle-exclamation mr-1"></i> Gagal: '+esc(e.message)+'</span>';
        } finally {
            busy = false; $('aiw-send').disabled = false; input.focus();
        }
    };

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !$('aiw-modal').classList.contains('hidden')) aiwClose();
    });
})();
</script>
@endif
