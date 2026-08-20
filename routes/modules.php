<?php

use App\Http\Controllers\Modules\AccountingController;
use App\Http\Controllers\Modules\CatalogueController;
use App\Http\Controllers\Modules\DocumentController;
use App\Http\Controllers\Modules\FinanceController;
use App\Http\Controllers\Modules\StockController;
use App\Http\Controllers\Modules\TradeController;
use Illuminate\Support\Facades\Route;

/*
| Module screens. Every route is gated by the same permission that decides
| whether its menu entry is shown, so the interface and the server always
| agree on what a role may reach.
*/

// ------------------------------------------------------------- catalogue

Route::middleware('permission:products.view')->group(function () {
    Route::get('products', [CatalogueController::class, 'products'])->name('products.index');
    Route::get('categories', [CatalogueController::class, 'categories'])->name('categories.index');
    Route::get('brands', [CatalogueController::class, 'brands'])->name('brands.index');
    Route::get('units', [CatalogueController::class, 'units'])->name('units.index');
});

Route::middleware('permission:products.create')->group(function () {
    Route::post('products', [CatalogueController::class, 'storeProduct'])->name('products.store');
    Route::put('products/{product}', [CatalogueController::class, 'updateProduct'])->name('products.update');
});
Route::delete('products/{product}', [CatalogueController::class, 'destroyProduct'])
    ->middleware('permission:products.delete')->name('products.destroy');

Route::middleware('permission:categories.manage')->group(function () {
    Route::post('categories', [CatalogueController::class, 'storeCategory'])->name('categories.store');
    Route::put('categories/{category}', [CatalogueController::class, 'updateCategory'])->name('categories.update');
    Route::delete('categories/{category}', [CatalogueController::class, 'destroyCategory'])->name('categories.destroy');
});

Route::middleware('permission:brands.manage')->group(function () {
    Route::post('brands', [CatalogueController::class, 'storeBrand'])->name('brands.store');
    Route::put('brands/{brand}', [CatalogueController::class, 'updateBrand'])->name('brands.update');
    Route::delete('brands/{brand}', [CatalogueController::class, 'destroyBrand'])->name('brands.destroy');
});

Route::middleware('permission:units.manage')->group(function () {
    Route::post('units', [CatalogueController::class, 'storeUnit'])->name('units.store');
    Route::put('units/{unit}', [CatalogueController::class, 'updateUnit'])->name('units.update');
    Route::delete('units/{unit}', [CatalogueController::class, 'destroyUnit'])->name('units.destroy');
});

// ----------------------------------------------------------------- stock

Route::prefix('stock')->name('stock.')->group(function () {
    Route::get('levels', [StockController::class, 'levels'])
        ->middleware('permission:stock.view')->name('levels');
    Route::get('batches', [StockController::class, 'batches'])
        ->middleware('permission:batches.view')->name('batches');
    Route::get('serials', [StockController::class, 'serials'])
        ->middleware('permission:serials.view')->name('serials');
    Route::get('movements', [StockController::class, 'movements'])
        ->middleware('permission:stock.view')->name('movements');
    Route::get('transfers', [StockController::class, 'transfers'])
        ->middleware('permission:stock.view')->name('transfers');

    Route::post('adjust', [DocumentController::class, 'storeAdjustment'])
        ->middleware('permission:stock.adjust')->name('adjust');
});

Route::get('warehouses', [StockController::class, 'warehouses'])
    ->middleware('permission:warehouses.view')->name('warehouses.index');

Route::middleware('permission:warehouses.manage')->group(function () {
    Route::post('warehouses', [StockController::class, 'storeWarehouse'])->name('warehouses.store');
    Route::put('warehouses/{warehouse}', [StockController::class, 'updateWarehouse'])->name('warehouses.update');
    Route::delete('warehouses/{warehouse}', [StockController::class, 'destroyWarehouse'])->name('warehouses.destroy');
});

// ------------------------------------------------------------ purchasing

Route::get('purchases', [TradeController::class, 'purchases'])
    ->middleware('permission:purchases.view')->name('purchases.index');
