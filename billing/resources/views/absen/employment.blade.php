@extends($layout)

@section('title', 'Kepegawaian Saya')

@section('content')
@php $d = fn ($date) => $date ? $date->translatedFormat('d M Y') : '-'; @endphp
<div class="space-y-4 max-w-5xl">
@include('absen._nav')

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Kepegawaian Saya</h1>
        <p class="text-sm text-gray-500 mt-1">Data kepegawaian, kontrak kerja, saldo cuti & dokumen Anda. Hubungi HR bila ada data yang perlu diperbarui.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-sm">
            <h3 class="font-semibold text-gray-800 mb-3">Data Kepegawaian</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2">
                @foreach([
                    ['Nama', $employee->full_name],
                    ['Kode karyawan', $employee->employee_code ?: '-'],
                    ['Jabatan', $employee->position?->name ?? ($employee->title ?: '-')],
                    ['Departemen', $employee->department?->name ?? '-'],
                    ['Status kerja', \App\Models\HrEmployee::EMPLOYMENT_STATUSES[$employee->employment_status] ?? ($employee->employment_status ?: '-')],
                    ['Tanggal masuk', $d($employee->joined_at)],
                    ['Masa kerja', $employee->tenure_label ?? '-'],
                    ['NIK', $employee->nik ?: '-'],
                    ['NPWP', $employee->npwp ?: '-'],
                    ['Rekening', $employee->bank_name ? $employee->bank_name . ' · ' . $employee->bank_account_number . ' a.n. ' . $employee->bank_account_holder : '-'],
                ] as [$k, $v])
                <div class="flex justify-between gap-3 border-b border-gray-50 pb-2">
                    <span class="text-gray-500">{{ $k }}</span><span class="text-gray-800 font-medium text-right">{{ $v }}</span>
                </div>
                @endforeach
            </div>
        </div>

        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-sm">
                <h3 class="font-semibold text-gray-800 mb-2">Kontrak Kerja</h3>
                @if($contract)
                    <p class="text-gray-800 font-medium">{{ $contract->type_label }}</p>
                    <p class="text-xs text-gray-500">{{ $contract->contract_number ?: '' }}</p>
                    <p class="text-gray-600 mt-1">{{ $d($contract->start_date) }} – {{ $contract->end_date ? $d($contract->end_date) : 'tanpa batas waktu' }}</p>
                    @if($contract->days_left !== null)
                        <p class="mt-2 text-sm font-semibold {{ $contract->days_left <= 30 ? 'text-amber-600' : 'text-green-700' }}">
                            {{ $contract->days_left >= 0 ? 'Sisa ' . $contract->days_left . ' hari' : 'Sudah berakhir' }}
                        </p>
                    @endif
                @else
                    <p class="text-gray-400">Belum ada data kontrak.</p>
                @endif
            </div>
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 text-sm">
                <h3 class="font-semibold text-gray-800 mb-2">Saldo Cuti {{ $balance['year'] }}</h3>
                <p class="text-3xl font-bold text-blue-700">{{ $balance['remaining'] }} <span class="text-sm font-normal text-gray-400">hari tersisa</span></p>
                <p class="text-xs text-gray-500 mt-1">Hak {{ $balance['entitlement'] }} · terpakai {{ $balance['used'] }} · menunggu {{ $balance['pending'] }}</p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800 text-sm">Dokumen Saya</div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                @forelse($documents as $doc)
                <tr>
                    <td class="px-5 py-3"><p class="font-medium text-gray-800">{{ $doc->type_label }}</p><p class="text-xs text-gray-400">{{ $doc->doc_number ?: '-' }}</p></td>
                    <td class="px-5 py-3 text-gray-600">
                        @if($doc->expires_at)
                            Berlaku s/d <span class="{{ $doc->expiry_state === 'ok' ? '' : 'text-red-600 font-semibold' }}">{{ $d($doc->expires_at) }}</span>
                        @else
                            -
                        @endif
                    </td>
                    <td class="px-5 py-3 text-right">
                        @if($doc->file_path)
                        <a href="{{ route('absen.employment.document', $doc) }}" class="text-blue-600 hover:underline text-xs"><i class="fas fa-download"></i> Unduh</a>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td class="px-5 py-8 text-center text-gray-400">Belum ada dokumen.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
