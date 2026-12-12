<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use SoftDeletes;

    public const STATUSES = ['active' => 'على رأس العمل', 'on_leave' => 'في إجازة', 'terminated' => 'منتهي الخدمة'];

    public const TYPES = ['full_time' => 'دوام كامل', 'part_time' => 'دوام جزئي', 'contract' => 'عقد'];

    public const GENDERS = ['male' => 'ذكر', 'female' => 'أنثى'];

    public const MARITAL = ['single' => 'أعزب', 'married' => 'متزوج', 'other' => 'آخر'];

    protected $fillable = [
        'employee_number', 'full_name', 'photo_path', 'gender', 'birth_date', 'phone', 'phone2', 'email',
        'address', 'national_id', 'marital_status', 'department_id', 'job_title_id', 'hire_date',
        'employment_type', 'status', 'termination_date', 'notes', 'base_salary', 'pay_method', 'pay_day',
        'user_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'hire_date' => 'date',
            'termination_date' => 'date',
            'base_salary' => 'decimal:2',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function jobTitle(): BelongsTo
    {
        return $this->belongsTo(JobTitle::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function allowances(): HasMany
    {
        return $this->hasMany(EmployeeAllowance::class)->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class)->orderByDesc('id');
    }

    public function bonuses(): HasMany
    {
        return $this->hasMany(EmployeeBonus::class)->orderByDesc('id');
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class)->orderByDesc('id');
    }

    public function advances(): HasMany
    {
        return $this->hasMany(EmployeeAdvance::class)->orderByDesc('id');
    }

    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class)->orderByDesc('id');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? '/storage/'.ltrim($this->photo_path, '/') : null;
    }
}
