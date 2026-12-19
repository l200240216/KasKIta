<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PaymentManagementTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-18 12:00:00','Asia/Jakarta'));
        $this->admin=User::create(['name'=>'Bendahara Uji','email'=>'admin@test.invalid','password'=>'testing-only','role'=>Role::Bendahara]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function member(string $email='member@test.invalid',string $name='Siti Rahmawati',MemberStatus $status=MemberStatus::Aktif): Member
    {
        $user=User::create(['name'=>$name,'email'=>$email,'password'=>'testing-only','role'=>Role::Anggota]);
        return Member::create(['user_id'=>$user->id,'joined_at'=>'2026-01-01','status'=>$status]);
    }

    private function period(int $month=12,int $year=2026,int $amount=150000,string $due='2026-12-20'): BillingPeriod
    {
        return BillingPeriod::create(['month'=>$month,'year'=>$year,'amount'=>$amount,'due_date'=>$due,'created_by'=>$this->admin->id]);
    }

    private function bill(BillingPeriod $period,Member $member): Bill
    {
        return Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->id,'amount'=>$period->amount]);
    }

    private function data(Bill $bill,array $overrides=[]): array
    {
        return array_replace(['bill_id'=>$bill->id,'paid_at'=>'2026-12-18','method'=>'transfer_bank'],$overrides);
    }

    private function fixturePayment(Bill $bill,string $reference='REF-FIXTURE-01',string $date='2026-12-18',PaymentMethod $method=PaymentMethod::Tunai): Payment
    {
        return Payment::create(['bill_id'=>$bill->id,'amount'=>$bill->amount,'paid_at'=>$date,'method'=>$method,'reference_code'=>$reference,'recorded_by'=>$this->admin->id]);
    }

    public function test_guest_and_member_cannot_mutate_payments(): void
    {
        $member=$this->member();
        $bill=$this->bill($this->period(),$member);
        $payment=$this->fixturePayment($bill);
        $this->get(route('bendahara.pembayaran.index'))->assertRedirect(route('login'));
        $this->get(route('kuitansi.show',$payment))->assertRedirect(route('login'));
        $this->actingAs($member->user)->get(route('bendahara.pembayaran.index'))->assertForbidden();
        $this->get(route('bendahara.pembayaran.show',$payment))->assertForbidden();
        $this->post(route('bendahara.pembayaran.store'),$this->data($bill))->assertForbidden();
        $this->put(route('bendahara.pembayaran.update',$payment),$this->data($bill))->assertForbidden();
        $this->delete(route('bendahara.pembayaran.destroy',$payment))->assertForbidden();
        $this->assertDatabaseCount('payments',1);
    }

    public function test_record_payment_uses_full_bill_amount_not_submitted_amount_and_audits(): void
    {
        $member=$this->member();
        $period=$this->period();
        $bill=$this->bill($period,$member);
        $this->actingAs($this->admin)->post(route('bendahara.pembayaran.store'),$this->data($bill,[
            'amount'=>1,'recorded_by'=>$member->user_id,'reference_code'=>'fake',
        ]))->assertRedirect(route('bendahara.pembayaran.index',['bulan'=>12,'tahun'=>2026]))->assertSessionHasNoErrors();
        $payment=Payment::sole();
        $this->assertSame(150000,$payment->amount);
        $this->assertSame('REF-20261218-SR-01',$payment->reference_code);
        $this->assertSame($this->admin->id,$payment->recorded_by);
        $this->assertSame('lunas',$bill->fresh()->status->value);
        $this->assertSame(150000,app(CashService::class)->balance());
        $this->assertSame(['lunas'=>1,'belum_lunas'=>0,'menunggak'=>0,'total'=>1],app(CashService::class)->statusCounts($period));
        $log=AuditLog::sole();
        $this->assertSame('created',$log->action);
        $this->assertSame($period->id,$log->new_values['billing_period_id']);
        $this->assertSame($bill->id,$log->new_values['bill_id']);
        $this->assertSame($member->id,$log->new_values['member_id']);
    }

    public function test_duplicate_payment_is_rejected_and_does_not_increase_balance(): void
    {
        $bill=$this->bill($this->period(),$this->member());
        $this->actingAs($this->admin)->post(route('bendahara.pembayaran.store'),$this->data($bill))->assertSessionHasNoErrors();
        $this->post(route('bendahara.pembayaran.store'),$this->data($bill))->assertSessionHasErrors('bill_id');
        $this->assertDatabaseCount('payments',1);
        $this->assertSame(150000,app(CashService::class)->balance());
        $this->assertDatabaseCount('audit_logs',1);
    }

    public function test_payment_rejects_invalid_date_method_and_missing_bill(): void
    {
        $bill=$this->bill($this->period(),$this->member());
        $this->actingAs($this->admin)->post(route('bendahara.pembayaran.store'),$this->data($bill,[
            'paid_at'=>'2026-12-19','method'=>'other','bill_id'=>99999,
        ]))->assertSessionHasErrors(['paid_at','method','bill_id']);
        $this->assertDatabaseCount('payments',0);
        $this->assertDatabaseCount('audit_logs',0);
    }

    public function test_inactive_member_old_unpaid_bill_can_be_settled(): void
    {
        $member=$this->member(status:MemberStatus::Nonaktif);
        $bill=$this->bill($this->period(11,2026,150000,'2026-11-30'),$member);
        $this->actingAs($this->admin)->get(route('bendahara.pembayaran.index',['modal'=>'create','bill_id'=>$bill->id]))
            ->assertOk()->assertSee($member->user->name)->assertSee('Menunggak');
        $this->post(route('bendahara.pembayaran.store'),$this->data($bill))->assertSessionHasNoErrors();
        $this->assertSame('lunas',$bill->fresh()->status->value);
        $this->assertSame(MemberStatus::Nonaktif,$member->fresh()->status);
    }

    public function test_reference_sequence_is_unique_for_same_initials_and_date(): void
    {
        $period=$this->period();
        $a=$this->bill($period,$this->member('a@test.invalid','Siti Rahmawati'));
        $b=$this->bill($period,$this->member('b@test.invalid','Sari Rahayu'));
        $this->actingAs($this->admin)->post(route('bendahara.pembayaran.store'),$this->data($a))->assertSessionHasNoErrors();
        $this->post(route('bendahara.pembayaran.store'),$this->data($b))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payments',['bill_id'=>$a->id,'reference_code'=>'REF-20261218-SR-01']);
        $this->assertDatabaseHas('payments',['bill_id'=>$b->id,'reference_code'=>'REF-20261218-SR-02']);
    }

    public function test_deleted_reference_is_not_reused_when_bill_is_paid_again(): void
    {
        $bill=$this->bill($this->period(),$this->member());
        $this->actingAs($this->admin)->post(route('bendahara.pembayaran.store'),$this->data($bill))->assertSessionHasNoErrors();
        $payment=Payment::sole();
        $this->delete(route('bendahara.pembayaran.destroy',$payment))->assertSessionHasNoErrors();
        $this->assertSame('belum_lunas',$bill->fresh()->status->value);
        $this->post(route('bendahara.pembayaran.store'),$this->data($bill))->assertSessionHasNoErrors();
        $this->assertSame('REF-20261218-SR-02',Payment::sole()->reference_code);
        $this->assertSame(3,AuditLog::count());
    }

    public function test_correct_payment_changes_only_date_and_method_without_new_reference(): void
    {
        $period=$this->period();
        $bill=$this->bill($period,$this->member());
        $other=$this->bill($period,$this->member('other@test.invalid','Orang Lain'));
        $payment=$this->fixturePayment($bill);
        $this->actingAs($this->admin)->put(route('bendahara.pembayaran.update',$payment),[
            'paid_at'=>'2026-11-30','method'=>'transfer_bank','bill_id'=>$other->id,
            'amount'=>1,'reference_code'=>'fake','recorded_by'=>$other->member->user_id,
        ])->assertRedirect(route('bendahara.pembayaran.index',['bulan'=>11,'tahun'=>2026]))->assertSessionHasNoErrors();
        $fresh=$payment->fresh();
        $this->assertSame($bill->id,$fresh->bill_id);
        $this->assertSame(150000,$fresh->amount);
        $this->assertSame('REF-FIXTURE-01',$fresh->reference_code);
        $this->assertSame($this->admin->id,$fresh->recorded_by);
        $this->assertSame('2026-11-30',$fresh->paid_at->toDateString());
        $this->assertSame(PaymentMethod::TransferBank,$fresh->method);
        $this->assertSame(0,app(CashService::class)->totalIncome('2026-12-01','2026-12-31'));
        $this->assertSame(150000,app(CashService::class)->totalIncome('2026-11-01','2026-11-30'));
        $this->assertSame($period->id,AuditLog::sole()->new_values['billing_period_id']);
    }

    public function test_delete_rejects_negative_cash_balance(): void
    {
        $bill=$this->bill($this->period(),$this->member());
        $payment=$this->fixturePayment($bill);
        Expense::create(['spent_at'=>'2026-12-18','category'=>ExpenseCategory::Konsumsi,'description'=>'Uji','amount'=>100000,'receipt_path'=>'test.png','receipt_original_name'=>'test.png','recorded_by'=>$this->admin->id]);
        $this->actingAs($this->admin)->delete(route('bendahara.pembayaran.destroy',$payment))->assertSessionHasErrors('payment');
        $this->assertDatabaseHas('payments',['id'=>$payment->id]);
        $this->assertSame(50000,app(CashService::class)->balance());
        $this->assertDatabaseCount('audit_logs',0);
    }

    public function test_delete_overdue_payment_restores_overdue_bill_and_locks_historical_period(): void
    {
        $period=$this->period(11,2026,150000,'2026-11-30');
        $bill=$this->bill($period,$this->member());
        $payment=$this->fixturePayment($bill);
        $this->actingAs($this->admin)->delete(route('bendahara.pembayaran.destroy',$payment))->assertSessionHasNoErrors();
        $this->assertSame('menunggak',$bill->fresh()->status->value);
        $this->assertSame(0,app(CashService::class)->balance());
        $this->assertSame(150000,app(CashService::class)->overdueTotal());
        $this->assertSame($period->id,AuditLog::sole()->old_values['billing_period_id']);
        $this->put(route('bendahara.periode.update',$period),['amount'=>170000,'due_date'=>'2026-11-30'])->assertSessionHasErrors('amount');
        $this->delete(route('bendahara.periode.destroy',$period))->assertSessionHasErrors('period');
    }

    public function test_late_payment_counts_in_actual_payment_month_and_admin_filters_work(): void
    {
        $prior=$this->period(11,2026,150000,'2026-11-30');
        $current=$this->period();
        $one=$this->bill($prior,$this->member('a@test.invalid','Siti Rahmawati'));
        $two=$this->bill($current,$this->member('b@test.invalid','Ahmad Fauzi'));
        $this->fixturePayment($one,'REF-ONE','2026-12-18',PaymentMethod::TransferBank);
        $this->fixturePayment($two,'REF-TWO','2026-12-18',PaymentMethod::Tunai);
        $this->actingAs($this->admin)->get(route('bendahara.pembayaran.index',['bulan'=>12,'tahun'=>2026,'method'=>'transfer_bank','q'=>'Siti']))
            ->assertOk()->assertViewHas('total',300000)->assertSee('Siti Rahmawati')->assertDontSee('Ahmad Fauzi');
        $this->get(route('bendahara.pembayaran.index',['bulan'=>11,'tahun'=>2026]))->assertOk()->assertViewHas('total',0);
    }

    public function test_member_history_and_receipt_access_are_owner_scoped(): void
    {
        $one=$this->member('a@test.invalid','Siti Rahmawati');
        $two=$this->member('b@test.invalid','Ahmad Fauzi');
        $p=$this->period();
        $own=$this->fixturePayment($this->bill($p,$one),'REF-OWN');
        $other=$this->fixturePayment($this->bill($p,$two),'REF-OTHER');
        $this->actingAs($one->user)->get(route('anggota.riwayat.index',['tahun'=>2026,'member_id'=>$two->id]))
            ->assertOk()->assertSee('REF-OWN')->assertDontSee('REF-OTHER')->assertViewHas('total',150000);
        $this->get(route('anggota.riwayat.show',$own))->assertOk()->assertSee('Bukti Pembayaran Iuran')->assertSee('KasKita')->assertSee('REF-OWN');
        $this->get(route('anggota.riwayat.show',$other))->assertNotFound();
        $this->get(route('kuitansi.show',$other))->assertNotFound();
        $this->get(route('kuitansi.show',$own))->assertRedirect(route('anggota.riwayat.show',$own));
        $this->actingAs($this->admin)->get(route('kuitansi.show',$other))
            ->assertRedirect(route('bendahara.pembayaran.show',['payment'=>$other,'modal'=>'receipt']));
    }

    public function test_member_history_search_period_reference_method_and_year(): void
    {
        $member=$this->member();
        $prior=$this->period(11,2026,150000,'2026-11-30');
        $current=$this->period();
        $this->fixturePayment($this->bill($prior,$member),'REF-NOV','2026-12-01',PaymentMethod::TransferBank);
        $this->fixturePayment($this->bill($current,$member),'REF-DEC','2026-12-18',PaymentMethod::Tunai);
        $this->actingAs($member->user)->get(route('anggota.riwayat.index',['tahun'=>2026,'q'=>'November','method'=>'transfer_bank']))
            ->assertOk()->assertSee('REF-NOV')->assertDontSee('REF-DEC')->assertViewHas('total',300000);
        $this->get(route('anggota.riwayat.index',['tahun'=>2026,'q'=>'REF-DEC']))->assertOk()->assertSee('REF-DEC')->assertDontSee('REF-NOV');
        $this->get(route('anggota.riwayat.index',['tahun'=>2025]))->assertOk()->assertViewHas('total',0);
    }

    public function test_payment_modals_render_and_bill_link_is_activated(): void
    {
        $period=$this->period();
        $paid=$this->bill($period,$this->member('a@test.invalid'));
        $unpaid=$this->bill($period,$this->member('b@test.invalid','Anggota B'));
        $payment=$this->fixturePayment($paid);
        $this->actingAs($this->admin)->get(route('bendahara.pembayaran.index'))->assertOk()->assertSee('Riwayat Pembayaran Iuran');
        $this->get(route('bendahara.pembayaran.index',['modal'=>'create','bill_id'=>$unpaid->id]))->assertOk()->assertSee('Catat Pembayaran Iuran')->assertSee('Anggota B');
        foreach (['edit'=>'Edit Pembayaran Iuran','delete'=>'Hapus Pembayaran Iuran?','receipt'=>'Bukti Pembayaran Iuran'] as $modal=>$title) {
            $this->get(route('bendahara.pembayaran.show',['payment'=>$payment,'modal'=>$modal]))->assertOk()->assertSee($title);
        }
        $this->get(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026]))->assertOk()->assertSee(route('bendahara.pembayaran.index',['modal'=>'create','bill_id'=>$unpaid->id]));
    }
}
