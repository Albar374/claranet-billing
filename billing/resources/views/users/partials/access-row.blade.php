@php
    use App\Http\Controllers\RoleController;
    $perm     = $item['permission'];
    $editPerm = RoleController::editPermissionName($perm);
    $hasEdit  = RoleController::permissionHasEdit($perm);

    // inherited = sudah didapat dari role (terkunci di sini); direct = akses tambahan.
    $readInherited = in_array($perm, $inherited, true);
    $editInherited = in_array($editPerm, $inherited, true);
    $readDirect    = in_array($perm, $direct, true);
    $editDirect    = in_array($editPerm, $direct, true);

    $indent = $indent ?? false;
@endphp
<div class="flex items-center gap-3 px-5 py-3 {{ $indent ? 'pl-10' : '' }} hover:bg-blue-50/40 transition-colors group">
    <div class="flex items-center gap-3 flex-1 min-w-0">
        <span class="w-7 h-7 rounded-lg bg-gray-100 group-hover:bg-blue-100 flex items-center justify-center transition-colors shrink-0">
            <i class="fas {{ $item['icon'] }} text-gray-500 group-hover:text-blue-600 text-xs transition-colors"></i>
        </span>
        <span class="text-sm text-gray-700 group-hover:text-gray-900 truncate">{{ $item['label'] }}</span>
    </div>

    <div class="flex items-center gap-2 shrink-0">
        {{-- Akses Lihat --}}
        @if($readInherited)
        <span class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-green-200 bg-green-50 w-[70px] justify-center"
              title="Akses dari role — tidak perlu ditambahkan">
            <i class="fas fa-lock text-green-500 text-[10px]"></i>
            <span class="text-xs text-green-700">Role</span>
        </span>
        @else
        <label class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50 transition-colors">
            <input type="checkbox" name="permissions[]" value="{{ $perm }}"
                   data-kind="read"
                   @change="onToggle($el)"
                   {{ $readDirect ? 'checked' : '' }}
                   class="w-3.5 h-3.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
            <span class="text-xs text-gray-600"><i class="fas fa-eye text-blue-400 mr-0.5"></i>Lihat</span>
        </label>
        @endif

        {{-- Akses Edit --}}
        @if(!$hasEdit)
        <span class="text-[10px] text-gray-300 px-2.5 py-1 italic w-[62px] text-center">lihat saja</span>
        @elseif($editInherited)
        <span class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-green-200 bg-green-50 w-[70px] justify-center"
              title="Akses dari role — tidak perlu ditambahkan">
            <i class="fas fa-lock text-green-500 text-[10px]"></i>
            <span class="text-xs text-green-700">Role</span>
        </span>
        @else
        <label class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-gray-200 cursor-pointer hover:bg-amber-50 transition-colors">
            <input type="checkbox" name="permissions[]" value="{{ $editPerm }}"
                   data-kind="edit" data-read="{{ $perm }}" data-read-inherited="{{ $readInherited ? '1' : '0' }}"
                   @change="onToggle($el)"
                   {{ $editDirect ? 'checked' : '' }}
                   class="w-3.5 h-3.5 rounded border-gray-300 text-amber-600 focus:ring-amber-500 cursor-pointer">
            <span class="text-xs text-gray-600"><i class="fas fa-pen text-amber-400 mr-0.5"></i>Edit</span>
        </label>
        @endif
    </div>
</div>
