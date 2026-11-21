{{-- Tab navigasi modul Akuntansi. --}}
@php
    $accTabs = [
        ['finance.accounting.accounts.index',   'finance.accounting.accounts.*',  'fa-sitemap',        'Bagan Akun'],
        ['finance.accounting.journals.index',   'finance.accounting.journals.*',  'fa-book-open',      'Jurnal Umum'],
        ['finance.accounting.ledger',           'finance.accounting.ledger',      'fa-book',           'Buku Besar'],
        ['finance.accounting.trial-balance',    'finance.accounting.trial-balance', 'fa-table-list',   'Neraca Saldo'],
        ['finance.accounting.balance-sheet',    'finance.accounting.balance-sheet', 'fa-scale-balanced', 'Neraca'],
        ['finance.accounting.income-statement', 'finance.accounting.income-statement', 'fa-chart-column', 'Laba Rugi'],
    ];
@endphp
<div class="flex flex-wrap gap-1 border-b border-gray-200 print:hidden">
    @foreach($accTabs as $tab)
    <a href="{{ route($tab[0]) }}"
       class="inline-flex items-center gap-1.5 px-3 py-2 text-sm rounded-t-lg border-b-2 -mb-px {{ request()->routeIs($tab[1]) ? 'border-blue-600 text-blue-700 font-semibold' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
        <i class="fas {{ $tab[2] }} text-xs"></i> {{ $tab[3] }}
    </a>
    @endforeach
</div>
@if(!empty($unposted))
<div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-sm print:hidden">
    <i class="fas fa-triangle-exclamation"></i>
    {{ number_format($unposted) }} transaksi kas belum terjurnal. Minta admin server menjalankan <code class="font-mono">php artisan accounting:rebuild</code>.
</div>
@endif
