<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountingController;
use App\Http\Controllers\Api\MasterOptionController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DepositController;
use App\Http\Controllers\Api\DocumentServiceController;
use App\Http\Controllers\Api\DssController;
use App\Http\Controllers\Api\JournalController;
use App\Http\Controllers\Api\LeasingController;
use App\Http\Controllers\Api\MotorcycleController;
use App\Http\Controllers\Api\OperatingExpenseController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SupplyController;
use App\Http\Controllers\Api\VehicleCostController;
use Illuminate\Support\Facades\Route;

/*
| Semua rute di file ini otomatis berawalan /api
| Contoh: POST http://127.0.0.1:8000/api/login
*/

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/login/otp', [AuthController::class, 'verifyLoginOtp'])->middleware('throttle:10,1');
Route::post('/login/otp/resend', [AuthController::class, 'resendLoginOtp'])->middleware('throttle:5,1');
Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');

// Tanpa login: profil singkat dan gambar (dipakai halaman login dan tag <img>)
Route::get('/showroom', [MediaController::class, 'showroom']);
Route::get('/media/logo', [MediaController::class, 'logo']);
Route::get('/media/motor/{motorcycle}', [MediaController::class, 'motor']);

Route::middleware(['auth:sanctum', 'aktivitas'])->group(function () {
    // Autentikasi
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateMe']);
    Route::put('/me/password', [AuthController::class, 'changePassword']);
    Route::post('/me/email/code', [AuthController::class, 'requestEmailCode'])->middleware('throttle:5,1');
    Route::put('/me/email', [AuthController::class, 'verifyEmail']);
    Route::put('/me/otp', [AuthController::class, 'toggleOtp']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Data master
    Route::apiResource('suppliers', SupplierController::class);
    Route::apiResource('customers', CustomerController::class);
    Route::get('/accounts', [AccountController::class, 'index']);

    // Pengaturan: kode rekening, data master dropdown, pengaturan umum
    Route::post('/accounts', [AccountController::class, 'store']);
    Route::put('/accounts/{account}', [AccountController::class, 'update']);
    Route::get('/master/options', [MasterOptionController::class, 'options']);
    Route::apiResource('master-options', MasterOptionController::class)->except('show');
    Route::get('/settings', [SettingController::class, 'index']);
    Route::put('/settings/profile', [SettingController::class, 'updateProfile']);
    Route::post('/settings/logo', [SettingController::class, 'uploadLogo']);
    Route::delete('/settings/logo', [SettingController::class, 'deleteLogo']);

    // Unit motor (dibuat lewat pembelian, bukan form terpisah)
    Route::get('/motorcycles', [MotorcycleController::class, 'index']);
    Route::get('/motorcycles/{motorcycle}', [MotorcycleController::class, 'show']);
    Route::put('/motorcycles/{motorcycle}', [MotorcycleController::class, 'update']);
    Route::post('/motorcycles/{motorcycle}/photo', [MotorcycleController::class, 'uploadPhoto']);
    Route::delete('/motorcycles/{motorcycle}/photo', [MotorcycleController::class, 'deletePhoto']);

    // Transaksi
    Route::get('/purchases', [PurchaseController::class, 'index']);
    Route::post('/purchases', [PurchaseController::class, 'store']);
    Route::put('/purchases/{purchase}', [PurchaseController::class, 'update']);
    Route::delete('/purchases/{purchase}', [PurchaseController::class, 'destroy']);
    Route::get('/vehicle-costs', [VehicleCostController::class, 'index']);
    Route::post('/vehicle-costs', [VehicleCostController::class, 'store']);
    Route::put('/vehicle-costs/{vehicleCost}', [VehicleCostController::class, 'update']);
    Route::delete('/vehicle-costs/{vehicleCost}', [VehicleCostController::class, 'destroy']);
    Route::get('/sales', [SaleController::class, 'index']);
    Route::post('/sales', [SaleController::class, 'store']);
    Route::delete('/sales/{sale}', [SaleController::class, 'destroy']);
    Route::get('/operating-expenses', [OperatingExpenseController::class, 'index']);
    Route::post('/operating-expenses', [OperatingExpenseController::class, 'store']);
    Route::put('/operating-expenses/{operatingExpense}', [OperatingExpenseController::class, 'update']);
    Route::delete('/operating-expenses/{operatingExpense}', [OperatingExpenseController::class, 'destroy']);

    // Penjualan kredit (leasing)
    Route::get('/leasing', [LeasingController::class, 'index']);
    Route::get('/leasing/companies', [LeasingController::class, 'companies']);
    Route::post('/leasing/{sale}/disburse', [LeasingController::class, 'disburse']);
    Route::post('/leasing/{sale}/commission', [LeasingController::class, 'commission']);

    // Uang muka / tanda jadi pelanggan
    Route::get('/deposits', [DepositController::class, 'index']);
    Route::post('/deposits', [DepositController::class, 'store']);
    Route::put('/deposits/{deposit}', [DepositController::class, 'update']);
    Route::delete('/deposits/{deposit}', [DepositController::class, 'destroy']);
    Route::post('/deposits/{deposit}/refund', [DepositController::class, 'refund']);
    Route::post('/deposits/{deposit}/forfeit', [DepositController::class, 'forfeit']);


    // Pendapatan lain-lain: pengurusan surat, pengantaran pinjaman, bonus leasing
    Route::get('/document-services', [DocumentServiceController::class, 'index']);
    Route::post('/document-services', [DocumentServiceController::class, 'store']);
    Route::put('/document-services/{documentService}', [DocumentServiceController::class, 'update']);
    Route::delete('/document-services/{documentService}', [DocumentServiceController::class, 'destroy']);

    // Perlengkapan (bahan habis pakai)
    Route::get('/supplies', [SupplyController::class, 'index']);
    Route::post('/supplies', [SupplyController::class, 'store']);
    Route::put('/supplies/{supply}', [SupplyController::class, 'update']);
    Route::delete('/supplies/{supply}', [SupplyController::class, 'destroy']);
    Route::post('/supplies/usages', [SupplyController::class, 'storeUsage']);
    Route::put('/supplies/usages/{usage}', [SupplyController::class, 'updateUsage']);
    Route::delete('/supplies/usages/{usage}', [SupplyController::class, 'destroyUsage']);
    Route::get('/supplies/count-preview', [SupplyController::class, 'countPreview']);
    Route::post('/supplies/counts', [SupplyController::class, 'storeCount']);
    Route::delete('/supplies/counts/{count}', [SupplyController::class, 'destroyCount']);

    // Jurnal
    Route::get('/journals', [JournalController::class, 'index']);
    Route::post('/journals/capital', [JournalController::class, 'storeCapital']);
    Route::post('/journals/withdrawal', [JournalController::class, 'storeWithdrawal']);
    Route::post('/journals/general', [JournalController::class, 'storeGeneral']);
    Route::post('/journals/transfer', [JournalController::class, 'storeTransfer']);
    Route::put('/journals/{journal}', [JournalController::class, 'updateManual']);
    Route::delete('/journals/{journal}', [JournalController::class, 'destroyManual']);

    // Saldo awal, tutup buku, riwayat aktivitas, cadangan data
    Route::get('/opening-balance', [AccountingController::class, 'opening']);
    Route::put('/opening-balance', [AccountingController::class, 'saveOpening']);
    Route::get('/period-lock', [AccountingController::class, 'periodLock']);
    Route::post('/period-lock', [AccountingController::class, 'closePeriod']);
    Route::delete('/period-lock', [AccountingController::class, 'reopenPeriod']);
    Route::get('/activity-logs', [AccountingController::class, 'activityLogs']);
    Route::get('/backup', [AccountingController::class, 'backup']);
    Route::get('/backup/last', [AccountingController::class, 'lastBackup']);

    // Prediksi harga dan DSS (RM 3)
    Route::get('/ml/options', [DssController::class, 'options']);
    Route::get('/ml/health', [DssController::class, 'health']);
    Route::post('/predictions', [DssController::class, 'predict']);
    Route::get('/predictions', [DssController::class, 'predictions']);
    Route::post('/dss/purchase', [DssController::class, 'purchase']);
    Route::post('/dss/sale/{motorcycle}', [DssController::class, 'sale']);
    Route::get('/recommendations', [DssController::class, 'recommendations']);

    // Laporan (?from=YYYY-MM-DD&to=YYYY-MM-DD, neraca ?date=YYYY-MM-DD)
    Route::prefix('reports')->group(function () {
        Route::get('/stock', [ReportController::class, 'stock']);
        Route::get('/purchases-sales', [ReportController::class, 'purchasesSales']);
        Route::get('/income-statement', [ReportController::class, 'incomeStatement']);
        Route::get('/balance-sheet', [ReportController::class, 'balanceSheet']);
        Route::get('/equity-changes', [ReportController::class, 'equityChanges']);
        Route::get('/cash-flow', [ReportController::class, 'cashFlow']);
        Route::get('/general-ledger', [ReportController::class, 'generalLedger']);
        Route::get('/trial-balance', [ReportController::class, 'trialBalance']);
        Route::get('/prediction-accuracy', [ReportController::class, 'predictionAccuracy']);
    });
});
