<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Inicio' }} · {{ config('app.name') }}</title>
    @include('partials.favicons')
    {{-- Pliega el menú antes de pintar; Livewire reescribe los atributos de <html> al navegar. --}}
    <script>
        (() => {
            const apply = () => document.documentElement.classList.toggle('sidebar-mini', localStorage.getItem('neurobiz.sidebar') === 'mini');
            apply();
            if (! window.neurobizSidebarBound) {
                window.neurobizSidebarBound = true;
                document.addEventListener('livewire:navigating', (event) => event.detail?.onSwap?.(apply));
                document.addEventListener('livewire:navigated', apply);
            }
        })();
    </script>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
@php
    $nav = \App\Support\Navigation::items((bool) auth()->user()?->isAdmin());
    $navGroups = collect($nav)->filter(fn ($item) => isset($item['children']))->keyBy('key');
    $groupsInit = $navGroups->mapWithKeys(fn ($item) => [$item['key'] => (bool) $item['active']])->all();
    $moreActive = request()->routeIs('products.*', 'neuropass.*', 'settings.*', 'profile.*');
    $hideBottomNav = \App\Support\Navigation::hidesBottomNav();

    $navLink = fn (bool $active) => $active
        ? 'bg-white/20 text-white shadow-inner ring-1 ring-white/25'
        : 'text-slate-300 hover:bg-white/5 hover:text-white';
@endphp
<body
    class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased {{ $hideBottomNav ? 'nav-hidden' : '' }}"
    x-data="{
        sheet: null,
        groups: @js($groupsInit),
        sidebarMini: localStorage.getItem('neurobiz.sidebar') === 'mini',
        sidebarTimer: null,
        toggleSidebar() {
            this.sidebarMini = ! this.sidebarMini;
            localStorage.setItem('neurobiz.sidebar', this.sidebarMini ? 'mini' : 'full');

            // La animación solo se activa al pulsar, para que no se repita al navegar.
            const root = document.documentElement;
            root.classList.add('sidebar-animate');
            root.classList.toggle('sidebar-mini', this.sidebarMini);
            clearTimeout(this.sidebarTimer);
            this.sidebarTimer = setTimeout(() => root.classList.remove('sidebar-animate'), 300);
        },
        toggleSheet(key) {
            this.sheet = this.sheet === key ? null : key;
        },
        toggleGroup(key) {
            this.groups[key] = ! this.groups[key];
        },
        syncGroupsFromPath() {
            const path = window.location.pathname;
            this.groups.agenda = path.startsWith('/agenda');
            this.groups.sinergia = path.startsWith('/sinergia');
            this.groups.crm = ['/deals', '/contactos', '/people', '/whatsapp'].some((prefix) => path.startsWith(prefix));
            this.groups.settings = path.startsWith('/settings');
        },
    }"
    @keydown.escape.window="sheet = null"
    @@livewire:navigated.window="syncGroupsFromPath(); sheet = null"
    :class="sheet ? 'overflow-hidden xl:overflow-visible' : ''"
