@php
    use App\Http\Controllers\RoleController;
    $perm     = $item['permission'];
    $editPerm = RoleController::editPermissionName($perm);
    $hasEdit  = RoleController::permissionHasEdit($perm);
    $readOn   = in_array($perm, $rolePermissions);
    $editOn   = in_array($editPerm, $rolePermissions);
    $indent   = $indent ?? false;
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
        <label class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-gray-200 cursor-pointer hover:bg-gray-50 transition-colors">
            <input type="checkbox" name="permissions[]" value="{{ $perm }}"
                   data-kind="read"
                   @change="onToggle($el)"
                   {{ $readOn ? 'checked' : '' }}
                   class="w-3.5 h-3.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer">
            <span class="text-xs text-gray-600"><i class="fas fa-eye text-blue-400 mr-0.5"></i>Lihat</span>
        </label>

        {{-- Akses Edit --}}
        @if($hasEdit)
        <label class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-gray-200 cursor-pointer hover:bg-amber-50 transition-colors">
            <input type="checkbox" name="permissions[]" value="{{ $editPerm }}"
                   data-kind="edit" data-read="{{ $perm }}"
                   @change="onToggle($el)"
                   {{ $editOn ? 'checked' : '' }}
                   class="w-3.5 h-3.5 rounded border-gray-300 text-amber-600 focus:ring-amber-500 cursor-pointer">
            <span class="text-xs text-gray-600"><i class="fas fa-pen text-amber-400 mr-0.5"></i>Edit</span>
        </label>
        @else
        <span class="text-[10px] text-gray-300 px-2.5 py-1 italic w-[62px] text-center">lihat saja</span>
        @endif
    </div>
</div>
