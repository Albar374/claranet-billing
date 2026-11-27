{{--
    Tema warna portal pelanggan & pendaftaran online — mengikuti setting lp_theme_color (ungu|biru),
    sama dengan landing page. Variabel --pt-* dipakai oleh style inline; untuk tema biru, kelas Tailwind
    purple/violet/indigo dipetakan ke skala biru lewat override variabel warna Tailwind v4.
--}}
@php
    $ptTheme = setting('lp_theme_color', 'ungu') === 'biru' ? 'biru' : 'ungu';
    $pt = $ptTheme === 'biru'
        ? ['g1'=>'#3b82f6','g2'=>'#1d4ed8','g3'=>'#1e40af','g4'=>'#1e3a8a','alt'=>'#0ea5e9','tint'=>'#eff6ff',
           'brand'=>'#2563eb','brand-dark'=>'#1d4ed8','brand-light'=>'#eff6ff','page'=>'#eef3fb','deep'=>'#0b1f4d','mid'=>'#1e40af','border'=>'#93c5fd','brand-rgb'=>'37,99,235']
        : ['g1'=>'#8b5cf6','g2'=>'#7c3aed','g3'=>'#6d28d9','g4'=>'#5b21b6','alt'=>'#6366f1','tint'=>'#f5f3ff',
           'brand'=>'#8b3dff','brand-dark'=>'#7c3aed','brand-light'=>'#f3eeff','page'=>'#f1f0f7','deep'=>'#2e1065','mid'=>'#5b21b6','border'=>'#c4b5fd','brand-rgb'=>'139,61,255'];
@endphp
<style>
    :root {
        @foreach($pt as $k => $v)--pt-{{ $k }}: {{ $v }};
        @endforeach
    }
@if($ptTheme === 'biru')
    @php $blue = ['50'=>'#eff6ff','100'=>'#dbeafe','200'=>'#bfdbfe','300'=>'#93c5fd','400'=>'#60a5fa','500'=>'#3b82f6','600'=>'#2563eb','700'=>'#1d4ed8','800'=>'#1e40af','900'=>'#1e3a8a','950'=>'#172554']; @endphp
    :root {
        @foreach(['purple', 'violet', 'indigo'] as $hue)@foreach($blue as $n => $hex)--color-{{ $hue }}-{{ $n }}: {{ $hex }}; @endforeach
        @endforeach
    }
@endif
</style>
