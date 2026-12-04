{{-- Field form webhook. $h = Webhook (ubah) atau null (baru). --}}
@php
    $fi = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $isNew = $h === null;
    $selEvents = $isNew ? (array) old('events', []) : (array) $h->events;
@endphp
<div>
    <label class="text-xs text-gray-500">Nama</label>
    <input type="text" name="name" required maxlength="120" value="{{ $isNew ? old('name') : $h->name }}" class="{{ $fi }}" placeholder="mis. CRM Mitra">
</div>
<div>
    <label class="text-xs text-gray-500">URL tujuan (https disarankan)</label>
    <input type="url" name="url" required maxlength="500" value="{{ $isNew ? old('url') : $h->url }}" class="{{ $fi }} font-mono" placeholder="https://mitra.example.com/webhook">
</div>
<div class="{{ $isNew ? 'md:col-span-2' : '' }}">
    <label class="text-xs text-gray-500">Event yang dikirim</label>
    <div class="grid grid-cols-1 {{ $isNew ? 'sm:grid-cols-2 lg:grid-cols-4' : '' }} gap-1 mt-1">
        @foreach(\App\Support\Features\PartnerApi\PartnerApi::EVENTS as $ev => $label)
        <label class="text-xs text-gray-700"><input type="checkbox" name="events[]" value="{{ $ev }}" @checked(in_array($ev, $selEvents, true))> <span class="font-mono">{{ $ev }}</span> — {{ $label }}</label>
        @endforeach
    </div>
</div>
