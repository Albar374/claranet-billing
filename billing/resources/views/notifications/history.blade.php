@extends($layout)
@section('title', 'Riwayat Notifikasi')
@section('header', 'Riwayat Notifikasi')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-bell mr-1"></i> Notifikasi</span>
@endsection

@section('content')
<div class="space-y-4 max-w-4xl mx-auto">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Riwayat Notifikasi</h1>
            <p class="text-sm text-gray-500 mt-0.5">
                Semua notifikasi yang dikirim ke akun Anda.
                @if($unreadCount > 0)
                <span class="ml-1 inline-flex items-center gap-1 px-2 py-0.5 bg-red-100 text-red-700 rounded-full text-xs font-medium">
                    <i class="fas fa-circle text-[6px]"></i> {{ $unreadCount }} belum dibaca
                </span>
                @endif
            </p>
        </div>
        @if($unreadCount > 0)
        <form method="POST" action="{{ route('staff.notif-read-all') }}"
              onsubmit="event.preventDefault(); fetch(this.action, {method:'POST', headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(() => location.reload());">
            @csrf
            <button type="submit" class="px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-check-double mr-1"></i> Tandai semua dibaca
            </button>
        </form>
        @endif
    </div>

    {{-- Filter --}}
    <div class="flex items-center gap-2 flex-wrap">
        @foreach(['' => 'Semua', 'unread' => 'Belum dibaca', 'read' => 'Sudah dibaca'] as $val => $lbl)
        <a href="{{ request()->fullUrlWithQuery(['filter' => $val ?: null]) }}"
           class="px-3 py-1.5 text-xs rounded-full border transition-colors
                  {{ request('filter') === $val ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-300 hover:border-blue-400 hover:text-blue-600' }}">
            {{ $lbl }}
        </a>
        @endforeach
    </div>

    {{-- List --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($notifications->isEmpty())
        <div class="py-16 text-center">
            <i class="fas fa-bell-slash text-5xl text-gray-200 mb-3 block"></i>
            <p class="text-gray-400 text-sm">Belum ada notifikasi</p>
        </div>
        @else
        <div class="divide-y divide-gray-100">
            @foreach($notifications as $n)
            @php
                $iconMap = [
                    'ticket_created'           => ['fas fa-ticket', 'text-purple-500'],
                    'ticket_assigned'          => ['fas fa-user-check', 'text-blue-500'],
                    'new_ticket'               => ['fas fa-ticket', 'text-rose-500'],
                    'progress_added'           => ['fas fa-comment-dots', 'text-orange-500'],
                    'installation_request'     => ['fas fa-file-signature', 'text-amber-500'],
                    'withdrawal_request'       => ['fas fa-money-bill-transfer', 'text-emerald-500'],
                    'withdrawal_cancelled'     => ['fas fa-ban', 'text-red-500'],
                    'withdrawal_approved'      => ['fas fa-check-circle', 'text-emerald-500'],
                    'withdrawal_rejected'      => ['fas fa-times-circle', 'text-red-500'],
                    'change_request'           => ['fas fa-pen-to-square', 'text-violet-500'],
                    'change_request_approved'  => ['fas fa-check-circle', 'text-emerald-500'],
                    'change_request_rejected'  => ['fas fa-times-circle', 'text-red-500'],
                    'infra_request'            => ['fas fa-code-branch', 'text-amber-500'],
                    'infra_request_approved'   => ['fas fa-check-circle', 'text-emerald-500'],
                    'infra_request_rejected'   => ['fas fa-times-circle', 'text-red-500'],
                    'item_request'             => ['fas fa-boxes-stacked', 'text-indigo-500'],
                    'item_request_approved'    => ['fas fa-check-circle', 'text-emerald-500'],
                    'item_request_rejected'    => ['fas fa-times-circle', 'text-red-500'],
                ];
                [$icon, $color] = $iconMap[$n->type] ?? ['fas fa-bell', 'text-gray-400'];
                $isUnread = !$n->read_at;
            @endphp
            <a href="{{ $n->url ? route('notifications.open', $n->id) : '#' }}"
               class="flex items-start gap-3 px-5 py-4 hover:bg-gray-50 transition-colors {{ $isUnread ? 'bg-blue-50/30' : '' }}">
                <div class="w-10 h-10 rounded-xl bg-gray-100 flex items-center justify-center shrink-0">
                    <i class="{{ $icon }} {{ $color }}"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2">
                        <p class="text-sm font-semibold text-gray-800 truncate">{{ $n->title }}</p>
                        @if($isUnread)
                        <span class="w-2 h-2 bg-blue-500 rounded-full shrink-0" title="Belum dibaca"></span>
                        @endif
                    </div>
                    <p class="text-sm text-gray-500 mt-0.5">{{ $n->body }}</p>
                    <p class="text-xs text-gray-400 mt-1.5">
                        <i class="fas fa-clock text-[10px] mr-0.5"></i>
                        {{ $n->created_at->locale('id')->diffForHumans() }}
                        <span class="text-gray-300 mx-1">·</span>
                        {{ $n->created_at->format('d M Y, H:i') }}
                        @if(!$isUnread && $n->read_at)
                        <span class="text-gray-300 mx-1">·</span>
                        <span class="text-emerald-600"><i class="fas fa-check text-[10px]"></i> dibaca {{ $n->read_at->locale('id')->diffForHumans() }}</span>
                        @endif
                    </p>
                </div>
                @if($n->url)
                <i class="fas fa-chevron-right text-xs text-gray-300 shrink-0 mt-2"></i>
                @endif
            </a>
            @endforeach
        </div>
        @if($notifications->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">
            {{ $notifications->links() }}
        </div>
        @endif
        @endif
    </div>

</div>
@endsection
