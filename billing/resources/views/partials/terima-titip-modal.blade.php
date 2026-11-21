{{-- Modal "Terima Uang Titipan" dengan pilihan metode (cash / transfer ke rekening terdaftar).
     Sertakan SEKALI per halaman. Butuh variable $bankAccounts (koleksi BankAccount aktif).
     Buka via JS: openTerimaTitip(url, by, invNumber, amount). --}}
<div id="modal-terima-titip" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeTerimaTitip()">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:400px;overflow:hidden;animation:titipDialogIn .2s ease">
        <form id="form-terima-titip" method="POST">
            @csrf
            <div style="padding:24px 24px 8px;text-align:center">
                <div style="width:54px;height:54px;background:#ecfdf5;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-hand-holding-dollar" style="color:#059669;font-size:22px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Terima Uang Titipan</p>
                <p style="font-size:13px;color:#6b7280;margin:0;line-height:1.5">Konfirmasi uang titipan untuk <span id="terima-titip-inv" style="font-weight:600;color:#111827"></span><span id="terima-titip-by"></span> sebesar <span id="terima-titip-amount" style="font-weight:600;color:#111827"></span> sudah <b>diterima/disetor ke kantor</b>.</p>
            </div>
            <div style="padding:8px 24px 4px;text-align:left">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Metode Terima</label>
                <select name="settle_method" id="settle-method" onchange="onSettleMethodChange()"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
                    <option value="cash">Cash / Tunai</option>
                    @foreach($bankAccounts as $ba)
                    <option value="transfer" data-bank="{{ $ba->bank_type }} — {{ $ba->account_number }} a/n {{ $ba->account_name }}">
                        Transfer: {{ $ba->bank_type }} — {{ $ba->account_number }} ({{ $ba->account_name }})
                    </option>
                    @endforeach
                </select>
                <input type="hidden" name="settle_bank_info" id="settle-bank-info">
            </div>
            <div style="display:flex;gap:10px;padding:16px 24px 24px">
                <button type="button" onclick="closeTerimaTitip()"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">Batal</button>
                <button type="submit"
                        style="flex:1;background:#059669;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                    <i class="fas fa-check" style="margin-right:6px"></i>Terima Uang
                </button>
            </div>
        </form>
    </div>
</div>

<style>@keyframes titipDialogIn{from{opacity:0;transform:translateY(8px) scale(.98)}to{opacity:1;transform:none}}</style>
<script>
function fmtTitipRupiah(n) { return 'Rp ' + (Number(n) || 0).toLocaleString('id-ID'); }
function onSettleMethodChange() {
    const sel  = document.getElementById('settle-method');
    const info = document.getElementById('settle-bank-info');
    if (!sel || !info) return;
    const opt = sel.options[sel.selectedIndex];
    info.value = (sel.value === 'transfer') ? (opt.getAttribute('data-bank') ?? '') : '';
}
function openTerimaTitip(url, by, invNumber, amount) {
    document.getElementById('form-terima-titip').action = url;
    document.getElementById('terima-titip-inv').textContent = invNumber || '';
    document.getElementById('terima-titip-by').textContent = by ? ' (dititipkan oleh ' + by + ')' : '';
    document.getElementById('terima-titip-amount').textContent = fmtTitipRupiah(amount);
    const sel = document.getElementById('settle-method');
    if (sel) { sel.selectedIndex = 0; onSettleMethodChange(); }
    document.getElementById('modal-terima-titip').classList.remove('hidden');
}
function closeTerimaTitip() {
    document.getElementById('modal-terima-titip').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeTerimaTitip(); });
</script>
