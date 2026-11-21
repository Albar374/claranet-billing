@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Barang Perlu Dicek')
@section('header', 'Barang Perlu Dicek')

@section('content')
@include('gudang.partials.transaction-table', [
    'transactions'  => $transactions,
    'mode'          => 'check',
    'emptyMessage'  => 'Tidak ada barang yang perlu dicek.',
    'badgeLabel'    => 'Perlu Cek',
    'badgeClass'    => 'bg-amber-100 text-amber-700',
])
@endsection
