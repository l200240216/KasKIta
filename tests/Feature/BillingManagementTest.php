<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-18 12:00:00','Asia/Jakarta'));
        $this->admin = User::create(['name'=>'Bendahara Uji','email'=>'treasurer@test.invalid','password'=>'test-password','role'=>Role::Bendahara]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function member(string $email='member@test.invalid', string $name='Anggota Uji', MemberStatus $status=MemberStatus::Aktif): Member
    {
        $user = User::create(['name'=>$name,'email'=>$email,'password'=>'test-password','role'=>Role::Anggota]);
        return Member::create(['user_id'=>$user->id,'joined_at'=>'2026-11-01','status'=>$status]);
    }

    private function data(array $overrides=[]): array
    {
        return array_replace(['month'=>12,'year'=>2026,'amount'=>150000,'due_date'=>'2026-12-20'],$overrides);
    }

    private function period(int $month=12, int $year=2026, int $amount=150000, string $due='2026-12-20'): BillingPeriod
    {
        return BillingPeriod::create(['month'=>$month,'year'=>$year,'amount'=>$amount,'due_date'=>$due,'created_by'=>$this->admin->id]);
    }

    private function bill(BillingPeriod $period, Member $member): Bill
    {
        return Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->id,'amount'=>$period->amount]);
    }

    private function payment(Bill $bill, string $reference='REF-TEST'): Payment
    {
        return Payment::create(['bill_id'=>$bill->id,'amount'=>$bill->amount,'paid_at'=>today()->toDateString(),'method'=>PaymentMethod::Tunai,'reference_code'=>$reference,'recorded_by'=>$this->admin->id]);
    }

    public function test_guest_and_wrong_role_cannot_access_billing_routes(): void
    {
        $member = $this->member();
        $period = $this->period();
        $bill = $this->bill($period,$member);
        $this->get(route('bendahara.tagihan.index'))->assertRedirect(route('login'));
        $this->get(route('anggota.iuran.index'))->assertRedirect(route('login'));
        $this->actingAs($member->user)->get(route('bendahara.tagihan.index'))->assertForbidden();
        $this->get(route('bendahara.tagihan.show',$bill))->assertForbidden();
        $this->post(route('bendahara.periode.store'),$this->data())->assertForbidden();
        $this->put(route('bendahara.periode.update',$period),$this->data())->assertForbidden();
        $this->delete(route('bendahara.periode.destroy',$period))->assertForbidden();
        $this->actingAs($this->admin)->get(route('anggota.iuran.index'))->assertForbidden();
        $this->get(route('anggota.iuran.show',$bill))->assertForbidden();
    }

    public function test_publish_generates_one_bill_per_active_member_and_records_audit(): void
    {
        $first = $this->member('first@test.invalid');
        $second = $this->member('second@test.invalid');
        $inactive = $this->member('inactive@test.invalid',status:MemberStatus::Nonaktif);
        $this->actingAs($this->admin)->post(route('bendahara.periode.store'),$this->data(['created_by'=>$inactive->user_id]))
            ->assertRedirect(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026]))->assertSessionHasNoErrors();
        $period = BillingPeriod::sole();
        $this->assertSame($this->admin->id,$period->created_by);
        $this->assertSame(2,$period->bills()->count());
        $this->assertDatabaseHas('bills',['member_id'=>$first->id,'amount'=>150000]);
        $this->assertDatabaseHas('bills',['member_id'=>$second->id,'amount'=>150000]);
        $this->assertDatabaseMissing('bills',['member_id'=>$inactive->id]);
        $this->assertDatabaseCount('payments',0);
        $this->assertSame([$first->id,$second->id],AuditLog::sole()->new_values['member_ids']);
        $this->assertSame('created',AuditLog::sole()->action);
        $new = $this->member('new@test.invalid');
        $this->assertSame(0,$new->bills()->count());
        $this->get(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026]))->assertOk()
            ->assertViewHas('counts',['lunas'=>0,'belum_lunas'=>2,'menunggak'=>0,'total'=>2]);
    }

    public function test_duplicate_period_is_rejected_without_duplicate_bills(): void
    {
        $this->member();
        $this->actingAs($this->admin)->post(route('bendahara.periode.store'),$this->data())->assertSessionHasNoErrors();
        $this->post(route('bendahara.periode.store'),$this->data())->assertSessionHasErrors('month');
        $this->assertDatabaseCount('billing_periods',1);
        $this->assertDatabaseCount('bills',1);
        $this->assertDatabaseCount('audit_logs',1);
    }

    public function test_publishing_requires_valid_positive_amount_and_due_date(): void
    {
        $this->member();
        $this->actingAs($this->admin)->post(route('bendahara.periode.store'),$this->data(['amount'=>0,'due_date'=>'not-date']))
            ->assertSessionHasErrors(['amount','due_date']);
        $this->post(route('bendahara.periode.store'),$this->data(['due_date'=>'2026-12-17']))->assertSessionHasErrors('due_date');
        $this->post(route('bendahara.periode.store'),$this->data(['month'=>1,'year'=>2027,'due_date'=>'2026-12-31']))->assertSessionHasErrors('due_date');
        $this->post(route('bendahara.periode.store'),$this->data(['month'=>11,'due_date'=>'2026-12-20']))->assertSessionHasErrors('month');
        $this->assertDatabaseCount('billing_periods',0);
        $this->assertDatabaseCount('bills',0);
    }

    public function test_publishing_with_no_active_members_creates_nothing(): void
    {
        $this->member(status:MemberStatus::Nonaktif);
        $this->actingAs($this->admin)->post(route('bendahara.periode.store'),$this->data())->assertSessionHasErrors('period');
        $this->assertDatabaseCount('billing_periods',0);
        $this->assertDatabaseCount('bills',0);
        $this->assertDatabaseCount('audit_logs',0);
    }

    public function test_update_unpaid_period_changes_all_amounts_and_keeps_month_year_immutable(): void
    {
        $one = $this->member('one@test.invalid');
        $two = $this->member('two@test.invalid');
        $period = $this->period();
        $this->bill($period,$one);
        $this->bill($period,$two);
        $this->actingAs($this->admin)->put(route('bendahara.periode.update',$period),$this->data([
            'month'=>1,'year'=>2027,'due_date'=>'2026-12-25','amount'=>175000,
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('billing_periods',['id'=>$period->id,'month'=>12,'year'=>2026,'amount'=>175000,'due_date'=>'2026-12-25']);
        $this->assertSame([175000,175000],$period->bills()->orderBy('id')->pluck('amount')->map(fn ($v)=>(int)$v)->all());
        $log = AuditLog::sole();
        $this->assertSame(150000,$log->old_values['amount']);
        $this->assertSame(175000,$log->new_values['amount']);
        $this->assertSame([$one->id,$two->id],$log->old_values['member_ids']);
    }

    public function test_paid_period_rejects_amount_change_and_deletion_but_allows_due_date_update(): void
    {
        $period = $this->period();
        $bill = $this->bill($period,$this->member());
        $this->payment($bill);
        $this->actingAs($this->admin)->put(route('bendahara.periode.update',$period),$this->data(['amount'=>160000]))
            ->assertSessionHasErrors('amount');
        $this->delete(route('bendahara.periode.destroy',$period))->assertSessionHasErrors('period');
        $this->put(route('bendahara.periode.update',$period),$this->data(['due_date'=>'2026-12-28']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('billing_periods',['id'=>$period->id,'amount'=>150000,'due_date'=>'2026-12-28']);
        $this->assertDatabaseHas('bills',['id'=>$bill->id,'amount'=>150000]);
        $this->assertDatabaseCount('payments',1);
    }

    public function test_historical_payment_audit_still_locks_period_after_payment_deleted(): void
    {
        $period = $this->period();
        $bill = $this->bill($period,$this->member());
        DB::transaction(function () use ($period,$bill): void {
            app(AuditLogger::class)->log($this->admin,'deleted','payment',123,['billing_period_id'=>$period->id,'bill_id'=>$bill->id,'reference_code'=>'REF-OLD'],null);
        });
        $this->actingAs($this->admin)->put(route('bendahara.periode.update',$period),$this->data(['amount'=>180000]))->assertSessionHasErrors('amount');
        $this->delete(route('bendahara.periode.destroy',$period))->assertSessionHasErrors('period');
        $this->assertDatabaseCount('billing_periods',1);
        $this->assertDatabaseCount('bills',1);
    }

    public function test_unpaid_period_deletion_retains_member_history_in_audit(): void
    {
        $period = $this->period();
        $member = $this->member();
        $this->bill($period,$member);
        $this->actingAs($this->admin)->delete(route('bendahara.periode.destroy',$period))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('billing_periods',0);
        $this->assertDatabaseCount('bills',0);
        $log = AuditLog::sole();
        $this->assertSame('deleted',$log->action);
        $this->assertSame([$member->id],$log->old_values['member_ids']);
        $this->delete(route('bendahara.anggota.destroy',$member))->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('members',['id'=>$member->id]);
    }

    public function test_status_and_filter_follow_due_date_and_payment_not_manual_field(): void
    {
        $period = $this->period();
        $first = $this->bill($period,$this->member('first@test.invalid','Rina Marlina'));
        $second = $this->bill($period,$this->member('second@test.invalid','Siti Rahma'));
        $this->payment($second);
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00','Asia/Jakarta'));
        $this->actingAs($this->admin)->get(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026,'status'=>'belum_lunas']))
            ->assertOk()->assertSee('Rina Marlina')->assertDontSee('Siti Rahma')->assertViewHas('overdue',0);
        $this->travelTo(Carbon::parse('2026-12-21 12:00:00','Asia/Jakarta'));
        $this->get(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026,'status'=>'menunggak','q'=>'Rina']))
            ->assertOk()->assertSee('Rina Marlina')->assertDontSee('Siti Rahma')->assertViewHas('overdue',150000)
            ->assertViewHas('counts',['lunas'=>1,'belum_lunas'=>0,'menunggak'=>1,'total'=>2]);
        $this->get(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026,'status'=>'lunas']))
            ->assertOk()->assertSee('Siti Rahma')->assertDontSee('Rina Marlina');
        $this->assertSame('menunggak',$first->fresh()->status->value);
    }

    public function test_member_list_and_detail_are_scoped_to_logged_in_member(): void
    {
        $one = $this->member('one@test.invalid');
        $two = $this->member('two@test.invalid');
        $p = $this->period();
        $q = $this->period(11,2026,987654,'2026-11-30');
        $own = $this->bill($p,$one);
        $other = $this->bill($q,$two);
        $this->actingAs($one->user)->get(route('anggota.iuran.index',['tahun'=>2026,'member_id'=>$two->id]))
            ->assertOk()->assertSee('Rp 150.000')->assertDontSee('Rp 987.654')
            ->assertViewHas('bills',fn ($bills)=>$bills->total()===1 && $bills->first()->id===$own->id);
        $this->get(route('anggota.iuran.show',$own))->assertOk()->assertSee('Detail Iuran Saya');
        $this->get(route('anggota.iuran.show',$other))->assertNotFound();
    }

    public function test_member_annual_total_uses_own_paid_bills_for_selected_year(): void
    {
        $member = $this->member();
        $current = $this->bill($this->period(),$member);
        $old = $this->bill($this->period(12,2025,123000,'2025-12-20'),$member);
        $this->payment($current,'REF-CURRENT');
        $this->payment($old,'REF-OLD');
        $this->actingAs($member->user)->get(route('anggota.iuran.index',['tahun'=>2026]))
            ->assertOk()->assertViewHas('annualPaid',150000)->assertViewHas('overdue',0);
        $this->get(route('anggota.iuran.index',['tahun'=>2025]))
            ->assertOk()->assertViewHas('annualPaid',123000)->assertViewHas('paidCount',1);
        $this->get(route('anggota.iuran.show',$current))->assertOk()->assertSee('REF-CURRENT')->assertDontSee('REF-OLD');
    }

    public function test_bendahara_modal_views_render_and_empty_period_is_supported(): void
    {
        $member = $this->member();
        $period = $this->period();
        $bill = $this->bill($period,$member);
        $this->actingAs($this->admin)->get(route('bendahara.tagihan.index',['bulan'=>1,'tahun'=>2027]))
            ->assertOk()->assertSee('Tagihan belum diterbitkan');
        foreach (['create'=>'Buat Tagihan Bulanan','edit'=>'Edit Periode Tagihan','delete'=>'Hapus Periode Tagihan?'] as $modal=>$title) {
            $this->get(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026,'modal'=>$modal]))->assertOk()->assertSee($title);
        }
        $this->get(route('bendahara.tagihan.show',$bill))->assertOk()->assertSee('Detail Tagihan Iuran');
    }
}
