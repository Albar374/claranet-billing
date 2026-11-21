{{-- Global photo viewer modal.
     Auto-intercepts clicks on:
       - <a target="_blank"> yang membungkus <img>
       - <a target="_blank"> yang href-nya berakhiran ekstensi gambar (jpg/jpeg/png/gif/webp/bmp/svg)
       - Element apapun dengan atribut data-photo-modal (opt-in eksplisit)
     Pakai tombol Esc / klik backdrop / tombol X untuk menutup.
--}}
<div id="globalPhotoModal"
     class="fixed inset-0 z-[9999] hidden items-center justify-center bg-black/85 p-4"
     onclick="if(event.target===this) window.closePhotoModal()">
    <button type="button" onclick="window.closePhotoModal()"
            class="absolute top-4 right-4 w-10 h-10 rounded-full bg-white/10 text-white hover:bg-white/20 transition-colors flex items-center justify-center"
            aria-label="Tutup">
        <i class="fas fa-times text-lg"></i>
    </button>

    <a id="globalPhotoModalDownload" href="#" download
       class="absolute top-4 right-16 w-10 h-10 rounded-full bg-white/10 text-white hover:bg-white/20 transition-colors flex items-center justify-center"
       title="Buka di tab baru">
        <i class="fas fa-up-right-from-square text-sm"></i>
    </a>

    <div class="relative max-w-[95vw] max-h-[95vh] flex items-center justify-center">
        <div id="globalPhotoModalSpinner" class="absolute inset-0 flex items-center justify-center">
            <i class="fas fa-spinner fa-spin text-white text-3xl"></i>
        </div>
        <img id="globalPhotoModalImg" src="" alt=""
             class="max-w-[95vw] max-h-[90vh] object-contain rounded-lg shadow-2xl"
             style="display:none"
             onload="document.getElementById('globalPhotoModalSpinner').style.display='none'; this.style.display='block';"
             onerror="document.getElementById('globalPhotoModalSpinner').innerHTML='<div class=\'text-white text-sm\'><i class=\'fas fa-triangle-exclamation mr-2\'></i>Gagal memuat gambar</div>';">
    </div>

    <p id="globalPhotoModalCaption" class="absolute bottom-6 left-1/2 -translate-x-1/2 text-white/80 text-xs text-center max-w-[80vw] truncate"></p>
</div>

<script>
(function(){
    if (window.__globalPhotoModalInit) return;
    window.__globalPhotoModalInit = true;

    const IMG_EXT_RE = /\.(jpe?g|png|gif|webp|bmp|svg)$/i;

    function isPhotoLink(a) {
        if (!a || !a.getAttribute) return false;
        if (a.hasAttribute('data-no-photo-modal')) return false;
        const href = a.getAttribute('href') || '';
        if (!href || href === '#' || href.startsWith('javascript:')) return false;
        // Punya child <img>
        if (a.querySelector && a.querySelector('img')) return true;
        // href berakhiran ekstensi gambar (abaikan query string / hash)
        const path = href.split('?')[0].split('#')[0];
        return IMG_EXT_RE.test(path);
    }

    window.openPhotoModal = function(src, caption) {
        const modal = document.getElementById('globalPhotoModal');
        const img   = document.getElementById('globalPhotoModalImg');
        const sp    = document.getElementById('globalPhotoModalSpinner');
        const cap   = document.getElementById('globalPhotoModalCaption');
        const dl    = document.getElementById('globalPhotoModalDownload');
        if (!modal) return;

        img.style.display = 'none';
        sp.style.display  = 'flex';
        sp.innerHTML = '<i class="fas fa-spinner fa-spin text-white text-3xl"></i>';
        img.src = src;
        cap.textContent = caption || '';
        dl.href = src;
        dl.setAttribute('target', '_blank');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
    };

    window.closePhotoModal = function() {
        const modal = document.getElementById('globalPhotoModal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.getElementById('globalPhotoModalImg').src = '';
        document.body.style.overflow = '';
    };

    document.addEventListener('click', function(e) {
        // Opt-in via [data-photo-modal]
        const optIn = e.target.closest('[data-photo-modal]');
        if (optIn) {
            const src = optIn.getAttribute('data-photo-modal')
                || optIn.getAttribute('data-photo-src')
                || (optIn.tagName === 'IMG' ? optIn.src : optIn.getAttribute('href'));
            if (src) {
                e.preventDefault();
                const cap = optIn.getAttribute('data-photo-caption')
                    || optIn.getAttribute('alt')
                    || optIn.getAttribute('title')
                    || '';
                window.openPhotoModal(src, cap);
                return;
            }
        }

        // Auto-intercept link target=_blank yang merupakan photo link
        const a = e.target.closest('a[target="_blank"]');
        if (!a) return;
        if (!isPhotoLink(a)) return;

        e.preventDefault();
        const src = a.getAttribute('href');
        const img = a.querySelector('img');
        const cap = (img && (img.getAttribute('alt') || img.getAttribute('title'))) || a.getAttribute('title') || '';
        window.openPhotoModal(src, cap);
    }, true);

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('globalPhotoModal');
            if (modal && !modal.classList.contains('hidden')) window.closePhotoModal();
        }
    });
})();
</script>
