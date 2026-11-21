@extends('layouts.staff-portal', ['portal' => 'gudang'])
@section('title', 'Barang Rusak')
@section('header', 'Barang Rusak')

@section('content')
@include('gudang.partials.transaction-table', [
    'transactions'  => $transactions,
    'mode'          => 'damaged',
    'emptyMessage'  => 'Tidak ada barang rusak.',
    'badgeLabel'    => 'Rusak',
    'badgeClass'    => 'bg-red-100 text-red-700',
])
@endsection
