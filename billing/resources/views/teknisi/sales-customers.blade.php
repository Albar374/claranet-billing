@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'List Pelanggan Sales')
@section('header', 'List Pelanggan Sales')
@php $scr = 'teknisi.sales.customers'; @endphp

@section('content')
@include('sales._customers-body')
@endsection
