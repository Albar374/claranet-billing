{{-- Baris akun berjenjang. $tree = AccountingService::tree(); $empty = teks bila kosong; $linkFrom/$linkTo = rentang buku besar. --}}
@forelse($tree['rows'] as $r)
<tr>
    <td class="px-5 py-2 text-gray-600 {{ $r['header'] ? 'font-semibold text-gray-700' : '' }}" style="padding-left: {{ 32 + $r['depth'] * 20 }}px">
        <a href="{{ route('finance.accounting.ledger', array_filter(['account_id' => $r['account']->id, 'from' => $linkFrom ?? null, 'to' => $linkTo ?? null])) }}" class="hover:underline">
            <span class="font-mono text-xs text-gray-400">{{ $r['account']->code }}</span> {{ $r['account']->name }}
        </a>
    </td>
    <td class="px-5 py-2 text-right whitespace-nowrap {{ $r['header'] ? 'font-semibold' : '' }} {{ $r['amount'] < 0 ? 'text-red-600' : 'text-gray-800' }}">{{ format_currency($r['amount']) }}</td>
</tr>
@empty
<tr><td colspan="2" class="px-5 py-3 pl-8 text-gray-400 text-xs">{{ $empty ?? 'Tidak ada saldo.' }}</td></tr>
@endforelse
