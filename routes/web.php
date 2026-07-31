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
use App\Livewire\Settings;
use App\Http\Controllers\DocumentPrintController;
use Illuminate\Support\Facades\Route;

Route::get('/', Dashboard::class)->name('dashboard');
Route::get('/documents', Documents::class)->name('documents.index');
Route::get('/documents/create/{type}', DocumentForm::class)->name('documents.create');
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
Route::get('/files', Files::class)->name('files.index');
Route::get('/settings', Settings::class)->name('settings.index');
