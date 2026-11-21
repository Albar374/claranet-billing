{{--
  Field "Kode Promo / Referal" untuk form pendaftaran pemasangan (landing & portal sales).
  Nilai dikirim sebagai `promo_code`; hook InstallationRequest::created (FeaturePromoServiceProvider)
  menyimpannya — controller pendaftaran tidak perlu diubah. Prefill dari ?ref=KODE.
  Pemakaian: <x-promo-code-field /> atau <x-promo-code-field package-input="#req_package_id" variant="landing" />
--}}
@props(['packageInput' => '[name=package_id]', 'variant' => 'admin'])
@if(\Illuminate\Support\Facades\Route::has('promo.public.check') && \App\Support\Features\Promo::ready())
@php
    $fid = 'promo-' . \Illuminate\Support\Str::random(6);
    $val = old('promo_code', request()->query('ref', request()->query('promo', '')));
    $val = \App\Support\Features\Promo::normalize(is_string($val) ? $val : '');
    $isLanding = $variant === 'landing';
@endphp
<div id="{{ $fid }}">
    <label class="{{ $isLanding ? 'block text-xs font-semibold text-gray-600 mb-1.5' : 'block text-sm font-medium text-gray-700 mb-1' }}">
        <i class="fas fa-tags mr-1 text-purple-500"></i>Kode Promo / Referal <span class="text-gray-400 font-normal">(opsional)</span>
    </label>
    <div class="flex gap-2">
        <input type="text" name="promo_code" value="{{ $val }}" maxlength="40" autocomplete="off" placeholder="Masukkan kode bila ada"
               class="{{ $isLanding ? 'flex-1 min-w-0 px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm uppercase focus:outline-none focus:ring-2 focus:border-transparent transition' : 'flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm uppercase' }}">
        <button type="button" data-promo-check
                class="{{ $isLanding ? 'px-3.5 py-2.5 bg-gray-100 text-gray-700 text-sm rounded-xl hover:bg-gray-200 shrink-0' : 'px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200 shrink-0' }}">Cek</button>
    </div>
    <p data-promo-msg class="text-xs mt-1 hidden"></p>
</div>
<script>
(function () {
    var box = document.getElementById(@js($fid));
    if (!box) return;
    var input = box.querySelector('input[name=promo_code]');
    var btn = box.querySelector('[data-promo-check]');
    var msg = box.querySelector('[data-promo-msg]');
    function check() {
        var code = (input.value || '').trim();
        if (!code) { msg.classList.add('hidden'); return; }
        var form = box.closest('form');
        var pkgEl = form ? form.querySelector(@js($packageInput)) : null;
        var url = @js(route('promo.public.check')) + '?code=' + encodeURIComponent(code) + (pkgEl && pkgEl.value ? '&package_id=' + encodeURIComponent(pkgEl.value) : '');
        msg.className = 'text-xs mt-1 text-gray-500';
        msg.textContent = 'Memeriksa…';
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                msg.className = 'text-xs mt-1 ' + (d.ok ? 'text-green-600' : 'text-red-500');
                msg.textContent = (d.ok ? '✓ ' : '✗ ') + (d.message || '');
            })
            .catch(function () { msg.className = 'text-xs mt-1 text-gray-400'; msg.textContent = 'Tidak bisa memeriksa kode sekarang.'; });
    }
    btn.addEventListener('click', check);
    input.addEventListener('change', check);
    if (input.value) setTimeout(check, 300);
})();
</script>
@endif
