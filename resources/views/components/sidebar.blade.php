@php
    $links = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'home', 'label' => 'لوحة التحكم', 'can' => null],
        ['route' => 'reports.index', 'match' => 'reports.*', 'icon' => 'chart', 'label' => 'التقارير', 'can' => 'reports.view'],
        ['route' => 'cars.index', 'match' => 'cars.*', 'icon' => 'car', 'label' => 'السيارات', 'can' => 'cars.view'],
        ['route' => 'brands.index', 'match' => 'brands.*', 'icon' => 'tag', 'label' => 'الماركات والموديلات', 'can' => 'brands.view'],
        ['route' => 'sales.index', 'match' => 'sales.*', 'icon' => 'receipt', 'label' => 'المبيعات', 'can' => 'sales.view'],
        ['route' => 'rentals.index', 'match' => 'rentals.*', 'icon' => 'key', 'label' => 'التأجير', 'can' => 'rentals.view'],
        ['route' => 'expenses.index', 'match' => 'expenses.*', 'icon' => 'receipt', 'label' => 'المصروفات', 'can' => 'expenses.view'],
        ['route' => 'suppliers.index', 'match' => 'suppliers.*', 'icon' => 'users', 'label' => 'الموردون', 'can' => 'suppliers.view'],
        ['route' => 'purchases.index', 'match' => 'purchases.*', 'icon' => 'list', 'label' => 'المشتريات', 'can' => 'purchases.view'],
        ['route' => 'maintenance.index', 'match' => 'maintenance.*', 'icon' => 'wrench', 'label' => 'الصيانة', 'can' => 'maintenance.view'],
        ['route' => 'employees.index', 'match' => 'employees.*', 'icon' => 'id', 'label' => 'الموظفون', 'can' => 'employees.view'],
        ['route' => 'payroll.index', 'match' => 'payroll.index', 'icon' => 'wallet', 'label' => 'مسير الرواتب', 'can' => 'payroll.view'],
        ['route' => 'payroll.adjustments', 'match' => 'payroll.adjustments', 'icon' => 'sliders', 'label' => 'الخصومات والسلف', 'can' => 'payroll.view'],
        ['route' => 'cashbox.index', 'match' => 'cashbox.*', 'icon' => 'cash', 'label' => 'الصندوق', 'can' => 'cashbox.view'],
        ['route' => 'accounts.index', 'match' => 'accounts.*', 'icon' => 'book', 'label' => 'دليل الحسابات', 'can' => 'accounting.view'],
        ['route' => 'journal.index', 'match' => 'journal.*', 'icon' => 'list', 'label' => 'القيود اليومية', 'can' => 'accounting.view'],
        ['route' => 'trial-balance', 'match' => 'trial-balance', 'icon' => 'scale', 'label' => 'ميزان المراجعة', 'can' => 'accounting.view'],
        ['route' => 'users.index', 'match' => 'users.*', 'icon' => 'users', 'label' => 'المستخدمون', 'can' => 'users.view'],
        ['route' => 'roles.index', 'match' => 'roles.*', 'icon' => 'shield', 'label' => 'الأدوار والصلاحيات', 'can' => 'roles.view'],
        ['route' => 'activity-logs.index', 'match' => 'activity-logs.*', 'icon' => 'list', 'label' => 'سجل النشاطات', 'can' => 'activity_logs.view'],
        ['route' => 'settings.showroom', 'match' => 'settings.*', 'icon' => 'sliders', 'label' => 'إعدادات المعرض', 'can' => 'settings.view'],
        ['route' => 'profile', 'match' => 'profile', 'icon' => 'user', 'label' => 'الملف الشخصي', 'can' => null],
    ];
@endphp

<div x-show="open" x-cloak x-on:click="open = false" class="fixed inset-0 z-30 bg-black/40 lg:hidden"></div>

<aside class="fixed inset-y-0 start-0 z-40 flex w-64 flex-col bg-brand-900 text-white transition-transform duration-200"
       :class="open ? 'translate-x-0' : 'translate-x-full'">
    <div class="flex h-16 items-center gap-2 border-b border-white/10 px-5">
        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-accent text-lg font-bold">م</span>
        <span class="text-sm font-semibold leading-tight">نظام إدارة<br>معرض السيارات</span>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
        @foreach ($links as $link)
            @if ($link['can'] === null || auth()->user()->can($link['can']))
                <a href="{{ route($link['route']) }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition {{ request()->routeIs($link['match']) ? 'bg-white/15 font-semibold' : 'text-slate-200 hover:bg-white/10' }}">
                    <x-icon :name="$link['icon']" class="h-5 w-5" />
                    <span>{{ $link['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>
</aside>
