<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordChange;
use App\Livewire\Dashboard;
use App\Livewire\Documents;
use App\Livewire\DocumentForm;
use App\Livewire\EmailDocument;
use App\Livewire\Customers;
use App\Livewire\CustomerForm;
use App\Livewire\CustomerShow;
use App\Livewire\Products;
use App\Livewire\ProductForm;
use App\Livewire\ProductShow;
use App\Livewire\Orders;
use App\Livewire\OrderForm;
use App\Livewire\Ledger;
use App\Livewire\Files;
use App\Livewire\FinancialReport;
use App\Livewire\Settings;
use App\Livewire\Users;
use App\Livewire\UserForm;
use App\Livewire\ActivityLogs;
use App\Livewire\Backups;
use App\Livewire\Mobile\Home;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DocumentPrintController;
use App\Http\Controllers\FinancialReportController;
use App\Support\DocumentDraft;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| v1.1.0 路由结构
|--------------------------------------------------------------------------
| 公开：/login（guest）、/logout（auth）
| 强制改密：/password/change（auth，但不能被 account.usable 二次拦截）
| 业务：其余全部路由包 ['auth', 'account.usable'] 组
|
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/password/change', PasswordChange::class)->name('password.change');
});

Route::middleware(['auth', 'account.usable'])->group(function () {
    Route::get('/', Dashboard::class)->name('dashboard');
    Route::get('/documents', Documents::class)->name('documents.index');
    // 新建页只接受「已启用」的文件类型键（enabled=true，与列表页 enabledTypes() 同源）。
    // 未知类型或已禁用类型（如 return，业务上已下线）手改 URL 直达 → 404，
    // 避免进入组件后 @include(null) 崩 500 / 绕过业务开关。
    // 允许列表从类型注册表派生，新增类型时无需再改路由。
    // v5.11.0：点「新建 XX」直接生成一张空白草稿并跳到带流程条的编辑页（旧空白新建页下线）。
    Route::get('/documents/create/{type}', function (string $type) {
        $doc = DocumentDraft::create($type, request()->integer('customer') ?: null);

        return redirect()->route('documents.edit', $doc->id);
    })
        ->whereIn('type', array_keys(array_filter(
            config('document_types.types', []),
            static fn (array $t): bool => (bool) ($t['enabled'] ?? false)
        )))
        ->name('documents.create');
    Route::get('/documents/{id}/edit', DocumentForm::class)->name('documents.edit');
    Route::get('/documents/{id}/print', [DocumentPrintController::class, 'show'])->name('documents.print');
    Route::get('/documents/{document}/email', EmailDocument::class)->name('documents.email');
    Route::get('/customers', Customers::class)->name('customers.index');
    Route::get('/customers/create', CustomerForm::class)->name('customers.create');
    Route::get('/customers/{id}', CustomerShow::class)->name('customers.show');
    Route::get('/customers/{id}/edit', CustomerForm::class)->name('customers.edit');
    Route::get('/products', Products::class)->name('products.index');
    Route::get('/products/create', ProductForm::class)->name('products.create');
    // 详情页为两段路径，必须放在 create 之后，避免 /products/create 被 {id} 抢先匹配；
    // 与 /products/{id}/edit 段数不同，两者互不影响。
    Route::get('/products/{id}', ProductShow::class)->name('products.show');
    Route::get('/products/{id}/edit', ProductForm::class)->name('products.edit');
    Route::get('/orders', Orders::class)->name('orders.index');
    Route::get('/orders/create', OrderForm::class)->name('orders.create');
    Route::get('/orders/{id}/edit', OrderForm::class)->name('orders.edit');
    Route::get('/ledger', Ledger::class)->name('ledger.index');
    Route::get('/reports/financial', FinancialReport::class)->name('reports.financial');
    Route::get('/reports/financial/print', [FinancialReportController::class, 'print'])->name('reports.financial.print');
    Route::get('/files', Files::class)->name('files.index');
    Route::get('/settings', Settings::class)->name('settings.index');

    // —— v1.1.0 系统管理（页面内 mount 校验 is_admin，双重保护）——
    Route::get('/users', Users::class)->name('users.index');
    Route::get('/users/create', UserForm::class)->name('users.create');
    Route::get('/users/{id}/edit', UserForm::class)->name('users.edit');
    Route::get('/activity-logs', ActivityLogs::class)->name('activity-logs.index');
    Route::get('/backups', Backups::class)->name('backups.index');
});

/*
|--------------------------------------------------------------------------
| v4.0.0 手机专属页面体系（/m）
|--------------------------------------------------------------------------
| 仅新增路由，桌面路由一字未改。复用现有 Livewire 组件作为「子组件」嵌入手机
| 布局（Livewire 4 的 #[Layout] 只对整页组件生效，子组件不会被桌面布局包裹），
| 因此无需改任何组件 PHP / 视图，业务逻辑与桌面行为完全一致。
*/
Route::middleware(['auth', 'account.usable'])->group(function () {
    Route::get('/m', Home::class)->name('mobile.home');
    Route::get('/m/ledger', fn () => view('mobile.ledger'))->name('mobile.ledger');
    Route::get('/m/documents', fn () => view('mobile.documents'))->name('mobile.documents');

    // 与桌面 /documents/create/{type} 同源的启用类型白名单：未知/停用类型 404
    $enabledDocTypes = array_keys(array_filter(
        config('document_types.types', []),
        static fn (array $t): bool => (bool) ($t['enabled'] ?? false)
    ));
    // v5.11.0：手机端同样直接生成空白草稿并跳手机编辑页。
    Route::get('/m/documents/create/{type}', function (string $type) {
        $doc = DocumentDraft::create($type, request()->integer('customer') ?: null);

        return redirect()->route('mobile.documents.edit', $doc->id);
    })
        ->whereIn('type', $enabledDocTypes)
        ->name('mobile.documents.create');
    Route::get('/m/documents/{id}/edit', fn (int $id) => view('mobile.document-form', ['id' => $id]))
        ->whereNumber('id')
        ->name('mobile.documents.edit');

    Route::get('/m/products', fn () => view('mobile.products'))->name('mobile.products');
    Route::get('/m/customers', fn () => view('mobile.customers'))->name('mobile.customers');
});
