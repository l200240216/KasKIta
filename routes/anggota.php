<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Anggota\MyBillController;
use App\Http\Controllers\Anggota\MyPaymentController;
use App\Http\Controllers\Anggota\GroupExpenseController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

// Parent group in web.php is responsible for auth and active-account verification.
Route::prefix('anggota')->name('anggota.')->middleware(EnsureRole::class.':anggota')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'anggota'])->name('dashboard');

    // Phase 5: Iuran Saya.
    Route::get('/iuran-saya', [MyBillController::class, 'index'])->name('iuran.index');
    Route::get('/iuran-saya/{bill}', [MyBillController::class, 'show'])->name('iuran.show');
    // Phase 6: Riwayat Pembayaran.
    Route::get('/riwayat-pembayaran', [MyPaymentController::class,'index'])->name('riwayat.index');
    Route::get('/riwayat-pembayaran/{payment}', [MyPaymentController::class,'show'])->name('riwayat.show');
    // Phase 7: Pengeluaran Kas.
    Route::get('/pengeluaran',[GroupExpenseController::class,'index'])->name('pengeluaran.index');
    Route::get('/pengeluaran/{expense}',[GroupExpenseController::class,'show'])->name('pengeluaran.show');
});
