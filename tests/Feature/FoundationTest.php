<?php
namespace Tests\Feature;
use App\Enums\BillStatus;
use App\Enums\ExpenseCategory;
use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\BillingPeriod;
use App\Models\Bill;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashService;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $admin = User::create(['name'=>'Admin test', 'email'=>'admin@test.invalid', 'password'=>'testing-only', 'role'=>Role::Bendahara]);
        $user = User::create(['name'=>'Member test', 'email'=>'member@test.invalid', 'password'=>'testing-only', 'role'=>Role::Anggota]);
        $member = Member::create(['user_id'=>$user->id, 'joined_at'=>'2026-01-01', 'status'=>MemberStatus::Aktif]);
        $period = BillingPeriod::create(['month'=>12, 'year'=>2026,'amount'=>150000,'due_date'=>'2026-12-20','created_by'=>$admin->id]);
        $bill = Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->id,'amount'=>150000]);
        return [$admin, $member, $period, $bill];
    }

    public function test_domain_schema_exists_and_diagnostic_is_not_public(): void
    {
        foreach (['users','members','billing_periods','bills','payments','expenses','audit_logs'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->withoutVite()->get('/')->assertOk();
        $this->get('/setup-check')->assertNotFound();
    }

    public function test_status_changes_at_h_plus_one_and_payment_has_priority(): void
    {
        [$admin, , $period, $bill] = $this->fixture();
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00', 'Asia/Jakarta'));
        $this->assertSame(BillStatus::BelumLunas, $bill->fresh()->status);
        $this->travelTo(Carbon::parse('2026-12-21 12:00:00', 'Asia/Jakarta'));
        $this->assertSame(BillStatus::Menunggak, $bill->fresh()->status);
        Payment::create(['bill_id'=>$bill->id,'amount'=>150000,'paid_at'=>'2026-12-21','method'=>PaymentMethod::Tunai,'reference_code'=>'REF-TEST-01','recorded_by'=>$admin->id]);
        $this->assertSame(BillStatus::Lunas, $bill->fresh()->status);
        $this->assertSame(['lunas'=>1,'belum_lunas'=>0,'menunggak'=>0,'total'=>1], app(CashService::class)->statusCounts($period));
        $this->travelBack();
    }

    public function test_unique_constraint_blocks_duplicate_payment(): void
    {
        [$admin, , , $bill] = $this->fixture();
        $data = ['bill_id'=>$bill->id,'amount'=>150000,'paid_at'=>'2026-12-18','method'=>PaymentMethod::Tunai,'reference_code'=>'REF-TEST-01','recorded_by'=>$admin->id];
        Payment::create($data);
        $this->expectException(QueryException::class);
        Payment::create(array_replace($data, ['reference_code'=>'REF-TEST-02']));
    }

    public function test_cash_uses_transaction_date_and_unpaid_is_not_income(): void
    {
        [$admin, $member, , $bill] = $this->fixture();
        $this->travelTo(Carbon::parse('2027-01-01 12:00:00', 'Asia/Jakarta'));
        $nov = BillingPeriod::create(['month'=>11,'year'=>2026,'amount'=>150000,'due_date'=>'2026-11-30','created_by'=>$admin->id]);
        Bill::create(['billing_period_id'=>$nov->id,'member_id'=>$member->id,'amount'=>150000]);
        $cash = app(CashService::class);
        $this->assertSame(0, $cash->totalIncome());
        $this->assertSame(300000, $cash->unpaidTotal());
        Payment::create(['bill_id'=>$bill->id,'amount'=>150000,'paid_at'=>'2027-01-01','method'=>PaymentMethod::TransferBank,'reference_code'=>'REF-TEST-LATE','recorded_by'=>$admin->id]);
        Expense::create(['spent_at'=>'2027-01-01','category'=>ExpenseCategory::Konsumsi,'description'=>'Uji','amount'=>25000,'receipt_path'=>'test.png','receipt_original_name'=>'test.png','recorded_by'=>$admin->id]);
        $this->assertSame(0, $cash->totalIncome('2026-12-01', '2026-12-31'));
        $this->assertSame(150000, $cash->totalIncome('2027-01-01', '2027-01-31'));
        $this->assertSame(125000, $cash->balance());
        $this->assertSame(150000, $cash->overdueTotal());
        $this->travelBack();
    }

    public function test_audit_removes_sensitive_keys(): void
    {
        [$admin, $member] = $this->fixture();
        DB::transaction(function () use ($admin, $member): void {
            $log = app(AuditLogger::class)->log($admin, 'updated', 'member', $member->id, ['status'=>'aktif','password'=>'secret'], ['status'=>'nonaktif']);
            $this->assertSame(['status'=>'aktif'], $log->old_values);
        });
    }
}
