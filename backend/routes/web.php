<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AccountingController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\PartyController;
use App\Http\Controllers\Api\V1\PurchaseController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Web\ErpViewController;
use App\Http\Controllers\Web\SessionAuthController;
use Illuminate\Support\Facades\Route;

// Session Auth
Route::get('/session/check', [SessionAuthController::class, 'check']);
Route::post('/session/login', [SessionAuthController::class, 'login'])->middleware('throttle:auth');
Route::post('/session/register', [SessionAuthController::class, 'register'])->middleware(['auth', 'throttle:auth']);
Route::post('/session/logout', [SessionAuthController::class, 'logout']);

// Blade ERP Views
Route::get('/', [ErpViewController::class, 'show'])->defaults('page', 'dashboard')->name('login');
Route::get('/pos', [ErpViewController::class, 'show'])->defaults('page', 'pos');
Route::get('/sales', [ErpViewController::class, 'show'])->defaults('page', 'sales');
Route::get('/purchases', [ErpViewController::class, 'show'])->defaults('page', 'purchases');
Route::get('/products', [ErpViewController::class, 'show'])->defaults('page', 'products');
Route::get('/inventory', [ErpViewController::class, 'show'])->defaults('page', 'inventory');
Route::get('/parties', [ErpViewController::class, 'show'])->defaults('page', 'parties');
Route::get('/accounting', [ErpViewController::class, 'show'])->defaults('page', 'accounting');
Route::get('/reports', [ErpViewController::class, 'show'])->defaults('page', 'reports');
Route::get('/accounts', [ErpViewController::class, 'show'])->defaults('page', 'accounts');
Route::get('/settings', [ErpViewController::class, 'show'])->defaults('page', 'settings');

