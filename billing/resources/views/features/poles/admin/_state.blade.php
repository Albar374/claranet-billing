@php $stateKey = (string) ($state ?? ''); @endphp
<span class="inline-block text-xs px-2 py-0.5 rounded-full {{ \App\Support\Features\Poles\Poles::STATE_CLASSES[$stateKey] ?? 'bg-gray-100 text-gray-600' }}">{{ \App\Support\Features\Poles\Poles::STATE_LABELS[$stateKey] ?? $stateKey }}</span>
