<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Ingresar' }} · {{ config('app.name') }}</title>
    @include('partials.favicons')
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh font-sans antialiased text-slate-800">
    <div class="login-shell grid min-h-dvh lg:grid-cols-2">
        <aside class="login-brand relative hidden overflow-hidden lg:flex lg:flex-col lg:items-center lg:justify-center lg:p-12 xl:p-16">
            <div class="login-brand-orb login-brand-orb--a" aria-hidden="true"></div>
            <div class="login-brand-orb login-brand-orb--b" aria-hidden="true"></div>
            <div class="login-brand-grid" aria-hidden="true"></div>

            <div class="relative z-10 flex w-full max-w-md justify-center px-4">
                <img
                    src="{{ asset('brand/logo-light.svg') }}"
                    alt="Neurobiz"
                    class="login-brand-logo h-auto w-full max-w-[17rem]"
                >
            </div>
        </aside>

        <main class="relative flex min-h-dvh flex-col justify-center bg-[#f8f6fc] px-6 py-10 sm:px-10 lg:px-16 xl:px-24">
            <div class="login-form-panel mx-auto w-full max-w-sm">
                <div class="mb-10 lg:mb-12">
                    <img
                        src="{{ asset('brand/logo.svg') }}"
                        alt="Neurobiz"
                        class="mx-auto h-9 w-auto lg:hidden"
                    >
                    <h1 class="mt-8 text-lg font-semibold tracking-tight text-navy lg:mt-0">Ingresar</h1>
                </div>

                {{ $slot }}
                <p class="mt-8 text-center text-xs text-slate-400">Versión {{ config('app.version') }}</p>
            </div>
        </main>
    </div>

    @include('partials.ajax-ui')
    @livewireScripts
</body>
</html>
