<?php

namespace App\Livewire\Expenses;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\AuthorizesPermissions;
use App\Models\Car;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\AttachmentService;
use App\Services\ExpenseService;
use App\Services\MoneyMovement;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('المصروفات')]
class Index extends Component
{
    use AuthorizesPermissions;
    use WithFileUploads;
    use WithPagination;

    public string $search = '';
    public string $categoryId = '';
    public string $methodFilter = '';
    public string $status = '';
    public string $from = '';
    public string $to = '';

    public bool $showForm = false;
    public string $category_id = '';
    public string $amount = '';
    public string $expense_date = '';
    public string $description = '';
    public string $method = 'cash';
    public string $car_id = '';
    public string $employee_id = '';
    public bool $deduct_from_salary = false;
    public string $attachTitle = '';
    public $attachFile = null;

    public function mount(): void
    {
        $this->ensureCan('expenses.view');
        $this->expense_date = now()->toDateString();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'categoryId', 'methodFilter', 'status', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function openForm(): void
    {
        $this->ensureCan('expenses.create');
        $this->resetValidation();
        $this->reset(['amount', 'description', 'car_id', 'employee_id', 'deduct_from_salary', 'attachTitle', 'attachFile']);
        $this->expense_date = now()->toDateString();
        $this->showForm = true;
    }

    public function save(ExpenseService $service, AttachmentService $attachments): void
    {
        $this->ensureCan('expenses.create');

        $data = $this->validate([
            'category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'expense_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:500'],
            'method' => ['required', Rule::in(array_keys(MoneyMovement::METHODS))],
            'car_id' => ['nullable', 'integer', 'exists:cars,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'deduct_from_salary' => ['boolean'],
            'attachTitle' => ['nullable', 'string', 'max:100'],
            'attachFile' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:8192'],
        ], ['amount.regex' => 'المبلغ غير صالح.'], ['category_id' => 'التصنيف', 'amount' => 'المبلغ', 'description' => 'الوصف', 'expense_date' => 'التاريخ']);

        try {
            $expense = $service->create(auth()->user(), $data);
            if ($this->attachFile) {
                $attachments->store(auth()->user(), $expense, $this->attachFile, $this->attachTitle !== '' ? $this->attachTitle : 'مرفق');
            }
        } catch (BusinessRuleException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->dispatch('notify', type: 'success', message: 'تم تسجيل المصروف '.$expense->expense_number);
    }

    public function render()
    {
        $user = auth()->user();
        $term = trim($this->search);

        $base = Expense::query()
            ->visibleTo($user)
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($q) use ($term) {
                    $q->where('expense_number', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%");
                });
            })
            ->when($this->categoryId !== '', fn ($q) => $q->where('category_id', (int) $this->categoryId))
            ->when($this->methodFilter !== '', fn ($q) => $q->where('method', $this->methodFilter))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->from !== '', fn ($q) => $q->whereDate('expense_date', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->whereDate('expense_date', '<=', $this->to));

        $total = (clone $base)->where('status', Expense::POSTED)->sum('amount');

        return view('livewire.expenses.index', [
            'expenses' => (clone $base)->with(['category', 'employee', 'car', 'creator'])->orderByDesc('id')->paginate(12),
            'total' => Money::toMinor($total) / 100,
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(),
            'allCategories' => ExpenseCategory::orderBy('name')->get(),
            'methods' => MoneyMovement::METHODS,
            'cars' => $this->showForm ? Car::with(['brand', 'carModel'])->orderBy('internal_number')->get() : collect(),
            'employees' => $this->showForm ? Employee::whereIn('status', ['active', 'on_leave'])->orderBy('full_name')->get(['id', 'full_name']) : collect(),
            'canDeduct' => $user->can('payroll.create'),
        ]);
    }
}