// Internal Same-Origin Session JSON Endpoints for Blade Modules
Route::prefix('api/v1')->middleware(['auth', 'throttle:api'])->group(function (): void {
    Route::post('/auth/change-password', [SessionAuthController::class, 'changePassword']);

    Route::prefix('catalog')->group(function (): void {
        Route::get('/lookups', [CatalogController::class, 'lookups'])
            ->middleware('permission:pos.access,products.manage,purchases.manage,inventory.manage');
        Route::get('/{resource}', [CatalogController::class, 'dictionaryIndex'])
            ->whereIn('resource', ['categories', 'units', 'generics', 'product-types'])
            ->middleware('permission:products.manage');
        Route::post('/{resource}', [CatalogController::class, 'dictionaryStore'])
            ->whereIn('resource', ['categories', 'units', 'generics', 'product-types'])
            ->middleware('permission:products.manage');
        Route::delete('/{resource}/{id}', [CatalogController::class, 'dictionaryDestroy'])
            ->whereIn('resource', ['categories', 'units', 'generics', 'product-types'])
            ->middleware('permission:products.manage');
    });

    Route::get('/products', [CatalogController::class, 'productsIndex'])
        ->middleware('permission:pos.access,products.manage,purchases.manage,inventory.manage');
    Route::post('/products', [CatalogController::class, 'productsStore'])
        ->middleware('permission:products.manage');
    Route::put('/products/{product}', [CatalogController::class, 'productsUpdate'])
        ->middleware('permission:products.manage');
    Route::patch('/products/{product}/toggle-status', [CatalogController::class, 'toggleStatus'])
        ->middleware('permission:products.manage');

    Route::get('/parties', [PartyController::class, 'index'])
        ->middleware('permission:pos.access,sales.manage,purchases.manage,parties.manage');
    Route::post('/parties', [PartyController::class, 'store'])
        ->middleware('permission:pos.access,parties.manage');
    Route::put('/parties/{party}', [PartyController::class, 'update'])
        ->middleware('permission:parties.manage');
    Route::get('/party-payments', [PartyController::class, 'paymentsIndex'])
        ->middleware('permission:sales.manage,parties.manage,accounting.manage');
    Route::post('/party-payments/collection', [PartyController::class, 'recordPayment'])
        ->defaults('direction', 'collection')
        ->middleware('permission:sales.manage,parties.manage');
    Route::post('/party-payments/supplier_payment', [PartyController::class, 'recordPayment'])
        ->defaults('direction', 'supplier_payment')
        ->middleware('permission:parties.manage,accounting.manage');

    Route::get('/purchases', [PurchaseController::class, 'index'])
        ->middleware('permission:purchases.manage');
    Route::post('/purchases', [PurchaseController::class, 'store'])
        ->middleware('permission:purchases.manage,pos.access');
    Route::get('/purchase-requisitions', [PurchaseController::class, 'requisitionsIndex'])
        ->middleware('permission:purchases.manage');
    Route::get('/purchase-requisitions/auto-candidates', [PurchaseController::class, 'autoCandidates'])
        ->middleware('permission:purchases.manage');
    Route::post('/purchase-requisitions', [PurchaseController::class, 'requisitionsStore'])
        ->middleware('permission:purchases.manage');
    Route::patch('/purchase-requisitions/{requisition}/status', [PurchaseController::class, 'updateRequisitionStatus'])
        ->middleware('permission:purchases.manage');

    Route::get('/sales', [SaleController::class, 'index'])
        ->middleware('permission:dashboard.view,sales.manage');
    Route::post('/sales', [SaleController::class, 'store'])
        ->middleware('permission:pos.access,sales.manage');
    Route::get('/sales/by-invoice/{invoiceNo}', [SaleController::class, 'showByInvoice'])
        ->middleware('permission:dashboard.view,sales.manage');
    Route::get('/pos-holds', [SaleController::class, 'holdsIndex'])
        ->middleware('permission:pos.access');
    Route::post('/pos-holds', [SaleController::class, 'holdsStore'])
        ->middleware('permission:pos.access');
    Route::delete('/pos-holds/{hold}', [SaleController::class, 'holdsDestroy'])
        ->middleware('permission:pos.access');
    Route::get('/sale-returns', [SaleController::class, 'returnsIndex'])
        ->middleware('permission:sales.manage');
    Route::post('/sale-returns', [SaleController::class, 'returnsStore'])
        ->middleware('permission:sales.manage');

    Route::prefix('inventory')->middleware('permission:inventory.manage')->group(function (): void {
        Route::get('/stock-in-hand', [InventoryController::class, 'stockInHand']);
        Route::get('/batch-details', [InventoryController::class, 'batchDetails']);
        Route::get('/expiry-report', [InventoryController::class, 'expiryReport']);
        Route::get('/item-ledger', [InventoryController::class, 'itemLedger']);
        Route::get('/adjustments', [InventoryController::class, 'adjustmentsIndex']);
        Route::post('/adjustments', [InventoryController::class, 'adjustmentsStore']);
    });

    Route::prefix('accounting')->group(function (): void {
        Route::get('/accounts', [AccountingController::class, 'accountsList'])
            ->middleware('permission:pos.access,sales.manage,purchases.manage,parties.manage,accounting.manage');

        Route::middleware('permission:accounting.manage')->group(function (): void {
            Route::get('/coa', [AccountingController::class, 'chartOfAccounts']);
            Route::post('/accounts', [AccountingController::class, 'storeAccount']);
            Route::get('/vouchers', [AccountingController::class, 'vouchersIndex']);
            Route::post('/vouchers', [AccountingController::class, 'vouchersStore']);
            Route::get('/trial-balance', [AccountingController::class, 'trialBalance']);
            Route::get('/income-statement', [AccountingController::class, 'incomeStatement']);
            Route::get('/balance-sheet', [AccountingController::class, 'balanceSheet']);
            Route::get('/account-ledger', [AccountingController::class, 'accountLedger']);
        });
    });

    Route::prefix('reports')->middleware('permission:reports.view')->group(function (): void {
        Route::get('/sales-profit', [ReportController::class, 'salesProfit']);
        Route::get('/purchases', [ReportController::class, 'purchaseSummary']);
        Route::get('/stock-alert', [ReportController::class, 'stockAlert']);
        Route::get('/due-customers', [ReportController::class, 'dueCustomers']);
    });

    Route::prefix('settings')->group(function (): void {
        Route::get('/company', [SettingsController::class, 'companyShow'])
            ->middleware('permission:settings.manage');
        Route::put('/company', [SettingsController::class, 'companyUpdate'])
            ->middleware('permission:settings.manage');

        Route::get('/users', [SettingsController::class, 'usersIndex']);
        Route::post('/users', [SettingsController::class, 'usersStore']);
        Route::put('/users/{user}', [SettingsController::class, 'usersUpdate']);
        Route::delete('/users/{user}', [SettingsController::class, 'usersDestroy']);
    });
});
