@extends('layouts.app')

@section('title', 'Create project')
@section('description', 'Configure a new project for Git or upload-based deployments on StackPilot.')

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Create</span>
@endsection

@section('content')
<div class="w-full max-w-none space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Create project</h1>
        <p class="mt-1 text-sm text-slate-400">Pick a template, choose a server, and set how to build. You can add NGINX, SSL, and other extras later.</p>
    </div>

    @if ($servers->isEmpty())
        @include('partials.empty-state', [
            'title' => 'Add a server first',
            'description' => 'Projects deploy to a VPS you connect over SSH. Create a server, then come back here.',
            'icon' => 'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01',
            'ctaHref' => route('servers.create'),
            'ctaLabel' => 'Add a server',
            'secondaryHref' => route('docs').'#ssh-key',
            'secondaryLabel' => 'SSH setup guide →',
        ])
    @else

    {{-- Template picker --}}
    <div class="panel p-6 space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Start from a template</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Pre-fills build commands, NGINX config, and process restart for your stack. You can edit everything after.</p>
            </div>
            <button type="button" id="clear-template"
                    class="hidden text-[11px] text-slate-500 hover:text-red-400 transition-colors">
                Clear template
            </button>
        </div>

        <div class="relative" id="template-combobox">
            <label class="block text-xs font-medium text-slate-300 mb-1.5" for="template-search">Template</label>
            <div class="relative flex items-stretch gap-0">
                <input type="text" id="template-search" autocomplete="off" spellcheck="false"
                       role="combobox" aria-expanded="false" aria-controls="template-listbox" aria-autocomplete="list"
                       placeholder="Search templates…"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 pl-3.5 pr-10 py-2.5 text-sm text-slate-200 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                <button type="button" id="template-dropdown-toggle" tabindex="-1"
                        class="absolute right-0 top-0 h-full px-2.5 rounded-r-lg text-slate-500 hover:text-slate-300 hover:bg-slate-800/80 transition outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40"
                        aria-label="Show all templates">
                    <svg class="h-4 w-4 transition-transform duration-200" id="template-chevron" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                    </svg>
                </button>
            </div>
            <ul id="template-listbox" role="listbox" tabindex="-1"
                class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-slate-700 bg-slate-950 py-1 shadow-lg shadow-black/30 hidden">
            </ul>
        </div>

        {{-- Icons for template dropdown (<use href="#tpl-icon-*">) — same SVGs as the old card picker --}}
        <svg xmlns="http://www.w3.org/2000/svg" class="absolute h-0 w-0 overflow-hidden" aria-hidden="true">
            <symbol id="tpl-icon-laravel" viewBox="0 0 50 52">
                <path fill="#FF2D20" d="M49.626 11.564a.809.809 0 0 1 .028.209v10.972a.8.8 0 0 1-.402.694l-9.209 5.302V39.25c0 .286-.152.55-.4.694L20.42 51.01c-.044.025-.092.041-.14.058-.018.006-.035.017-.054.022a.805.805 0 0 1-.41 0c-.022-.006-.042-.018-.063-.026-.044-.016-.09-.03-.132-.054L.402 39.944A.801.801 0 0 1 0 39.25V6.334c0-.072.01-.143.028-.21.006-.023.02-.044.028-.067.015-.042.029-.085.051-.124.015-.026.037-.047.055-.071.023-.032.044-.065.071-.093.023-.023.053-.04.079-.06.029-.022.055-.047.088-.065h.001l9.61-5.533a.802.802 0 0 1 .8 0l9.61 5.533h.002c.032.018.057.043.086.065.026.02.056.037.079.06.027.028.048.061.072.093.017.024.04.045.054.071.023.04.036.082.052.124.008.023.022.044.028.068a.809.809 0 0 1 .028.209v20.559l8.008-4.611v-10.51c0-.07.01-.142.028-.208.007-.024.02-.045.028-.068.016-.042.03-.085.052-.124.015-.026.037-.047.054-.071.024-.032.045-.065.072-.093.023-.023.052-.04.079-.06.029-.022.055-.047.087-.065l9.61-5.533a.801.801 0 0 1 .8 0l9.61 5.533c.034.018.06.043.09.065.025.02.054.037.077.06.028.028.048.061.072.093.018.024.04.045.054.071.023.039.036.082.052.124.009.023.022.044.028.068zm-1.574 10.718v-9.124l-3.363 1.936-4.646 2.675v9.124l8.01-4.611zm-9.61 16.505v-9.13l-4.57 2.61-13.05 7.448v9.216l17.62-10.144zM1.602 7.719v31.53l17.618 10.144v-9.214l-9.204-5.209-.003-.002-.004-.002c-.031-.018-.057-.044-.086-.066-.025-.02-.054-.036-.076-.058l-.002-.003c-.026-.027-.047-.059-.07-.09-.018-.024-.04-.047-.054-.073-.022-.038-.035-.08-.05-.12-.01-.025-.023-.046-.029-.071a.807.807 0 0 1-.028-.208V9.655L6.248 6.98 1.602 7.719zm8.81-5.992L2.405 6.334l8.005 4.609 8.006-4.61-8.006-4.606zm4.164 28.764l4.645-2.674V7.719l-3.363 1.936-4.646 2.675v20.598l3.364-1.936zM39.243 7.164l-8.006 4.609 8.006 4.609 8.005-4.61-8.005-4.608zm-.801 10.605l-4.646-2.675-3.363-1.936v9.124l4.645 2.674 3.364 1.937v-9.124zM20.02 38.866l11.743-6.704 5.87-3.35-7.982-4.597-9.211 5.303-8.207 4.726 7.787 4.622z"/>
            </symbol>
            <symbol id="tpl-icon-nodejs" viewBox="0 0 24 24">
                <path fill="#539E43" d="M11.998 24c-.321 0-.641-.084-.922-.247l-2.936-1.737c-.438-.245-.224-.332-.08-.382.585-.203.703-.25 1.328-.604.066-.037.152-.023.22.015l2.256 1.339c.082.045.198.045.275 0l8.795-5.076c.082-.047.134-.141.134-.238V6.921c0-.099-.053-.192-.137-.242l-8.791-5.072c-.081-.047-.189-.047-.271 0L3.075 6.68c-.084.05-.139.145-.139.243v10.149c0 .097.055.189.137.236l2.408 1.392c1.307.654 2.108-.116 2.108-.891V7.787c0-.142.114-.253.256-.253h1.115c.139 0 .255.111.255.253v10.021c0 1.745-.95 2.745-2.604 2.745-.508 0-.909 0-2.026-.551L2.28 18.675c-.57-.329-.922-.944-.922-1.603V6.921c0-.659.352-1.275.922-1.603l8.795-5.082c.557-.315 1.296-.315 1.848 0l8.794 5.082c.57.329.924.944.924 1.603v10.151c0 .659-.354 1.273-.924 1.603l-8.794 5.077c-.281.162-.601.247-.925.247zm2.718-6.989c-3.855 0-4.663-1.77-4.663-3.254 0-.141.115-.253.256-.253h1.138c.127 0 .233.092.252.217.172 1.16.684 1.746 3.017 1.746 1.857 0 2.645-.42 2.645-1.407 0-.568-.225-.99-3.114-1.273-2.416-.238-3.911-.77-3.911-2.699 0-1.778 1.498-2.838 4.009-2.838 2.82 0 4.218.979 4.394 3.081.006.07-.018.139-.063.191a.256.256 0 0 1-.188.083h-1.142a.253.253 0 0 1-.248-.206c-.275-1.221-.943-1.611-2.753-1.611-2.027 0-2.263.706-2.263 1.234 0 .642.279.829 3.019 1.191 2.712.358 4.007.866 4.007 2.773-.002 1.923-1.602 3.025-4.392 3.025z"/>
            </symbol>
            <symbol id="tpl-icon-static" viewBox="0 0 24 24">
                <path fill="#E44D26" d="M1.5 0h21l-1.91 21.563L11.977 24l-8.565-2.438L1.5 0zm7.031 9.75l-.232-2.718 10.059.003.23-2.622L5.412 4.41l.698 8.01h9.126l-.326 3.426-2.91.804-2.955-.81-.188-2.11H6.248l.33 4.171L12 19.351l5.379-1.443.744-8.157H8.531z"/>
            </symbol>
            <symbol id="tpl-icon-vue" viewBox="0 0 24 24">
                <path fill="#41B883" d="M24 1.61h-9.94L12 5.16 9.94 1.61H0l12 20.78zM12 14.08L5.16 2.23h4.43L12 6.29l2.41-4.06h4.43z"/>
                <path fill="#34495E" d="M12 14.08L5.16 2.23h4.43L12 6.29l2.41-4.06h4.43z"/>
            </symbol>
            <symbol id="tpl-icon-react" viewBox="0 0 24 24">
                <path fill="#61DAFB" d="M14.448 13.408c-.285.084-.594.168-.907.243.072.295.135.588.186.876.511 2.894.179 5.217-.988 5.881-1.138.648-3.248-.227-5.377-2.292-.208-.2-.414-.412-.618-.633a19.165 19.165 0 0 1-.666.768C4.199 20.13 2.14 21.02.994 20.365-.153 19.71-.472 17.378.04 14.484c.054-.301.12-.604.198-.909a18.88 18.88 0 0 1-.916-.244C-2.553 12.468-3.788 11.1-3.788 9.945c0-1.147 1.235-2.515 3.11-3.283.283-.119.58-.226.886-.321a19.015 19.015 0 0 1-.19-.886C-.495 2.561-.177.238.994-.417 2.14-1.063 4.198-.175 6.078 1.783c.215.228.43.47.639.726.217-.24.441-.47.669-.686 2.13-2.064 4.24-2.938 5.377-2.29 1.168.663 1.497 2.993.979 5.892-.048.279-.107.564-.177.852.3.08.592.168.872.262 1.867.624 3.066 1.586 3.066 2.884 0 1.362-1.264 2.389-3.055 3.485zm-2.527-8.614c-.163-.59-.346-1.14-.551-1.641-.693-1.705-1.555-2.725-2.316-2.725-.761 0-1.623 1.02-2.316 2.725-.205.5-.389 1.052-.552 1.641a19.17 19.17 0 0 1 2.868-.217 19.17 19.17 0 0 1 2.867.217zm.652 1.574a18.07 18.07 0 0 0-.73-.083 20.517 20.517 0 0 0-2.79-.19c-.963 0-1.9.065-2.79.19-.247.033-.49.07-.73.113.144.647.318 1.307.524 1.966.207.66.44 1.31.695 1.935.567-1.245 1.134-2.612 1.694-4.013.561 1.4 1.127 2.768 1.695 4.013.255-.625.488-1.276.694-1.935.207-.66.381-1.32.524-1.966zM9.054 9.945l-.695-1.965-.695 1.965.695 1.965.695-1.965zm-4.46 6.51c.21.213.43.418.659.612 1.494 1.28 3.027 2.021 3.784 1.582.757-.43.975-2.13.495-4.476a20.337 20.337 0 0 1-1.966-.812 20.11 20.11 0 0 1-1.795-1.024c-.35.52-.68 1.057-.988 1.609-.31.553-.583 1.098-.821 1.631.2.297.41.584.632.878zm-2.88-5.51c-1.43.697-2.281 1.53-2.281 2.128 0 .598.851 1.431 2.281 2.128.352.172.733.33 1.13.476.145-.483.312-.976.5-1.474A19.73 19.73 0 0 1 2.6 12a19.73 19.73 0 0 1 .644-2.038c-.397.147-.778.305-1.13.483zm7.341 9.137c.757.43 2.29-.302 3.784-1.582.23-.194.449-.399.659-.612.222-.294.433-.58.632-.878-.238-.533-.511-1.078-.82-1.631a19.618 19.618 0 0 1-.989-1.609 20.11 20.11 0 0 1-1.795 1.024 20.337 20.337 0 0 1-1.966.812c-.48 2.346-.262 4.046.495 4.476zm6.478-9.137c-.352-.178-.733-.336-1.13-.483A19.73 19.73 0 0 1 15.048 12a19.73 19.73 0 0 1-.644 2.038c.397.147.778.305 1.13.476 1.43.697 2.281 1.53 2.281 2.128 0-.598-.851-1.431-2.281-2.128zM12 12a2.055 2.055 0 1 0 0-4.11A2.055 2.055 0 0 0 12 12z"/>
            </symbol>
            <symbol id="tpl-icon-python" viewBox="0 0 24 24">
                <path fill="#387EB8" d="M11.914 0C5.82 0 6.2 2.656 6.2 2.656l.007 2.752h5.814v.826H3.9S0 5.789 0 11.969c0 6.18 3.403 5.963 3.403 5.963h2.031v-2.867s-.109-3.402 3.35-3.402h5.766s3.24.052 3.24-3.131V3.19S18.28 0 11.914 0zm-3.21 1.843a1.047 1.047 0 1 1 0 2.094 1.047 1.047 0 0 1 0-2.094z"/>
                <path fill="#FFE052" d="M12.086 24c6.094 0 5.714-2.656 5.714-2.656l-.007-2.752H12v-.826h8.1S24 18.211 24 12.031c0-6.18-3.403-5.963-3.403-5.963h-2.031v2.867s.109 3.402-3.35 3.402H9.45s-3.24-.052-3.24 3.131v5.342S5.72 24 12.086 24zm3.21-1.843a1.047 1.047 0 1 1 0-2.094 1.047 1.047 0 0 1 0 2.094z"/>
            </symbol>
            <symbol id="tpl-icon-docker" viewBox="0 0 24 24" fill="none">
                <path fill="#2496ED" d="M13.983 11.078h2.119a.186.186 0 0 0 .186-.185V9.006a.186.186 0 0 0-.186-.186h-2.119a.185.185 0 0 0-.185.185v1.888c0 .102.083.185.185.185m-2.954-5.43h2.118a.186.186 0 0 0 .186-.186V3.574a.186.186 0 0 0-.186-.185h-2.118a.185.185 0 0 0-.185.185v1.888c0 .102.082.185.185.185m0 2.716h2.118a.187.187 0 0 0 .186-.186V6.29a.186.186 0 0 0-.186-.185h-2.118a.185.185 0 0 0-.185.185v1.887c0 .102.082.186.185.186m-2.93 0h2.12a.186.186 0 0 0 .184-.186V6.29a.185.185 0 0 0-.185-.185H8.1a.185.185 0 0 0-.185.185v1.887c0 .102.083.186.185.186m-2.964 0h2.119a.186.186 0 0 0 .185-.186V6.29a.185.185 0 0 0-.185-.185H5.136a.186.186 0 0 0-.186.185v1.887c0 .102.084.186.186.186m5.893 2.715h2.118a.186.186 0 0 0 .186-.185V9.006a.186.186 0 0 0-.186-.186h-2.118a.185.185 0 0 0-.185.185v1.888c0 .102.082.185.185.185m-2.93 0h2.12a.185.185 0 0 0 .184-.185V9.006a.185.185 0 0 0-.184-.186h-2.12a.185.185 0 0 0-.184.185v1.888c0 .102.083.185.185.185m-2.964 0h2.119a.185.185 0 0 0 .185-.185V9.006a.185.185 0 0 0-.184-.186h-2.12a.186.186 0 0 0-.186.186v1.887c0 .102.084.185.186.185m-2.92 0h2.12a.186.186 0 0 0 .184-.185V9.006a.185.185 0 0 0-.184-.186h-2.12a.185.185 0 0 0-.185.186v1.887c0 .102.083.185.185.185M23.763 9.89c-.065-.051-.672-.51-1.954-.51-.338.001-.676.03-1.01.087-.248-1.7-1.653-2.53-1.716-2.566l-.344-.199-.226.327c-.284.438-.49.922-.612 1.43-.23.97-.09 1.882.403 2.661-.595.332-1.55.413-1.744.42H.751a.751.751 0 0 0-.75.748 11.376 11.376 0 0 0 .692 4.062c.545 1.428 1.355 2.48 2.41 3.124 1.18.723 3.1 1.137 5.275 1.137.983.003 1.963-.086 2.93-.266a12.248 12.248 0 0 0 3.823-1.389c.98-.567 1.86-1.288 2.61-2.136 1.252-1.418 1.998-2.997 2.553-4.4h.221c1.372 0 2.215-.549 2.68-1.009.309-.293.55-.65.707-1.046l.098-.288Z"/>
            </symbol>
            <symbol id="tpl-icon-blank" viewBox="0 0 24 24" fill="none">
                <path stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
            </symbol>
        </svg>

        {{-- Selected template badge --}}
        <p id="tpl-applied" class="hidden text-xs text-emerald-400">
            ✓ Template applied — review and adjust the pre-filled fields below.
        </p>
    </div>

    <form method="POST" action="{{ route('projects.store') }}" class="space-y-5" id="project-form">
        @csrf

        {{-- General --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">General</h2>

            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="name">Project name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" required
                           placeholder="my-api"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="server_id">Primary server</label>
                    <select id="server_id" name="server_id" required
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition appearance-none">
                        <option value="">Select server…</option>
                        @foreach ($servers as $server)
                            <option value="{{ $server->id }}" @selected(old('server_id') == $server->id)>
                                {{ $server->name }} ({{ $server->host }})
                            </option>
                        @endforeach
                    </select>
                    @error('server_id')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            @if ($servers->count() > 1)
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300">Additional servers <span class="text-slate-600">(optional — multi-server deploy)</span></label>
                <div class="grid sm:grid-cols-2 gap-2">
                    @foreach ($servers as $server)
                    <label class="flex items-center gap-2.5 rounded-lg border border-slate-800 bg-slate-900/50 px-3 py-2 cursor-pointer hover:border-slate-700 transition-colors">
                        <input type="checkbox" name="additional_server_ids[]" value="{{ $server->id }}"
                               @checked(in_array($server->id, old('additional_server_ids', [])))
                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-slate-300 truncate">{{ $server->name }}</p>
                            <p class="text-[10px] text-slate-600 truncate">{{ $server->host }}</p>
                        </div>
                    </label>
                    @endforeach
                </div>
            </div>
            @endif

            @include('projects.partials.load-balancing', ['servers' => $servers, 'limits' => $limits, 'project' => null])

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="deploy_path">Deploy path on server</label>
                <input id="deploy_path" name="deploy_path" type="text" value="{{ old('deploy_path') }}" required
                       placeholder="/opt/deploys/my-app"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                <p class="text-[11px] text-slate-500">Auto-filled from project name. Absolute path on the target VPS where code will be cloned.</p>
                @error('deploy_path')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Source --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Source</h2>

            <div class="flex gap-3">
                <label class="flex-1 relative cursor-pointer">
                    <input type="radio" name="deployment_type" value="git" id="type-git"
                           @checked(old('deployment_type', 'git') === 'git') class="peer sr-only">
                    <div class="rounded-lg border border-slate-700 bg-slate-950 p-4 transition peer-checked:border-sky-500/60 peer-checked:bg-sky-500/5">
                        <p class="text-sm font-medium text-slate-200">Git repository</p>
                        <p class="text-xs text-slate-500 mt-0.5">Clone / pull from GitHub, GitLab, or any remote</p>
                    </div>
                </label>
                <label class="flex-1 relative cursor-pointer">
                    <input type="radio" name="deployment_type" value="upload" id="type-upload"
                           @checked(old('deployment_type') === 'upload') class="peer sr-only">
                    <div class="rounded-lg border border-slate-700 bg-slate-950 p-4 transition peer-checked:border-violet-500/60 peer-checked:bg-violet-500/5">
                        <p class="text-sm font-medium text-slate-200">.zip upload</p>
                        <p class="text-xs text-slate-500 mt-0.5">Upload an artifact from the project page</p>
                    </div>
                </label>
                <label class="flex-1 relative cursor-pointer">
                    <input type="radio" name="deployment_type" value="docker" id="type-docker"
                           @checked(old('deployment_type') === 'docker') class="peer sr-only">
                    <div class="rounded-lg border border-slate-700 bg-slate-950 p-4 transition peer-checked:border-sky-500/60 peer-checked:bg-sky-500/5">
                        <p class="text-sm font-medium text-slate-200">Docker Compose</p>
                        <p class="text-xs text-slate-500 mt-0.5">Same as Git plus <code class="text-slate-600">docker compose up --build -d</code>. Installs Docker if missing (root or passwordless sudo).</p>
                    </div>
                </label>
            </div>

            <div id="git-fields" class="space-y-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="repo_url">Repository URL</label>
                    <input id="repo_url" name="repo_url" type="text" value="{{ old('repo_url') }}"
                           placeholder="git@github.com:user/repo.git"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    @error('repo_url')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="grid md:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="branch">Branch</label>
                        <input id="branch" name="branch" type="text" value="{{ old('branch', 'main') }}"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                        @error('branch')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="git_deploy_key">
                            SSH deploy key <span class="text-slate-600 font-normal">(optional — uses server key if blank)</span>
                        </label>
                        <textarea id="git_deploy_key" name="git_deploy_key" rows="3"
                                  placeholder="-----BEGIN OPENSSH PRIVATE KEY-----..."
                                  class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-700 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition resize-none">{{ old('git_deploy_key') }}</textarea>
                        <p class="text-[11px] text-slate-500">If left blank, the server's SSH key is used for git operations.</p>
                        @error('git_deploy_key')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="git_http_token">
                        Git HTTPS token (PAT) <span class="text-slate-600 font-normal">(optional — for https:// repo URLs)</span>
                    </label>
                    <input id="git_http_token" name="git_http_token" type="password" value="{{ old('git_http_token') }}"
                           placeholder="github_pat_…"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-700 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    <p class="text-[11px] text-slate-500">
                        Used only when your repo URL starts with <code class="text-slate-400">https://</code>. For GitHub, grant <code class="text-slate-400">repo</code> scope (classic) or repository read access (fine-grained).
                    </p>
                    @error('git_http_token')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        {{-- Build commands --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Build pipeline</h2>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="build_commands">Build commands</label>
                @php $isDockerOld = old('deployment_type') === 'docker'; @endphp
                <textarea id="build_commands" name="build_commands" rows="6"
                          data-placeholder-default="One command per line:&#10;mkdir -p /opt/deploys/my-app&#10;chown -R www-data:www-data /opt/deploys/my-app&#10;chmod -R 755 /opt/deploys/my-app"
                          data-placeholder-docker="Optional — e.g. docker compose pull&#10;Or: docker compose run --rm app php artisan migrate --force"
                          placeholder="{{ $isDockerOld ? 'Optional — e.g. docker compose pull' . "\n" . 'Or: docker compose run --rm app php artisan migrate --force' : 'One command per line:' . "\n" . 'mkdir -p /opt/deploys/my-app' . "\n" . 'chown -R www-data:www-data /opt/deploys/my-app' . "\n" . 'chmod -R 755 /opt/deploys/my-app' }}"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition resize-none">{{ old('build_commands') }}</textarea>
                <p id="build-pipeline-hint-default" class="text-[11px] text-slate-500 leading-relaxed {{ $isDockerOld ? 'hidden' : '' }}">
                    One command per line. Commands run in order; if one fails, the deploy stops and the error shows in the logs.
                </p>
                <p id="build-pipeline-hint-docker" class="text-[11px] text-slate-500 leading-relaxed {{ $isDockerOld ? '' : 'hidden' }}">
                    <span class="font-medium text-slate-400">Docker Compose pipeline:</span>
                    after these commands (if any), StackPilot runs <code class="text-slate-400">docker compose up --build -d</code>, which pulls base images and builds service images from your Dockerfile(s). Use build commands for things like <code class="text-slate-400">docker compose pull</code> or migrations, if you need them before the stack starts.
                </p>
                @error('build_commands')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Advanced options (collapsed) --}}
        <details class="panel group overflow-hidden" id="advanced-options">
            <summary class="cursor-pointer list-none px-6 py-4 flex items-center justify-between gap-3 select-none hover:bg-slate-900/40 transition-colors">
                <div>
                    <h2 class="text-sm font-semibold text-slate-200">Advanced options</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">NGINX, SSL, health URL, notifications, restart, zero-downtime. Optional for first deploy.</p>
                </div>
                <span class="text-xs text-sky-400 group-open:hidden">Show</span>
                <span class="text-xs text-slate-500 hidden group-open:inline">Hide</span>
            </summary>
            <div class="space-y-5 border-t border-slate-800 px-6 py-5">

        {{-- NGINX --}}
        <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-5 space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">NGINX</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Let StackPilot write and reload an NGINX vhost automatically after every deploy.</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" id="nginx_enabled" name="nginx_enabled" value="1"
                           @checked(old('nginx_enabled'))
                           class="sr-only peer">
                    <div class="w-9 h-5 bg-slate-700 rounded-full peer peer-checked:bg-sky-500 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                    <span class="ml-2 text-xs text-slate-400 peer-checked:text-sky-400 transition-colors">Enable</span>
                </label>
            </div>

            <div id="nginx-fields" class="space-y-4" style="display:none">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="nginx_domain">Domain / IP</label>
                    <input id="nginx_domain" name="nginx_domain" type="text"
                           value="{{ old('nginx_domain') }}"
                           placeholder="example.com  or  203.0.113.10"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    <p class="text-[11px] text-slate-500">Used as <code class="text-slate-400">server_name</code> in the NGINX config.</p>
                    @error('nginx_domain')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>

                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="nginx_upstream_port">
                        Upstream port <span class="text-slate-600 font-normal">(Node/Next only)</span>
                    </label>
                    <div class="flex items-center gap-2">
                        <input id="nginx_upstream_port" name="nginx_upstream_port" type="number" min="1" max="65535"
                               value="{{ old('nginx_upstream_port', 3000) }}"
                               placeholder="3000"
                               class="w-32 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                        <button type="button" id="suggest-port-btn"
                                class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                            Suggest free port
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        If you have multiple Node apps on one server, give each one a different port, and make sure your app listens on the same <code class="text-slate-400">PORT</code>.
                    </p>
                    @error('nginx_upstream_port')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-medium text-slate-300" for="nginx_config">NGINX config <span class="text-slate-600 font-normal">(optional — auto-generated if blank)</span></label>
                        <button type="button" id="nginx-preview-btn"
                                class="text-[11px] text-sky-400 hover:text-sky-300 transition-colors">
                            Preview auto-config
                        </button>
                    </div>
                    <textarea id="nginx_config" name="nginx_config" rows="12"
                              placeholder="Leave blank to use the auto-generated config based on domain + deploy path."
                              class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition resize-none">{{ old('nginx_config') }}</textarea>
                    <p class="text-[11px] text-slate-500">
                        The full <code class="text-slate-400">server { … }</code> block. StackPilot writes this to
                        <code class="text-slate-400">/etc/nginx/sites-available/&lt;domain&gt;</code>, symlinks it, tests, and reloads NGINX.
                    </p>
                    @error('nginx_config')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        {{-- Health Check --}}
        <div class="rounded-xl border border-slate-800 bg-slate-950/40 p-5 space-y-4">
            <div>
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Post-deploy health URL</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Optional URL we ping after each deploy (and periodically) to show project health.
                    For continuous HTTP/TCP monitoring, use <a href="{{ route('uptime.index') }}" class="text-sky-400 hover:text-sky-300">Uptime</a>.
                </p>
            </div>
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="health_check_url">URL <span class="text-slate-600 font-normal">(optional)</span></label>
                <input id="health_check_url" name="health_check_url" type="url"
                       value="{{ old('health_check_url') }}"
                       placeholder="https://example.com/health"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                @error('health_check_url')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- SSL --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5" id="ssl-section">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">SSL / HTTPS</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Runs Certbot after NGINX setup to obtain a Let's Encrypt certificate. Requires NGINX to be enabled.</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" id="ssl_enabled" name="ssl_enabled" value="1"
                           @checked(old('ssl_enabled')) class="sr-only peer">
                    <div class="w-9 h-5 bg-slate-700 rounded-full peer peer-checked:bg-sky-500 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                    <span class="ml-2 text-xs text-slate-400 peer-checked:text-sky-400 transition-colors">Enable</span>
                </label>
            </div>
            <div id="ssl-fields" class="space-y-1.5" style="display:none">
                <label class="block text-xs font-medium text-slate-300" for="ssl_email">Email for Let's Encrypt <span class="text-slate-600 font-normal">(optional but recommended)</span></label>
                <input id="ssl_email" name="ssl_email" type="email"
                       value="{{ old('ssl_email') }}"
                       placeholder="admin@example.com"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                <p class="text-[11px] text-slate-500">Used for certificate expiry notifications.</p>
                @error('ssl_email')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Notifications --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Notifications</h2>
            <div class="grid md:grid-cols-2 gap-4">
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" name="notify_on_success" value="1" @checked(old('notify_on_success'))
                           class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-sky-500 focus:ring-sky-500/50">
                    <span class="text-sm text-slate-300">Notify on success</span>
                </label>
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" name="notify_on_failure" value="1" @checked(old('notify_on_failure', true))
                           class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-sky-500 focus:ring-sky-500/50">
                    <span class="text-sm text-slate-300">Notify on failure</span>
                </label>
            </div>
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="notify_email">Email <span class="text-slate-600 font-normal">(optional)</span></label>
                <input id="notify_email" name="notify_email" type="email" value="{{ old('notify_email') }}"
                       placeholder="ops@example.com"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
            </div>
            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="notify_slack_url">Slack webhook URL</label>
                    <input id="notify_slack_url" name="notify_slack_url" type="url" value="{{ old('notify_slack_url') }}"
                           placeholder="https://hooks.slack.com/services/…"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="notify_discord_url">Discord webhook URL</label>
                    <input id="notify_discord_url" name="notify_discord_url" type="url" value="{{ old('notify_discord_url') }}"
                           placeholder="https://discord.com/api/webhooks/…"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                </div>
            </div>
        </div>

        {{-- Process restart --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
            <div>
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Process restart</h2>
                <p class="text-xs text-slate-500 mt-0.5">Command to run after deployment. Non-fatal on failure.</p>
            </div>
            <input id="restart_command" name="restart_command" type="text" value="{{ old('restart_command') }}"
                   placeholder="systemctl restart myapp"
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition font-mono">
        </div>

        {{-- Zero-downtime --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <div>
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Zero-downtime deploys</h2>
                <p class="text-xs text-slate-500 mt-0.5">Uses a <code class="text-slate-400">releases/</code> folder with an atomic <code class="text-slate-400">current</code> symlink swap. Old releases are pruned.</p>
            </div>
            <label class="flex items-center gap-2.5 cursor-pointer">
                <input type="checkbox" name="zero_downtime" value="1" @checked(old('zero_downtime'))
                       class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-sky-500 focus:ring-sky-500/50">
                <span class="text-sm text-slate-300">Enable zero-downtime deploys</span>
            </label>
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="keep_releases">Releases to keep</label>
                <input id="keep_releases" name="keep_releases" type="number" min="2" max="20"
                       value="{{ old('keep_releases', 5) }}"
                       class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
            </div>
        </div>

            </div>
        </details>

        <div class="flex items-center gap-3">
            <button type="submit" class="btn-primary">
                Create project
            </button>
            <a href="{{ route('projects.index') }}" class="btn-ghost">
                Cancel
            </a>
        </div>
    </form>
    @endif
</div>

@if (! $servers->isEmpty())
<script>
(function () {
    const SUGGEST_PORT_URL_TEMPLATE = @json(url('servers/__SERVER_ID__/suggest-port.json'));

    async function suggestFreePort() {
        const serverId = document.getElementById('server_id')?.value;
        const portEl = document.getElementById('nginx_upstream_port');
        if (!serverId || !portEl) {
            alert('Select a server first.');
            return;
        }
        const btn = document.getElementById('suggest-port-btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Checking…'; }
        try {
            const url = SUGGEST_PORT_URL_TEMPLATE.replace('__SERVER_ID__', encodeURIComponent(serverId)) + '?start=3000&step=10';
            const r = await fetch(url, { headers: { 'Accept': 'application/json' }});
            const j = await r.json();
            if (!r.ok || !j.ok) throw new Error(j.message || 'Failed to check ports.');
            portEl.value = String(j.port || 3000);
            portEl.dispatchEvent(new Event('change'));
        } catch (e) {
            alert(e.message || 'Failed to suggest a port.');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Suggest free port'; }
        }
    }

    document.getElementById('suggest-port-btn')?.addEventListener('click', suggestFreePort);

    // ── Template picker (searchable) ───────────────────────────────────────────
    const TEMPLATE_ORDER = ['laravel', 'nodejs', 'static', 'spa', 'python', 'docker', 'blank'];
    const TEMPLATE_META = {
        laravel: {
            label: 'Laravel',
            desc: 'Composer, Artisan migrate, cache warm-up, PHP-FPM restart',
            search: 'laravel php artisan composer nginx symfony',
        },
        nodejs: {
            label: 'Node.js',
            desc: 'npm ci, npm run build, reverse-proxy NGINX, PM2 restart',
            search: 'node javascript express nest fastify bun',
        },
        static: {
            label: 'Static HTML',
            desc: 'Permissions, NGINX static file serving, no restart',
            search: 'html css site jamstack',
        },
        spa: {
            label: 'Vue / React SPA',
            desc: 'npm ci, npm run build, SPA-mode NGINX with try_files',
            search: 'vue react vite webpack angular svelte frontend spa',
        },
        python: {
            label: 'Python',
            desc: 'pip install, Gunicorn restart, reverse-proxy NGINX',
            search: 'python django flask fastapi gunicorn uvicorn',
        },
        docker: {
            label: 'Docker Compose',
            desc: 'Git + docker compose up --build (optional shell steps first)',
            search: 'docker compose container kubernetes k8s swarm',
        },
        blank: {
            label: 'Blank',
            desc: 'Start from scratch, all fields empty',
            search: 'empty custom',
        },
    };

    function escapeHtml(s) {
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/"/g, '&quot;');
    }

    const templateCombobox = document.getElementById('template-combobox');
    const templateSearch = document.getElementById('template-search');
    const templateList = document.getElementById('template-listbox');
    const templateToggle = document.getElementById('template-dropdown-toggle');
    const templateChevron = document.getElementById('template-chevron');

    let activeTpl = null;
    let templateListOpen = false;

    function metaMatches(key, q) {
        if (!q) {
            return true;
        }
        const m = TEMPLATE_META[key];
        if (!m) {
            return false;
        }
        const hay = (m.label + ' ' + m.desc + ' ' + (m.search || '')).toLowerCase();

        return hay.includes(q);
    }

    function templateIconMarkup(key) {
        const slot = (inner) =>
            `<span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-700/80 bg-slate-950">${inner}</span>`;
        if (key === 'spa') {
            return slot(
                `<span class="flex items-center gap-0.5" aria-hidden="true">` +
                    `<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg"><use href="#tpl-icon-vue"/></svg>` +
                    `<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg"><use href="#tpl-icon-react"/></svg>` +
                    `</span>`,
            );
        }
        if (key === 'blank') {
            return slot(
                `<svg class="h-5 w-5 text-slate-500" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><use href="#tpl-icon-blank"/></svg>`,
            );
        }
        const href = {
            laravel: '#tpl-icon-laravel',
            nodejs: '#tpl-icon-nodejs',
            static: '#tpl-icon-static',
            python: '#tpl-icon-python',
            docker: '#tpl-icon-docker',
        }[key];
        if (!href) {
            return '';
        }

        return slot(
            `<svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><use href="${href}"/></svg>`,
        );
    }

    function renderTemplateList() {
        if (!templateList || !templateSearch) {
            return;
        }
        const q = (templateSearch.value || '').trim().toLowerCase();
        const keys = TEMPLATE_ORDER.filter(k => TEMPLATES[k] && metaMatches(k, q));
        if (keys.length === 0) {
            templateList.innerHTML = '<li class="px-3 py-2.5 text-xs text-slate-500">No templates match your search.</li>';

            return;
        }
        templateList.innerHTML = keys.map((key) => {
            const m = TEMPLATE_META[key];
            const sel = activeTpl === key;

            return `<li role="none">
      <button type="button" role="option" data-tpl="${escapeHtml(key)}" aria-selected="${sel ? 'true' : 'false'}"
        class="tpl-opt flex w-full items-start gap-3 text-left px-3 py-2 hover:bg-slate-800/90 focus:bg-slate-800/90 focus:outline-none transition-colors ${sel ? 'bg-indigo-500/10 border-l-2 border-indigo-400' : 'border-l-2 border-transparent'}">
        ${templateIconMarkup(key)}
        <span class="min-w-0 flex-1">
          <span class="block text-sm font-medium text-slate-200">${escapeHtml(m.label)}</span>
          <span class="mt-0.5 block text-[11px] text-slate-500 leading-snug">${escapeHtml(m.desc)}</span>
        </span>
      </button>
    </li>`;
        }).join('');
    }

    function openTemplateList() {
        if (!templateList || !templateSearch) {
            return;
        }
        templateListOpen = true;
        templateList.classList.remove('hidden');
        templateSearch.setAttribute('aria-expanded', 'true');
        templateChevron?.classList.add('rotate-180');
        renderTemplateList();
    }

    function closeTemplateList() {
        if (!templateList || !templateSearch) {
            return;
        }
        templateListOpen = false;
        templateList.classList.add('hidden');
        templateSearch.setAttribute('aria-expanded', 'false');
        templateChevron?.classList.remove('rotate-180');
    }

    function toggleTemplateList() {
        if (templateListOpen) {
            closeTemplateList();
        } else {
            openTemplateList();
        }
    }

    function selectTemplate(key) {
        const m = TEMPLATE_META[key];
        applyTemplate(key);
        if (m) {
            templateSearch.value = m.label;
        }
        closeTemplateList();
    }

    // ── Project templates ──────────────────────────────────────────────────────
    const TEMPLATES = {
        laravel: {
            build: [
                'composer install --no-dev --optimize-autoloader',
                'php artisan migrate --force',
                'php artisan config:cache',
                'php artisan route:cache',
                'php artisan view:cache',
                'chown -R www-data:www-data .',
                'chmod -R 755 . storage bootstrap/cache',
            ].join('\n'),
            restart: 'systemctl restart php8.2-fpm',
            enableNginx: true,
            nginxTemplate: (domain, path) =>
`server {
    listen 80;
    server_name ${domain};
    root ${path}/public;
    index index.php index.html;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \\.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    access_log /var/log/nginx/${domain}-access.log;
    error_log  /var/log/nginx/${domain}-error.log;
}`,
        },
        nodejs: {
            build: [
                'npm ci',
                'npm run build 2>/dev/null || true',
                'chown -R www-data:www-data .',
            ].join('\n'),
            restart: 'PORT=${PORT:-3000} pm2 restart ecosystem.config.js --update-env 2>/dev/null || PORT=${PORT:-3000} pm2 start ecosystem.config.js',
            enableNginx: true,
            nginxTemplate: (domain, _path) =>
`server {
    listen 80;
    server_name ${domain};

    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_cache_bypass $http_upgrade;
    }

    access_log /var/log/nginx/${domain}-access.log;
    error_log  /var/log/nginx/${domain}-error.log;
}`,
        },
        static: {
            build: [
                'chown -R www-data:www-data .',
                'chmod -R 755 .',
            ].join('\n'),
            restart: '',
            enableNginx: true,
            nginxTemplate: (domain, path) =>
`server {
    listen 80;
    server_name ${domain};
    root ${path};
    index index.html index.htm;

    location / {
        try_files $uri $uri/ =404;
    }

    access_log /var/log/nginx/${domain}-access.log;
    error_log  /var/log/nginx/${domain}-error.log;
}`,
        },
        spa: {
            build: [
                'npm ci',
                'npm run build',
                'chown -R www-data:www-data .',
            ].join('\n'),
            restart: '',
            enableNginx: true,
            nginxTemplate: (domain, path) =>
`server {
    listen 80;
    server_name ${domain};
    root ${path}/dist;
    index index.html;

    location / {
        try_files $uri $uri/ /index.html;
    }

    location ~* \\.(js|css|png|jpg|svg|ico|woff2?)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }

    access_log /var/log/nginx/${domain}-access.log;
    error_log  /var/log/nginx/${domain}-error.log;
}`,
        },
        python: {
            build: [
                'pip install -r requirements.txt --quiet',
                'python manage.py migrate --noinput 2>/dev/null || true',
                'python manage.py collectstatic --noinput 2>/dev/null || true',
                'chown -R www-data:www-data .',
            ].join('\n'),
            restart: 'systemctl restart gunicorn',
            enableNginx: true,
            nginxTemplate: (domain, _path) =>
`server {
    listen 80;
    server_name ${domain};

    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    }

    access_log /var/log/nginx/${domain}-access.log;
    error_log  /var/log/nginx/${domain}-error.log;
}`,
        },
        docker: {
            deploymentType: 'docker',
            build: '',
            restart: 'docker compose restart',
            enableNginx: false,
            nginxTemplate: (_domain, _path) => '',
        },
        nextjs: {
            build: [
                'npm ci',
                'npm run build',
                'chown -R www-data:www-data .',
            ].join('\n'),
            restart: 'PORT=${PORT:-3000} pm2 reload nextjs --update-env 2>/dev/null || PORT=${PORT:-3000} pm2 start npm --name nextjs -- start',
            enableNginx: true,
            nginxTemplate: (domain, _path) =>
`server {
    listen 80;
    server_name ${domain};

    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_cache_bypass $http_upgrade;
    }

    access_log /var/log/nginx/${domain}-access.log;
    error_log  /var/log/nginx/${domain}-error.log;
}`,
        },
        blank: {
            build: '',
            restart: '',
            enableNginx: false,
            nginxTemplate: null,
        },
    };

    function applyTemplate(key) {
        const tpl = TEMPLATES[key];
        if (!tpl) return;
        activeTpl = key;

        const buildEl   = document.getElementById('build_commands');
        const restartEl = document.getElementById('restart_command');
        const nginxTgl  = document.getElementById('nginx_enabled');
        const nginxCfg  = document.getElementById('nginx_config');
        const domain    = document.getElementById('nginx_domain').value.trim() || 'example.com';
        const path      = document.getElementById('deploy_path').value.trim() || '/opt/deploys/my-app';

        buildEl.value   = tpl.build;
        restartEl.value = tpl.restart;

        // NGINX
        if (tpl.enableNginx && !nginxTgl.checked) {
            nginxTgl.checked = true;
            toggleNginx();
        }
        if (tpl.nginxTemplate && !nginxCfg.value.trim()) {
            let cfg = tpl.nginxTemplate(domain, path);
            // Node.js: ask which local port to proxy to (common: 3000/3010/8080).
            if (key === 'nodejs') {
                const port = (prompt('Node.js upstream port (localhost):', '3000') || '3000').trim();
                if (/^\d{2,5}$/.test(port)) {
                    cfg = cfg.replaceAll('127.0.0.1:3000', `127.0.0.1:${port}`);
                }
                // Ensure Connection upgrade mapping exists for websockets.
                if (!cfg.includes('map $http_upgrade $connection_upgrade')) {
                    cfg = `map $http_upgrade $connection_upgrade {\n    default upgrade;\n    '' close;\n}\n\n` + cfg;
                }
            }
            nginxCfg.value = cfg;
        }

        if (templateListOpen) {
            renderTemplateList();
        }

        if (tpl.deploymentType) {
            const radio = document.querySelector('[name=deployment_type][value="' + tpl.deploymentType + '"]');
            if (radio) {
                radio.checked = true;
            }
            syncDeploymentTypeUI();
        }

        document.getElementById('tpl-applied').classList.remove('hidden');
        document.getElementById('clear-template').classList.remove('hidden');
    }

    function clearTemplate() {
        activeTpl = null;
        if (templateSearch) {
            templateSearch.value = '';
        }
        closeTemplateList();
        if (templateList) {
            renderTemplateList();
        }
        document.getElementById('tpl-applied').classList.add('hidden');
        document.getElementById('clear-template').classList.add('hidden');
    }

    if (templateList) {
        templateList.addEventListener('mousedown', (e) => e.preventDefault());
        templateList.addEventListener('click', (e) => {
            const btn = e.target.closest('.tpl-opt');
            if (!btn || !btn.dataset.tpl) {
                return;
            }
            selectTemplate(btn.dataset.tpl);
        });
    }

    if (templateToggle) {
        templateToggle.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const opening = !templateListOpen;
            toggleTemplateList();
            if (opening && templateSearch) {
                templateSearch.focus();
            }
        });
    }

    if (templateSearch) {
        templateSearch.addEventListener('focus', () => {
            openTemplateList();
        });
        templateSearch.addEventListener('input', () => {
            if (!templateListOpen) {
                openTemplateList();
            } else {
                renderTemplateList();
            }
        });
        templateSearch.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeTemplateList();
                templateSearch.blur();
            }
        });
        templateSearch.addEventListener('blur', () => {
            setTimeout(() => {
                if (!templateCombobox || templateCombobox.contains(document.activeElement)) {
                    return;
                }
                closeTemplateList();
            }, 0);
        });
    }

    document.addEventListener('click', (e) => {
        if (!templateCombobox || !templateListOpen) {
            return;
        }
        if (!templateCombobox.contains(e.target)) {
            closeTemplateList();
        }
    });

    document.getElementById('clear-template').addEventListener('click', clearTemplate);

    // Re-apply nginx template when domain/path change while a template is active
    ['nginx_domain', 'deploy_path'].forEach(id => {
        document.getElementById(id)?.addEventListener('change', () => {
            if (!activeTpl) return;
            const tpl = TEMPLATES[activeTpl];
            if (!tpl?.nginxTemplate) return;
            const domain = document.getElementById('nginx_domain').value.trim() || 'example.com';
            const path   = document.getElementById('deploy_path').value.trim() || '/opt/deploys/my-app';
            const cfgEl  = document.getElementById('nginx_config');
            if (activeTpl === 'nodejs' && document.getElementById('nginx_is_reverse_proxy')?.checked) {
                cfgEl.value = nodeNginxConfig(
                    domain,
                    document.getElementById('nginx_upstream_port')?.value || '3000',
                    !!document.getElementById('nginx_include_www')?.checked,
                    !!document.getElementById('nginx_force_https')?.checked,
                );
            } else {
                cfgEl.value = tpl.nginxTemplate(domain, path);
            }
        });
    });

    // ── Auto-fill deploy path from project name
    const nameInput    = document.getElementById('name');
    const deployInput  = document.getElementById('deploy_path');
    const BASE_PATH    = '/opt/deploys/';
    let userEditedPath = false;

    function slugify(str) {
        return str.trim()
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }

    deployInput.addEventListener('input', () => { userEditedPath = true; });

    nameInput.addEventListener('input', () => {
        if (userEditedPath) return;
        const slug = slugify(nameInput.value);
        deployInput.value = slug ? BASE_PATH + slug : '';
    });

    // Toggle git fields
    const radios = document.querySelectorAll('[name=deployment_type]');
    const gitFields = document.getElementById('git-fields');
    const hintDefault = document.getElementById('build-pipeline-hint-default');
    const hintDocker = document.getElementById('build-pipeline-hint-docker');
    const buildCommandsEl = document.getElementById('build_commands');

    function syncDeploymentTypeUI() {
        const val = document.querySelector('[name=deployment_type]:checked')?.value;
        const showGit = val === 'git' || val === 'docker';
        const isDocker = val === 'docker';
        if (gitFields) {
            gitFields.style.display = showGit ? '' : 'none';
        }
        if (hintDefault) {
            hintDefault.classList.toggle('hidden', isDocker);
        }
        if (hintDocker) {
            hintDocker.classList.toggle('hidden', !isDocker);
        }
        if (buildCommandsEl) {
            const defPh = buildCommandsEl.getAttribute('data-placeholder-default') || '';
            const dockPh = buildCommandsEl.getAttribute('data-placeholder-docker') || '';
            buildCommandsEl.placeholder = isDocker ? dockPh.replace(/&#10;/g, '\n') : defPh.replace(/&#10;/g, '\n');
        }
    }

    radios.forEach(r => r.addEventListener('change', syncDeploymentTypeUI));
    syncDeploymentTypeUI();

    // Toggle NGINX fields
    const nginxToggle = document.getElementById('nginx_enabled');
    const nginxFields = document.getElementById('nginx-fields');
    function toggleNginx() {
        nginxFields.style.display = nginxToggle.checked ? '' : 'none';
    }
    nginxToggle.addEventListener('change', toggleNginx);
    toggleNginx();

    // Preview auto-config
    // SSL toggle
    const sslToggle = document.getElementById('ssl_enabled');
    const sslFields = document.getElementById('ssl-fields');
    function toggleSsl() { sslFields.style.display = sslToggle.checked ? '' : 'none'; }
    sslToggle.addEventListener('change', toggleSsl);
    toggleSsl();

    document.getElementById('nginx-preview-btn').addEventListener('click', function () {
        const domain = document.getElementById('nginx_domain').value.trim() || 'example.com';
        const deployPath = document.getElementById('deploy_path').value.trim() || '/opt/deploys/my-app';
        const upstreamPort = (document.getElementById('nginx_upstream_port')?.value || '3000').trim();
        const build = (document.getElementById('build_commands')?.value || '').toLowerCase();
        const restart = (document.getElementById('restart_command')?.value || '').toLowerCase();
        const looksLikeNode = build.includes('npm ') || build.includes('pnpm ') || build.includes('yarn ') || restart.includes('pm2') || restart.includes('node ');

        let cfg = '';
        if (looksLikeNode) {
            cfg = `server {\n    listen 80;\n    server_name ${domain};\n\n    location / {\n        proxy_pass http://127.0.0.1:${upstreamPort};\n        proxy_http_version 1.1;\n        proxy_set_header Upgrade $http_upgrade;\n        proxy_set_header Connection $connection_upgrade;\n        proxy_set_header Host $host;\n        proxy_set_header X-Real-IP $remote_addr;\n        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;\n        proxy_set_header X-Forwarded-Proto $scheme;\n        proxy_cache_bypass $http_upgrade;\n    }\n\n    access_log /var/log/nginx/${domain}-access.log;\n    error_log  /var/log/nginx/${domain}-error.log;\n}`;
            cfg = `map $http_upgrade $connection_upgrade {\n    default upgrade;\n    '' close;\n}\n\n` + cfg;
        } else {
            cfg = `server {\n    listen 80;\n    server_name ${domain};\n\n    root ${deployPath};\n    index index.html index.htm;\n\n    location / {\n        try_files $uri $uri/ =404;\n    }\n\n    access_log /var/log/nginx/${domain}-access.log;\n    error_log  /var/log/nginx/${domain}-error.log;\n}`;
        }

        const ta = document.getElementById('nginx_config');
        if (!ta.value.trim()) {
            ta.value = cfg;
        } else if (confirm('Replace current config with the auto-generated preview?')) {
            ta.value = cfg;
        }
    });
})();
</script>
@endif
@endsection