Route::get('purchases/create', [DocumentController::class, 'createPurchase'])
    ->middleware('permission:purchases.create')->name('purchases.create');
Route::post('purchases', [DocumentController::class, 'storePurchase'])
    ->middleware('permission:purchases.create')->name('purchases.store');
Route::get('purchases/{purchase}', [DocumentController::class, 'showPurchase'])
    ->middleware('permission:purchases.view')->name('purchases.show');
Route::post('purchases/{purchase}/receive', [DocumentController::class, 'receivePurchase'])
    ->middleware('permission:purchases.approve')->name('purchases.receive');
Route::delete('purchases/{purchase}', [DocumentController::class, 'destroyPurchase'])
    ->middleware('permission:purchases.delete')->name('purchases.destroy');

Route::get('suppliers', [TradeController::class, 'suppliers'])
    ->middleware('permission:suppliers.view')->name('suppliers.index');

Route::middleware('permission:suppliers.manage')->group(function () {
    Route::post('suppliers', [TradeController::class, 'storeSupplier'])->name('suppliers.store');
    Route::put('suppliers/{supplier}', [TradeController::class, 'updateSupplier'])->name('suppliers.update');
    Route::delete('suppliers/{supplier}', [TradeController::class, 'destroySupplier'])->name('suppliers.destroy');
});

// ----------------------------------------------------------------- sales

Route::get('sales', [TradeController::class, 'sales'])
    ->middleware('permission:sales.view')->name('sales.index');
Route::get('sales/create', [DocumentController::class, 'createSale'])
    ->middleware('permission:sales.create')->name('sales.create');
Route::post('sales', [DocumentController::class, 'storeSale'])
    ->middleware('permission:sales.create')->name('sales.store');
Route::get('sales/{sale}', [DocumentController::class, 'showSale'])
    ->middleware('permission:sales.view')->name('sales.show');
Route::delete('sales/{sale}', [DocumentController::class, 'destroySale'])
    ->middleware('permission:sales.delete')->name('sales.destroy');

Route::get('customers', [TradeController::class, 'customers'])
    ->middleware('permission:customers.view')->name('customers.index');

Route::middleware('permission:customers.manage')->group(function () {
    Route::post('customers', [TradeController::class, 'storeCustomer'])->name('customers.store');
    Route::put('customers/{customer}', [TradeController::class, 'updateCustomer'])->name('customers.update');
    Route::delete('customers/{customer}', [TradeController::class, 'destroyCustomer'])->name('customers.destroy');
});

// --------------------------------------------------------------- finance

Route::get('payments', [FinanceController::class, 'payments'])
    ->middleware('permission:payments.view')->name('payments.index');
Route::post('payments', [DocumentController::class, 'storePayment'])
    ->middleware('permission:payments.manage')->name('payments.store');

Route::get('expenses', [FinanceController::class, 'expenses'])
    ->middleware('permission:expenses.view')->name('expenses.index');

Route::middleware('permission:expenses.manage')->group(function () {
    Route::post('expenses', [FinanceController::class, 'storeExpense'])->name('expenses.store');
    Route::put('expenses/{expense}', [FinanceController::class, 'updateExpense'])->name('expenses.update');
    Route::delete('expenses/{expense}', [FinanceController::class, 'destroyExpense'])->name('expenses.destroy');
});

// ------------------------------------------------------------ accounting

Route::prefix('accounting')->name('accounting.')->group(function () {
    Route::get('accounts', [AccountingController::class, 'accounts'])
        ->middleware('permission:accounts.view')->name('accounts');
    Route::get('journals', [AccountingController::class, 'journals'])
        ->middleware('permission:journals.view')->name('journals');
    Route::get('trial-balance', [AccountingController::class, 'trialBalance'])
        ->middleware('permission:financial_reports.view')->name('trialBalance');

    Route::middleware('permission:accounts.manage')->group(function () {
        Route::post('accounts', [AccountingController::class, 'storeAccount'])->name('accounts.store');
        Route::put('accounts/{account}', [AccountingController::class, 'updateAccount'])->name('accounts.update');
        Route::delete('accounts/{account}', [AccountingController::class, 'destroyAccount'])->name('accounts.destroy');
    });
});
