@php
    /** @var \App\Models\TeamSsoConnection|null $connection */
    $providers = [
        'oidc' => 'Generic OIDC',
        'okta' => 'Okta',
        'entra' => 'Microsoft Entra ID',
        'google_workspace' => 'Google Workspace',
    ];
@endphp

<div class="space-y-1.5">
    <label for="sso-name" class="block text-xs font-medium text-slate-300">Display name</label>
    <input id="sso-name" name="name" type="text" required maxlength="120"
           value="{{ old('name', $connection?->name ?? 'Corporate SSO') }}"
           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition @error('name') border-red-500/50 @enderror">
    @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
</div>

<div class="space-y-1.5">
    <label for="sso-provider" class="block text-xs font-medium text-slate-300">Provider</label>
    <select id="sso-provider" name="provider" required
            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition @error('provider') border-red-500/50 @enderror">
        @foreach ($providers as $value => $label)
            <option value="{{ $value }}" @selected(old('provider', $connection?->provider ?? 'oidc') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    @error('provider')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
</div>

<div class="space-y-1.5">
    <label for="sso-issuer" class="block text-xs font-medium text-slate-300">Issuer URL</label>
    <p class="text-[11px] text-slate-500">OIDC issuer (discovery at <code class="text-slate-400">/.well-known/openid-configuration</code>)</p>
    <input id="sso-issuer" name="issuer" type="url" required maxlength="500"
           value="{{ old('issuer', $connection?->issuer) }}"
           placeholder="https://login.microsoftonline.com/{tenant}/v2.0"
           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition font-mono @error('issuer') border-red-500/50 @enderror">
    @error('issuer')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
</div>

<div class="grid gap-4 sm:grid-cols-2">
    <div class="space-y-1.5">
        <label for="sso-client-id" class="block text-xs font-medium text-slate-300">Client ID</label>
        <input id="sso-client-id" name="client_id" type="text" required maxlength="255"
               value="{{ old('client_id', $connection?->client_id) }}"
               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition font-mono @error('client_id') border-red-500/50 @enderror">
        @error('client_id')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
    </div>
    <div class="space-y-1.5">
        <label for="sso-client-secret" class="block text-xs font-medium text-slate-300">
            Client secret
            @if ($connection)<span class="text-slate-500 font-normal">(leave blank to keep)</span>@endif
        </label>
        <input id="sso-client-secret" name="client_secret" type="password" maxlength="2000"
               @if (! $connection) required @endif
               autocomplete="new-password"
               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition font-mono @error('client_secret') border-red-500/50 @enderror">
        @error('client_secret')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
    </div>
</div>

<div class="space-y-1.5">
    <label for="sso-domains" class="block text-xs font-medium text-slate-300">Allowed email domains</label>
    <p class="text-[11px] text-slate-500">Comma-separated. Only these domains can use this SSO.</p>
    <input id="sso-domains" name="allowed_email_domains" type="text" required
           value="{{ old('allowed_email_domains', $connection ? implode(', ', $connection->normalizedDomains()) : '') }}"
           placeholder="acme.com, acme.co.uk"
           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition @error('allowed_email_domains') border-red-500/50 @enderror">
    @error('allowed_email_domains')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
</div>

<div class="grid gap-4 sm:grid-cols-2">
    <div class="space-y-1.5">
        <label for="sso-role" class="block text-xs font-medium text-slate-300">Default role (JIT)</label>
        <select id="sso-role" name="default_role" required
                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
            @foreach (['developer' => 'Developer', 'viewer' => 'Viewer', 'admin' => 'Admin'] as $value => $label)
                <option value="{{ $value }}" @selected(old('default_role', $connection?->default_role ?? 'developer') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="space-y-1.5">
        <label for="sso-scopes" class="block text-xs font-medium text-slate-300">Scopes <span class="text-slate-500 font-normal">(optional)</span></label>
        <input id="sso-scopes" name="scopes" type="text"
               value="{{ old('scopes', $connection && is_array($connection->scopes) ? implode(' ', $connection->scopes) : '') }}"
               placeholder="openid profile email"
               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition font-mono">
    </div>
</div>
