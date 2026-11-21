{{-- Favicon dari Pengaturan (logo/favicon perusahaan), fallback favicon.ico bawaan. --}}
@php try { $__fav = brand_favicon_path(); } catch (Throwable $e) { $__fav = null; } @endphp
@if($__fav)
@php $__favUrl = storage_url($__fav); @endphp
<link rel="icon" href="{{ $__favUrl }}">
<link rel="shortcut icon" href="{{ $__favUrl }}">
<link rel="apple-touch-icon" href="{{ $__favUrl }}">
@else
<link rel="icon" href="{{ asset('favicon.ico') }}">
@endif
