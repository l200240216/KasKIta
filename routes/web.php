<?php
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\Webhooks\MidtransQrisWebhookController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Middleware\EnsureActiveMember;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

// Midtrans posts signed JSON server-to-server. Exempt ONLY this route from
// browser-session and CSRF middleware; every member/admin form stays protected.
Route::post('/webhooks/midtrans/qris', MidtransQrisWebhookController::class)
    ->withoutMiddleware([
        PreventRequestForgery::class, StartSession::class, ShareErrorsFromSession::class,
        EncryptCookies::class, AddQueuedCookiesToResponse::class,
    ])
    ->middleware('throttle:60,1,qris-webhook')
    ->name('webhooks.midtrans.qris');

Route::view('/', 'landing.index')->name('landing');

Route::get('/setup-check', function (CashService $cash) {
    abort_unless(app()->environment('local') && in_array(request()->ip(), ['127.0.0.1', '::1'], true), 404);
    try {
        $tables = ['users', 'members', 'billing_periods', 'bills', 'payments', 'expenses', 'audit_logs'];
        $ready = collect($tables)->every(fn ($table) => Schema::hasTable($table));
        if (! $ready) {
            return view('setup-check', ['ready' => false, 'counts' => [], 'stats' => []]);
        }
        return view('setup-check', [
            'ready' => true,
            'counts' => [
                'Akun' => User::count(), 'Anggota' => Member::count(),
                'Periode' => BillingPeriod::count(), 'Tagihan' => Bill::count(),
                'Pembayaran' => Payment::count(), 'Pengeluaran' => Expense::count(),
            ],
            'stats' => [
                'income' => $cash->totalIncome(), 'expense' => $cash->totalExpense(),
                'balance' => $cash->balance(), 'unpaid' => $cash->unpaidTotal(), 'overdue' => $cash->overdueTotal(),
            ],
        ]);
    } catch (Throwable $e) {
        return view('setup-check', ['ready' => false, 'counts' => [], 'stats' => []]);
    }
})->name('setup.check');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware(['auth', EnsureActiveMember::class])->group(function () {
    Route::get('/dashboard', [LoginController::class, 'dashboard'])->name('dashboard');

    Route::get('/kuitansi/{payment}', [ReceiptController::class,'show'])->name('kuitansi.show');

    Route::get('/nota/{expense}',[ExpenseReceiptController::class,'show'])->name('nota.show');
    Route::get('/nota/{expense}/preview',[ExpenseReceiptController::class,'preview'])->name('nota.preview');

    require __DIR__.'/bendahara.php';
    require __DIR__.'/anggota.php';
});
