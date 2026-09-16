@php
    $selectedGroupId = old('server_group_id', isset($server) ? $server->server_group_id : null);
    $groups = $serverGroups ?? collect();
@endphp
<div class="space-y-1.5">
    <label class="block text-xs font-medium text-slate-300" for="server_group_id">Group</label>
    <select id="server_group_id" name="server_group_id"
            class="{{ $selectClass ?? 'field' }}">
        <option value="">Ungrouped</option>
        @foreach($groups as $group)
            <option value="{{ $group->id }}" @selected((string) $selectedGroupId === (string) $group->id)>
                {{ $group->name }}
            </option>
        @endforeach
    </select>
    @error('server_group_id')
        <p class="text-xs text-red-400">{{ $message }}</p>
    @enderror
    <input id="server_group_name" name="server_group_name" type="text"
           value="{{ old('server_group_name') }}"
           placeholder="Or type a new group name"
           class="{{ $inputClass ?? 'field' }} mt-2">
    <p class="text-[11px] text-slate-500">
        Optional. Use groups like Production, Staging, or EU to organize servers.
    </p>
    @error('server_group_name')
        <p class="text-xs text-red-400">{{ $message }}</p>
    @enderror
</div>
