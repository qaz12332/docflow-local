<?php

use App\Livewire\Dashboard;
use App\Livewire\Documents;
use App\Livewire\DocumentForm;
use App\Livewire\EmailDocument;
use App\Livewire\Customers;
use App\Livewire\CustomerForm;
use App\Livewire\CustomerShow;
use App\Livewire\Products;
use App\Livewire\ProductForm;
use App\Livewire\Orders;
use App\Livewire\OrderForm;
use App\Livewire\Ledger;
use App\Livewire\Files;
use App\Livewire\FinancialReport;
use App\Livewire\Settings;
use App\Http\Controllers\DocumentPrintController;
use App\Http\Controllers\FinancialReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', Dashboard::class)->name('dashboard');
Route::get('/documents', Documents::class)->name('documents.index');
// 新建页只接受已注册的文件类型；未知类型（如手改 URL）直接 404，避免进组件后 @include(null) 崩 500。
// 允许列表从类型注册表派生，新增类型时无需再改路由。
Route::get('/documents/create/{type}', DocumentForm::class)
    ->whereIn('type', array_keys(config('document_types.types', [])))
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
Route::get('/products/{id}/edit', ProductForm::class)->name('products.edit');
Route::get('/orders', Orders::class)->name('orders.index');
Route::get('/orders/create', OrderForm::class)->name('orders.create');
Route::get('/orders/{id}/edit', OrderForm::class)->name('orders.edit');
Route::get('/ledger', Ledger::class)->name('ledger.index');
Route::get('/reports/financial', FinancialReport::class)->name('reports.financial');
Route::get('/reports/financial/print', [FinancialReportController::class, 'print'])->name('reports.financial.print');
Route::get('/files', Files::class)->name('files.index');
Route::get('/settings', Settings::class)->name('settings.index');
