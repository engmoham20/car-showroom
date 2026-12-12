<?php

namespace App\Reports;

use App\Models\ActivityLog;
use App\Models\User;

class SystemReports extends ReportGroup
{
    public function definitions(): array
    {
        return [
            'users_report' => [
                'title' => 'المستخدمون والصلاحيات', 'group' => 'النظام', 'permission' => 'users.view',
                'description' => 'حسابات المستخدمين وأدوارهم وحالتهم وآخر دخول.',
                'filters' => ['status' => ['active' => 'فعّال', 'inactive' => 'معطل'], 'search'], 'defaults' => [], 'handler' => 'users',
            ],
            'activity_report' => [
                'title' => 'سجل النشاطات', 'group' => 'النظام', 'permission' => 'activity_logs.view',
                'description' => 'عمليات المستخدمين الحساسة حسب التاريخ والمستخدم والقسم.',
                'filters' => ['range', 'user_id', 'module', 'search'], 'defaults' => ['range' => 'this_week'], 'handler' => 'activity',
            ],
        ];
    }

    protected function users(FilterSet $f): ReportResult
    {
        $term = trim((string) $f->get('search', ''));
        $users = User::with('roles')
            ->when($f->get('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($f->get('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")->orWhere('username', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%");
            }))->orderBy('name')->get();

        $rows = $users->map(fn ($u) => [
            'name' => $u->name, 'username' => (string) $u->username, 'email' => (string) $u->email,
            'role' => $u->roles->map(fn ($r) => \App\Support\PermissionRegistry::roleLabel($r->name))->implode('، '),
            'status' => $u->is_active ? 'فعّال' : 'معطل', 'last_login' => $this->date($u->last_login_at, 'Y-m-d H:i'), 'last_ip' => (string) $u->last_login_ip,
        ])->all();

        return new ReportResult(
            'المستخدمون والصلاحيات',
            [$this->col('name', 'الاسم'), $this->col('username', 'اسم المستخدم'), $this->col('email', 'البريد'), $this->col('role', 'الدور'), $this->col('status', 'الحالة'), $this->col('last_login', 'آخر دخول'), $this->col('last_ip', 'آخر IP')],
            $rows, ['name' => count($rows).' مستخدم'],
        );
    }

    protected function activity(FilterSet $f): ReportResult
    {
        $term = trim((string) $f->get('search', ''));
        $limit = 5000;

        $logs = ActivityLog::with('user')
            ->when($f->fromDate(), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))->when($f->toDate(), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when($f->has('user_id'), fn ($q) => $q->where('user_id', (int) $f->get('user_id')))
            ->when($f->has('module'), fn ($q) => $q->where('module', 'like', '%'.trim((string) $f->get('module')).'%'))
            ->when($term !== '', fn ($q) => $q->where('description', 'like', "%{$term}%"))
            ->orderByDesc('id')->limit($limit)->get();

        $rows = $logs->map(fn ($l) => [
            'date' => $this->date($l->created_at, 'Y-m-d H:i:s'), 'user' => (string) $l->user?->name, 'module' => $l->module, 'action' => $l->action,
            'description' => (string) $l->description, 'ip' => (string) $l->ip_address,
        ])->all();

        return new ReportResult(
            'سجل النشاطات',
            [$this->col('date', 'التاريخ'), $this->col('user', 'المستخدم'), $this->col('module', 'القسم'), $this->col('action', 'العملية'), $this->col('description', 'الوصف'), $this->col('ip', 'IP')],
            $rows, ['description' => count($rows).' سجل'], [], null,
            count($rows) >= $limit ? ["عُرض آخر {$limit} سجل فقط؛ ضيّق الفترة لرؤية المزيد."] : [],
        );
    }
}