>
    <div class="flex min-h-screen">
        {{-- Menú lateral · solo escritorio (≥1280px) --}}
        <aside id="app-sidebar" class="nav-drawer">
            <div class="nav-head flex items-center gap-3 px-6 py-6">
                <a href="{{ route('dashboard') }}" wire:navigate.hover class="nav-full-only block min-w-0">
                    <img
                        src="{{ asset('brand/logo-light.svg') }}"
                        alt="Neurobiz"
                        class="h-8 w-auto max-w-[9.5rem]"
                    >
                </a>
                <a href="{{ route('dashboard') }}" wire:navigate.hover class="nav-mini-only h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/95 p-1.5" aria-label="Neurobiz">
                    <img src="{{ asset('brand/mark.svg') }}" alt="" class="h-full w-full">
                </a>
            </div>
            <nav class="no-scrollbar flex-1 space-y-2.5 overflow-y-auto overflow-x-hidden px-3">
                @foreach ($nav as $item)
                    @if (isset($item['children']))
                        <div>
                            <button
                                type="button"
                                class="nav-item flex w-full items-center gap-4 rounded-lg px-3 py-2.5 text-left text-sm {{ $navLink($item['active']) }}"
                                @click="toggleGroup('{{ $item['key'] }}')"
                                :title="sidebarMini ? '{{ $item['label'] }}' : null"
                                :aria-expanded="groups.{{ $item['key'] }} ? 'true' : 'false'"
                            >
                                <svg class="h-5 w-5 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $item['icon'] !!}</svg>
                                <span class="nav-label flex-1">{{ $item['label'] }}</span>
                                <svg class="nav-chevron h-4 w-4 shrink-0 opacity-70 transition-transform" :class="groups.{{ $item['key'] }} && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/>
                                </svg>
                            </button>
                            <div x-show="groups.{{ $item['key'] }}" x-cloak class="nav-sub mb-2 ml-3 mt-1 space-y-1 border-l border-white/10 pl-2">
                                @foreach ($item['children'] as $child)
                                    <a href="{{ route($child['route']) }}" wire:navigate.hover
                                       :title="sidebarMini ? '{{ $child['label'] }}' : null"
                                       class="nav-item nav-item-sub flex items-center gap-4 rounded-lg px-3 py-2 text-sm {{ $navLink($child['active']) }}">
                                        <svg class="h-4 w-4 shrink-0 opacity-80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $child['icon'] !!}</svg>
                                        <span class="nav-label">{{ $child['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <a href="{{ route($item['route']) }}" wire:navigate.hover
                           :title="sidebarMini ? '{{ $item['label'] }}' : null"
                           class="nav-item flex items-center gap-4 rounded-lg px-3 py-2.5 text-sm {{ $navLink($item['active']) }}">
                            <svg class="h-5 w-5 shrink-0 opacity-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $item['icon'] !!}</svg>
                            <span class="nav-label">{{ $item['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </nav>
            <div class="nav-foot space-y-1 border-t border-white/10 p-3 text-sm">
                <button type="button" @click="toggleSidebar()" class="nav-item flex w-full items-center gap-4 rounded-lg px-3 py-2.5 text-left text-sm text-slate-300 hover:bg-white/5 hover:text-white"
                        :title="sidebarMini ? 'Expandir menú' : null" :aria-label="sidebarMini ? 'Expandir menú' : 'Plegar menú'"
                        :aria-expanded="sidebarMini ? 'false' : 'true'" aria-controls="app-sidebar">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/>
                        <path d="M9.5 4.5v15"/>
                        <path class="nav-full-only" d="M16 9.5 13.5 12l2.5 2.5"/>
                        <path class="nav-mini-only" d="M13.5 9.5 16 12l-2.5 2.5"/>
                    </svg>
                    <span class="nav-label">Plegar menú</span>
                </button>
                <a href="{{ route('profile.edit') }}" wire:navigate.hover :title="sidebarMini ? 'Mi perfil' : null" aria-label="Mi perfil: {{ auth()->user()->name }}" class="nav-item flex w-full items-center gap-4 rounded-lg px-3 py-2.5 {{ $navLink(request()->routeIs('profile.edit')) }}">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-white/20 text-[10px] font-semibold text-white">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="nav-label min-w-0">
                        <span class="block truncate font-medium text-white">{{ auth()->user()->name }}</span>
                        <span class="block truncate text-xs text-slate-300">{{ auth()->user()->role?->label() }} · Mi perfil</span>
                    </span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="nav-item flex w-full items-center gap-4 rounded-lg px-3 py-2.5 text-left text-sm text-slate-300 hover:bg-white/5 hover:text-white" :title="sidebarMini ? 'Cerrar sesión' : null" aria-label="Cerrar sesión">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h7a2 2 0 0 0 2-2v-2M10 12h10m0 0-3-3m3 3-3 3"/></svg>
                        <span class="nav-label">Cerrar sesión</span>
                    </button>
                </form>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <main class="app-main">
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- Móvil / tablet: barra inferior + hojas --}}
    @unless ($hideBottomNav)
        <div
            x-show="sheet"
            x-cloak
            x-transition.opacity
            class="sheet-backdrop"
            @click="sheet = null"
            aria-hidden="true"
        ></div>

        @foreach ($navGroups->only(['agenda', 'sinergia', 'crm']) as $item)
            <div
                x-show="sheet === '{{ $item['key'] }}'"
                x-cloak
                x-transition:enter="transition duration-200 ease-out"
                x-transition:enter-start="translate-y-8 opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                x-transition:leave="transition duration-150 ease-in"
                x-transition:leave-start="translate-y-0 opacity-100"
                x-transition:leave-end="translate-y-8 opacity-0"
                class="sheet"
                role="dialog"
                aria-label="{{ $item['label'] }}"
            >
                <div class="sheet-handle"></div>
                <p class="sheet-title">{{ $item['label'] }}</p>
                <div class="sheet-grid">
                    @foreach ($item['children'] as $child)
                        <a href="{{ route($child['route']) }}" wire:navigate @click="sheet = null"
                           class="sheet-tile {{ $child['active'] ? 'is-active' : '' }}">
                            <span class="sheet-tile-icon">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $child['icon'] !!}</svg>
                            </span>
                            <span class="min-w-0 truncate">{{ $child['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach

        @php
            $products = collect($nav)->firstWhere('key', 'products');
            $neuropass = collect($nav)->firstWhere('key', 'neuropass');
            $settings = collect($nav)->firstWhere('key', 'settings');
        @endphp
        <div
            x-show="sheet === 'more'"
            x-cloak
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="translate-y-8 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-start="translate-y-0 opacity-100"
            x-transition:leave-end="translate-y-8 opacity-0"
            class="sheet"
            role="dialog"
            aria-label="Más opciones"
        >
            <div class="sheet-handle"></div>

            <a href="{{ route('profile.edit') }}" wire:navigate @click="sheet = null" class="sheet-profile">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-navy text-base font-semibold text-white">
                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold text-navy">{{ auth()->user()->name }}</span>
                    <span class="block text-xs text-slate-500">{{ auth()->user()->role?->label() }} · Mi perfil</span>
                </span>
                <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
            </a>

            <div class="sheet-section mt-4">
                <p class="sheet-title">General</p>
                <div class="sheet-grid">
                    <a href="{{ route($products['route']) }}" wire:navigate @click="sheet = null"
                       class="sheet-tile {{ $products['active'] ? 'is-active' : '' }}">
                        <span class="sheet-tile-icon">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $products['icon'] !!}</svg>
                        </span>
                        <span class="min-w-0 truncate">{{ $products['label'] }}</span>
                    </a>
                    <a href="{{ route($neuropass['route']) }}" wire:navigate @click="sheet = null"
                       class="sheet-tile {{ $neuropass['active'] ? 'is-active' : '' }}">
                        <span class="sheet-tile-icon">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $neuropass['icon'] !!}</svg>
                        </span>
                        <span class="min-w-0 truncate">{{ $neuropass['label'] }}</span>
                    </a>
                </div>
            </div>

            <div class="sheet-section">
                <p class="sheet-title">{{ $settings['label'] }}</p>
                <div class="sheet-grid">
                    @foreach ($settings['children'] as $child)
                        <a href="{{ route($child['route']) }}" wire:navigate @click="sheet = null"
                           class="sheet-tile {{ $child['active'] ? 'is-active' : '' }}">
                            <span class="sheet-tile-icon">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $child['icon'] !!}</svg>
                            </span>
                            <span class="min-w-0 truncate">{{ $child['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <form method="POST" action="{{ route('logout') }}" class="sheet-section">
                @csrf
                <button class="btn btn-danger w-full">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h7a2 2 0 0 0 2-2v-2M10 12h10m0 0-3-3m3 3-3 3"/></svg>
                    Cerrar sesión
                </button>
            </form>
            <p class="mt-3 text-center text-[11px] text-slate-400">Versión {{ config('app.version') }}</p>
        </div>

        <nav class="bottom-nav" :class="{ 'has-open': sheet }" aria-label="Navegación principal">
            @php $dashboard = collect($nav)->firstWhere('key', 'dashboard'); @endphp
            <a href="{{ route('dashboard') }}" wire:navigate @click="sheet = null"
               class="bottom-nav-item {{ $dashboard['active'] ? 'is-active' : '' }}"
               @if ($dashboard['active']) aria-current="page" @endif>
                <span class="bottom-nav-icon">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $dashboard['icon'] !!}</svg>
                </span>
                <span>{{ $dashboard['label'] }}</span>
            </a>

            @foreach ($navGroups->only(['agenda', 'sinergia', 'crm']) as $item)
                <button type="button"
                        @click="toggleSheet('{{ $item['key'] }}')"
                        class="bottom-nav-item {{ $item['active'] ? 'is-active' : '' }}"
                        :class="{ 'is-open': sheet === '{{ $item['key'] }}' }"
                        :aria-expanded="sheet === '{{ $item['key'] }}' ? 'true' : 'false'">
                    <span class="bottom-nav-icon">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $item['icon'] !!}</svg>
                    </span>
                    <span>{{ $item['label'] }}</span>
                </button>
            @endforeach

            <button type="button"
                    @click="toggleSheet('more')"
                    class="bottom-nav-item {{ $moreActive ? 'is-active' : '' }}"
                    :class="{ 'is-open': sheet === 'more' }"
                    :aria-expanded="sheet === 'more' ? 'true' : 'false'">
                <span class="bottom-nav-icon">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h.01M12 12h.01M19 12h.01"/>
                        <circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>
                    </svg>
                </span>
                <span>Más</span>
            </button>
        </nav>
    @endunless

    @include('partials.ajax-ui')
    @livewire('desktop-notifier')
    @livewireScripts
</body>
</html>
