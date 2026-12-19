<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Bendahara\MemberController;
use App\Http\Controllers\Bendahara\BillingController;
use App\Http\Controllers\Bendahara\PaymentController;
use App\Http\Controllers\Bendahara\ExpenseController;
use App\Http\Controllers\Bendahara\ReportController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

// Parent group in web.php is responsible for auth and active-account verification.
Route::prefix('bendahara')->name('bendahara.')->middleware(EnsureRole::class.':bendahara')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'bendahara'])->name('dashboard');

    // Phase 4: Data Anggota.
    Route::get('/anggota', [MemberController::class, 'index'])->name('anggota.index');
    Route::post('/anggota', [MemberController::class, 'store'])->name('anggota.store');
    Route::get('/anggota/{member}', [MemberController::class, 'show'])->name('anggota.show');
    Route::put('/anggota/{member}', [MemberController::class, 'update'])->name('anggota.update');
    Route::patch('/anggota/{member}/status', [MemberController::class, 'updateStatus'])->name('anggota.status');
    Route::delete('/anggota/{member}', [MemberController::class, 'destroy'])->name('anggota.destroy');
    // Phase 5: Tagihan Iuran.
    Route::get('/tagihan', [BillingController::class, 'index'])->name('tagihan.index');
    Route::get('/tagihan/{bill}', [BillingController::class, 'show'])->name('tagihan.show');
    Route::post('/periode-tagihan', [BillingController::class, 'store'])->name('periode.store');
    Route::put('/periode-tagihan/{period}', [BillingController::class, 'update'])->name('periode.update');
    Route::delete('/periode-tagihan/{period}', [BillingController::class, 'destroy'])->name('periode.destroy');
    // Phase 6: Pembayaran.
    Route::get('/pembayaran', [PaymentController::class,'index'])->name('pembayaran.index');
    Route::post('/pembayaran', [PaymentController::class,'store'])->name('pembayaran.store');
    Route::get('/pembayaran/{payment}', [PaymentController::class,'show'])->name('pembayaran.show');
    Route::put('/pembayaran/{payment}', [PaymentController::class,'update'])->name('pembayaran.update');
    Route::delete('/pembayaran/{payment}', [PaymentController::class,'destroy'])->name('pembayaran.destroy');
    // Phase 7: Pengeluaran.
    Route::get('/pengeluaran',[ExpenseController::class,'index'])->name('pengeluaran.index');
    Route::post('/pengeluaran',[ExpenseController::class,'store'])->name('pengeluaran.store');
    Route::get('/pengeluaran/{expense}',[ExpenseController::class,'show'])->name('pengeluaran.show');
    Route::put('/pengeluaran/{expense}',[ExpenseController::class,'update'])->name('pengeluaran.update');
    Route::delete('/pengeluaran/{expense}',[ExpenseController::class,'destroy'])->name('pengeluaran.destroy');
    // Phase 9: Laporan Keuangan.
    Route::get('/laporan',[ReportController::class,'index'])->name('laporan.index');
    Route::get('/laporan/pdf',[ReportController::class,'pdf'])->name('laporan.pdf');
    Route::get('/laporan/excel',[ReportController::class,'excel'])->name('laporan.excel');
});
