<?php

use App\Livewire\Dashboard;
use App\Livewire\Documents;
use App\Livewire\DocumentForm;
use App\Livewire\Customers;
use App\Livewire\Orders;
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
Route::get('/customers', Customers::class)->name('customers.index');
Route::get('/orders', Orders::class)->name('orders.index');
Route::get('/ledger', Ledger::class)->name('ledger.index');
Route::get('/files', Files::class)->name('files.index');
Route::get('/settings', Settings::class)->name('settings.index');
