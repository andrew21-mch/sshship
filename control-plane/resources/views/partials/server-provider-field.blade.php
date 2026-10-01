@php
    $providerOptions = $providerOptions ?? app(\App\Services\ServerProviderDetector::class)->options();
    $selected = old('provider', $selectedProvider ?? 'auto');
@endphp
<div class="space-y-1.5">
    <label class="block text-xs font-medium text-slate-300" for="provider">Provider</label>
    <select id="provider" name="provider"
            class="{{ $inputClass ?? 'field' }}">
        <option value="auto" @selected($selected === 'auto' || $selected === '' || $selected === null)>
            Auto-detect from host / IP
        </option>
        @foreach($providerOptions as $opt)
            <option value="{{ $opt['id'] }}" @selected($selected === $opt['id'])>
                {{ $opt['label'] }}
            </option>
        @endforeach
    </select>
    <p class="text-[11px] text-slate-500">
        Optional. If you leave Auto-detect, we guess from the hostname or reverse DNS when possible (not always possible for bare IPs / custom domains).
    </p>
    @error('provider')
        <p class="text-xs text-red-400">{{ $message }}</p>
    @enderror
</div>
