<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="نظام إدارة معرض السيارات لمتابعة السيارات والمبيعات والتأجير والصيانة والموظفين والحسابات.">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }} - {{ config('app.name') }}</title>
    <script>
        const applyTheme = () => {
            document.documentElement.classList.toggle('dark', localStorage.getItem('theme') === 'dark');
        };

        applyTheme();
        document.addEventListener('livewire:navigated', applyTheme);
    </script>
    @vite(['resources/css/app.css'])
    @livewireStyles
</head>
<body class="bg-surface font-sans text-slate-800 antialiased dark:bg-slate-900 dark:text-slate-100"
      x-data="{
          open: window.innerWidth >= 1024,
          toggleDark() {
              const dark = ! document.documentElement.classList.contains('dark');
              document.documentElement.classList.toggle('dark', dark);
              localStorage.setItem('theme', dark ? 'dark' : 'light');
          }
      }">

    <x-sidebar />

    <div class="min-h-screen transition-all" :class="open ? 'lg:ms-64' : ''">
        <header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-white/90 px-4 backdrop-blur dark:border-slate-700 dark:bg-slate-800/90">
            <div class="flex items-center gap-3">
                <button type="button" x-on:click="open = ! open" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700" aria-label="القائمة">
                    <x-icon name="menu" class="h-6 w-6" />
                </button>
                <nav class="hidden text-sm text-slate-500 sm:block" aria-label="breadcrumb">
                    <span>{{ config('app.name') }}</span>
                    <span class="mx-1">/</span>
                    <span class="font-medium text-slate-800 dark:text-slate-100">{{ $title ?? '' }}</span>
                </nav>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" x-on:click="toggleDark()" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700" aria-label="الوضع الداكن">
                    <x-icon name="moon" class="h-5 w-5" />
                </button>

                <div class="relative" x-data="{ menu: false }" x-on:click.outside="menu = false">
                    <button type="button" x-on:click="menu = ! menu" class="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-700">
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                        <span class="hidden text-sm font-medium sm:block">{{ auth()->user()->name }}</span>
                    </button>
                    <div x-show="menu" x-cloak class="absolute end-0 mt-2 w-48 rounded-lg border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-800">
                        <a href="{{ route('profile') }}" wire:navigate.hover class="block px-4 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-700">الملف الشخصي</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-start text-sm text-red-600 hover:bg-slate-50 dark:hover:bg-slate-700">تسجيل الخروج</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="p-4 sm:p-6">
            {{ $slot }}
        </main>
    </div>

    {{-- الإشعارات المنبثقة --}}
    <div x-data="{
            items: [],
            push(d) {
                const id = Date.now() + Math.random();
                this.items.push({ id: id, type: d.type || 'success', message: d.message || '' });
                setTimeout(() => { this.items = this.items.filter(i => i.id !== id); }, 4500);
            }
         }"
         x-init="@if (session('success')) push({ type: 'success', message: @js(session('success')) }); @endif @if (session('error')) push({ type: 'error', message: @js(session('error')) }); @endif"
         x-on:notify.window="push($event.detail)"
         class="fixed bottom-4 start-4 z-50 w-72 space-y-2">
        <template x-for="item in items" :key="item.id">
            <div class="rounded-lg px-4 py-3 text-sm text-white shadow-lg"
                 :class="item.type === 'error' ? 'bg-red-600' : 'bg-green-600'"
                 x-text="item.message"></div>
        </template>
    </div>

    @livewireScripts
</body>
</html>
