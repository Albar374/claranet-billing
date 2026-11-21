@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Request Pelanggan')
@section('header', 'Request Pelanggan')
@php $sr = 'teknisi.sales.requests'; @endphp

@section('content')
@include('sales._requests-body')
@endsection
