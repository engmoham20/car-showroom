<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="نظام إدارة معرض السيارات لمتابعة السيارات والمبيعات والتأجير والصيانة والحسابات من مكان واحد.">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'تسجيل الدخول' }} - {{ config('app.name') }}</title>
    <script>if (localStorage.getItem('theme') === 'dark') { document.documentElement.classList.add('dark'); }</script>
    @vite(['resources/css/app.css'])
    @livewireStyles
</head>
<body class="min-h-screen bg-surface font-sans text-slate-800 antialiased dark:bg-slate-900 dark:text-slate-100">
    <main class="flex min-h-screen items-center justify-center px-4 py-10">
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
