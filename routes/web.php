<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\CarDocumentController;
use App\Http\Controllers\CarPrintController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\PayrollPrintController;
use App\Http\Controllers\RentalContractController;
use App\Http\Controllers\SaleInvoiceController;
use App\Livewire\Accounting;
use App\Livewire\ActivityLogs;
use App\Livewire\Auth\Login;
use App\Livewire\Cars;
use App\Livewire\Dashboard;
use App\Livewire\Reports;
use App\Livewire\Employees;
use App\Livewire\Expenses;
use App\Livewire\Hr;
use App\Livewire\Maintenance;
use App\Livewire\Purchases;
use App\Livewire\Suppliers;
use App\Livewire\Payroll;
use App\Livewire\Cashbox;
use App\Livewire\Catalog;
use App\Livewire\Profile;
use App\Livewire\Rentals;
use App\Livewire\Roles;
use App\Livewire\Sales;
use App\Livewire\Settings;
use App\Livewire\Users;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/dashboard');
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    // المرحلة 8: التقارير
    Route::middleware('can:reports.view')->group(function () {
        Route::get('/reports', Reports\Index::class)->name('reports.index');
        Route::get('/reports/{reportKey}', Reports\Show::class)->where('reportKey', '[a-z_]+')->name('reports.show');
        Route::get('/reports/{key}/{format}', ReportExportController::class)
            ->where('key', '[a-z_]+')->where('format', 'pdf|excel|print')->name('reports.export');
    });
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::get('/profile', Profile\Edit::class)->name('profile');

    Route::middleware('can:users.view')->get('/users', Users\Index::class)->name('users.index');
    Route::middleware('can:users.create')->get('/users/create', Users\Form::class)->name('users.create');
    Route::middleware('can:users.edit')->get('/users/{userId}/edit', Users\Form::class)
        ->whereNumber('userId')->name('users.edit');

    Route::middleware('can:roles.view')->get('/roles', Roles\Index::class)->name('roles.index');
    Route::middleware('can:roles.create')->get('/roles/create', Roles\Form::class)->name('roles.create');
    Route::middleware('can:roles.edit')->get('/roles/{roleId}/edit', Roles\Form::class)
        ->whereNumber('roleId')->name('roles.edit');

    Route::middleware('can:activity_logs.view')->get('/activity-logs', ActivityLogs\Index::class)
        ->name('activity-logs.index');

    // المرحلة 7: المصروفات والموردون والمشتريات والصيانة
    Route::get('/attachments/{attachmentId}', AttachmentController::class)->whereNumber('attachmentId')->name('attachments.download');

    Route::middleware('can:expenses.view')->group(function () {
        Route::get('/expenses', Expenses\Index::class)->name('expenses.index');
        Route::get('/expenses/categories', Expenses\Categories::class)->name('expenses.categories');
        Route::get('/expenses/{expenseId}', Expenses\Show::class)->whereNumber('expenseId')->name('expenses.show');
    });

    Route::middleware('can:suppliers.view')->group(function () {
        Route::get('/suppliers', Suppliers\Index::class)->name('suppliers.index');
        Route::get('/suppliers/{supplierId}', Suppliers\Show::class)->whereNumber('supplierId')->name('suppliers.show');
    });

    Route::middleware('can:purchases.view')->group(function () {
        Route::get('/purchases', Purchases\Index::class)->name('purchases.index');
        Route::get('/purchases/{purchaseId}', Purchases\Show::class)->whereNumber('purchaseId')->name('purchases.show');
    });
    Route::middleware('can:purchases.create')->get('/purchases/create', Purchases\Create::class)->name('purchases.create');

    Route::middleware('can:maintenance.view')->group(function () {
        Route::get('/maintenance', Maintenance\Index::class)->name('maintenance.index');
        Route::get('/maintenance/new/{carId}', Maintenance\Index::class)->whereNumber('carId')->name('maintenance.new');
        Route::get('/maintenance/{recordId}', Maintenance\Show::class)->whereNumber('recordId')->name('maintenance.show');
    });

    // المرحلة 6: الموظفون والرواتب
    Route::middleware('can:employees.view')->group(function () {
        Route::get('/employees', Employees\Index::class)->name('employees.index');
        Route::get('/hr/lookups', Hr\Lookups::class)->name('hr.lookups');
        Route::get('/employees/documents/{documentId}', EmployeeDocumentController::class)
            ->whereNumber('documentId')->name('employees.documents.download');
    });
    Route::middleware('can:employees.create')->get('/employees/create', Employees\Form::class)->name('employees.create');
    Route::middleware('can:employees.view')->get('/employees/{employeeId}', Employees\Show::class)
        ->whereNumber('employeeId')->name('employees.show');
    Route::middleware('can:employees.edit')->get('/employees/{employeeId}/edit', Employees\Form::class)
        ->whereNumber('employeeId')->name('employees.edit');

    Route::middleware('can:payroll.view')->group(function () {
        Route::get('/payroll', Payroll\Index::class)->name('payroll.index');
        Route::get('/payroll/adjustments', Payroll\Adjustments::class)->name('payroll.adjustments');
        Route::get('/payroll/{payrollId}', Payroll\Show::class)->whereNumber('payrollId')->name('payroll.show');
    });
    Route::middleware('can:payroll.print')->group(function () {
        Route::get('/payroll/{payrollId}/sheet', [PayrollPrintController::class, 'sheet'])->whereNumber('payrollId')->name('payroll.sheet');
        Route::get('/payroll/payments/{paymentId}/voucher', [PayrollPrintController::class, 'voucher'])->whereNumber('paymentId')->name('payroll.voucher');
    });

    // المرحلة 5: التأجير
    Route::middleware('can:rentals.view')->group(function () {
        Route::get('/rentals', Rentals\Index::class)->name('rentals.index');
        Route::get('/rentals/{contractId}', Rentals\Show::class)->whereNumber('contractId')->name('rentals.show');
    });
    Route::middleware('can:rentals.create')->get('/rentals/create/{carId?}', Rentals\Create::class)
        ->whereNumber('carId')->name('rentals.create');
    Route::middleware('can:rentals.print')->get('/rentals/{contractId}/contract', RentalContractController::class)
        ->whereNumber('contractId')->name('rentals.contract');

    // المرحلة 4: المبيعات والإعدادات
    Route::middleware('can:sales.view')->group(function () {
        Route::get('/sales', Sales\Index::class)->name('sales.index');
        Route::get('/sales/{saleId}', Sales\Show::class)->whereNumber('saleId')->name('sales.show');
    });
    Route::middleware('can:sales.create')->get('/sales/create/{carId?}', Sales\Create::class)
        ->whereNumber('carId')->name('sales.create');
    Route::middleware('can:sales.print')->get('/sales/{saleId}/invoice', SaleInvoiceController::class)
        ->whereNumber('saleId')->name('sales.invoice');

    Route::middleware('can:settings.view')->get('/settings/showroom', Settings\Showroom::class)->name('settings.showroom');

    // المرحلة 3: السيارات
    Route::middleware('can:brands.view')->get('/brands', Catalog\Index::class)->name('brands.index');

    Route::middleware('can:cars.view')->group(function () {
        Route::get('/cars', Cars\Index::class)->name('cars.index');
        Route::get('/cars/documents/{documentId}', CarDocumentController::class)
            ->whereNumber('documentId')->name('cars.documents.download');
    });
    Route::middleware('can:cars.create')->get('/cars/create', Cars\Form::class)->name('cars.create');
    Route::middleware('can:cars.view')->get('/cars/{carId}', Cars\Show::class)
        ->whereNumber('carId')->name('cars.show');
    Route::middleware('can:cars.edit')->get('/cars/{carId}/edit', Cars\Form::class)
        ->whereNumber('carId')->name('cars.edit');
    Route::middleware('can:cars.print')->get('/cars/{carId}/print', CarPrintController::class)
        ->whereNumber('carId')->name('cars.print');

    // المرحلة 2: الصندوق والنواة المحاسبية
    Route::middleware('can:cashbox.view')->get('/cashbox', Cashbox\Index::class)->name('cashbox.index');

    Route::middleware('can:accounting.view')->group(function () {
        Route::get('/accounting/accounts', Accounting\Accounts\Index::class)->name('accounts.index');
        Route::get('/accounting/journal', Accounting\Journal\Index::class)->name('journal.index');
        Route::get('/accounting/trial-balance', Accounting\TrialBalance::class)->name('trial-balance');
    });
    Route::middleware('can:accounting.create')->get('/accounting/journal/create', Accounting\Journal\Create::class)
        ->name('journal.create');
});
