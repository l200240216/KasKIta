<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QrisFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function fixtureBill(): Bill
    {
        $admin = User::create([
            'name' => 'Bendahara Uji', 'email' => 'qris-admin@test.invalid',
            'password' => 'testing-only', 'role' => Role::Bendahara,
        ]);
        $payer = User::create([
            'name' => 'Anggota Uji', 'email' => 'qris-member@test.invalid',
            'password' => 'testing-only', 'role' => Role::Anggota,
        ]);
        $member = Member::create([
            'user_id' => $payer->id, 'joined_at' => '2026-01-01',
            'status' => MemberStatus::Aktif,
        ]);
        $period = BillingPeriod::create([
            'month' => 12, 'year' => 2026, 'amount' => 150000,
            'due_date' => '2026-12-31', 'created_by' => $admin->id,
        ]);
        return Bill::create([
            'billing_period_id' => $period->id, 'member_id' => $member->id,
            'amount' => $period->amount,
        ]);
    }

    private function attempt(Bill $bill, string $order, array $overrides = []): int
    {
        return (int) DB::table('payment_attempts')->insertGetId(array_replace([
            'bill_id' => $bill->id,
            'initiated_by' => $bill->member->user_id,
            'active_bill_id' => $bill->id,
            'order_id' => $order,
            'provider' => 'midtrans',
            'environment' => 'sandbox',
            'amount' => $bill->amount,
            'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    public function test_pending_attempt_does_not_mark_bill_paid_or_increase_balance(): void
    {
        $bill = $this->fixtureBill();
        $id = $this->attempt($bill, 'KSK-SBX-01');
        $attempt = PaymentAttempt::findOrFail($id);
        $this->assertSame(PaymentAttemptStatus::Pending, $attempt->status);
        $this->assertTrue($attempt->status->holdsSlot());
        $this->assertTrue($attempt->bill->is($bill));
        $this->assertSame(150000, $attempt->amount);
        $this->assertDatabaseCount('payments', 0);
        $this->assertNotSame('lunas', $bill->fresh()->status->value);
        $this->assertSame(0, app(CashService::class)->balance());
    }

    public function test_only_one_active_attempt_per_bill_is_enforced_by_database(): void
    {
        $bill = $this->fixtureBill();
        $this->attempt($bill, 'KSK-SBX-02');
        $this->expectException(QueryException::class);
        $this->attempt($bill, 'KSK-SBX-03');
    }

    public function test_order_id_cannot_be_reused_even_for_inactive_attempt(): void
    {
        $bill = $this->fixtureBill();
        $this->attempt($bill, 'KSK-SBX-04', ['status' => 'expired', 'active_bill_id' => null]);
        $this->expectException(QueryException::class);
        $this->attempt($bill, 'KSK-SBX-04');
    }

    public function test_closed_attempts_preserve_history_and_allow_new_active_attempt(): void
    {
        $bill = $this->fixtureBill();
        $this->attempt($bill, 'KSK-SBX-05', ['status' => 'expired', 'active_bill_id' => null]);
        $this->attempt($bill, 'KSK-SBX-06', ['status' => 'cancelled', 'active_bill_id' => null]);
        $this->attempt($bill, 'KSK-SBX-07');
        $this->assertDatabaseCount('payment_attempts', 3);
        $this->assertSame(1, DB::table('payment_attempts')->whereNotNull('active_bill_id')->count());
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('sandbox', config('qris.environment'));
        $this->assertSame('https://api.sandbox.midtrans.com', config('qris.base_url'));
    }
}
