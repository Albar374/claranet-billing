@extends('layouts.app')
@section('title', 'Sales — Request Pemasangan')
@section('breadcrumb')<span class="text-gray-600">Akun / Sales / Request Pemasangan</span>@endsection
@php $sr = 'sales.requests'; @endphp

@section('content')
@include('sales._requests-body')
@endsection
