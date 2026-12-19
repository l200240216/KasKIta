<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Member $siti;
    private Member $ahmad;
    private BillingPeriod $dec;
    private BillingPeriod $nov;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-19 12:00:00','Asia/Jakarta'));
        Storage::fake('local');
        $this->admin=User::create(['name'=>'Bendahara Uji','email'=>'admin@test.invalid','password'=>'testing-only','role'=>Role::Bendahara]);
        $this->siti=$this->member('Siti Uji','siti@test.invalid');
        $this->ahmad=$this->member('Ahmad Uji','ahmad@test.invalid');
        $this->dec=$this->period(12,'2026-12-20');
        $this->nov=$this->period(11,'2026-11-20');
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function member(string $name,string $email,MemberStatus $status=MemberStatus::Aktif): Member
    {
        $user=User::create(['name'=>$name,'email'=>$email,'password'=>'testing-only','role'=>Role::Anggota]);
        return Member::create(['user_id'=>$user->id,'joined_at'=>'2026-01-01','status'=>$status]);
    }

    private function period(int $month,string $due): BillingPeriod
    {
        return BillingPeriod::create(['month'=>$month,'year'=>2026,'amount'=>150000,'due_date'=>$due,'created_by'=>$this->admin->id]);
    }

    private function bill(Member $member,BillingPeriod $period): Bill
    {
        return Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->id,'amount'=>$period->amount]);
    }

    private function pay(Bill $bill,string $date): Payment
    {
        return Payment::create(['bill_id'=>$bill->id,'amount'=>$bill->amount,'paid_at'=>$date,'method'=>PaymentMethod::Tunai,'reference_code'=>'REF-DASH-'.$bill->id,'recorded_by'=>$this->admin->id]);
    }

    private function expense(string $title,string $date,int $amount=25000,bool $hasNote=true): Expense
    {
        $path='receipts/'.uniqid('dash-').'.png';
        if ($hasNote) {
            Storage::disk('local')->put($path,file_get_contents(database_path('seeders/fixtures/nota-demo-1.png')));
        }
        return Expense::create(['spent_at'=>$date,'category'=>'konsumsi','description'=>$title,'amount'=>$amount,'receipt_path'=>$path,'receipt_original_name'=>'nota.png','recorded_by'=>$this->admin->id]);
    }

    public function test_treasurer_dashboard_empty_state_and_quick_actions(): void
    {
        $response=$this->actingAs($this->admin)->get(route('bendahara.dashboard'));
        $response->assertOk()->assertViewHas('balance',0)->assertViewHas('unpaidCount',0)
            ->assertViewHas('counts',['lunas'=>0,'belum_lunas'=>0,'menunggak'=>0,'total'=>0])
            ->assertSee('Belum ada tagihan periode ini')->assertSee('Belum ada transaksi')
            ->assertSee(route('bendahara.pembayaran.index',['bulan'=>12,'tahun'=>2026,'modal'=>'create']))
            ->assertSee(route('bendahara.pengeluaran.index',['bulan'=>12,'tahun'=>2026,'modal'=>'create']));
    }

    public function test_filter_affects_transactions_and_counts_but_not_current_balance_or_debt(): void
    {
        $this->pay($this->bill($this->siti,$this->nov),'2026-11-15');
        $this->bill($this->ahmad,$this->nov);
        $this->pay($this->bill($this->siti,$this->dec),'2026-12-10');
        $this->bill($this->ahmad,$this->dec);
        $this->expense('Listrik November','2026-11-20',20000);
        $this->expense('Rapat Desember','2026-12-18',30000);

        $this->actingAs($this->admin);
        $this->get(route('bendahara.dashboard',['periode'=>'2026-11']))
            ->assertOk()->assertViewHas('income',150000)->assertViewHas('expense',20000)
            ->assertViewHas('balance',250000)->assertViewHas('overdueTotal',150000)->assertViewHas('unpaidTotal',300000)
            ->assertViewHas('unpaidCount',2)->assertViewHas('counts',['lunas'=>1,'belum_lunas'=>0,'menunggak'=>1,'total'=>2])
            ->assertSee('Listrik November')->assertDontSee('Rapat Desember');
        $this->get(route('bendahara.dashboard',['periode'=>'2026-12']))
            ->assertOk()->assertViewHas('expense',30000)->assertViewHas('balance',250000)->assertViewHas('overdueTotal',150000)
            ->assertViewHas('counts',['lunas'=>1,'belum_lunas'=>1,'menunggak'=>0,'total'=>2])->assertSee('Rapat Desember');
    }

    public function test_late_payment_counts_in_payment_month_not_bill_month(): void
    {
        $bill=$this->bill($this->siti,$this->nov);
        $payment=$this->pay($bill,'2026-12-18');
        $this->actingAs($this->admin)->get(route('bendahara.dashboard',['periode'=>'2026-11']))
            ->assertOk()->assertViewHas('income',0)->assertViewHas('balance',150000)
            ->assertViewHas('counts',['lunas'=>1,'belum_lunas'=>0,'menunggak'=>0,'total'=>1]);
        $this->get(route('bendahara.dashboard',['periode'=>'2026-12']))
            ->assertOk()->assertViewHas('income',150000)->assertSee(route('bendahara.pembayaran.show',['payment'=>$payment->id,'modal'=>'receipt']));
    }

    public function test_due_date_transition_and_payment_mutation_are_reflected(): void
    {
        $bill=$this->bill($this->siti,$this->dec);
        $this->actingAs($this->admin)->get(route('bendahara.dashboard'))->assertViewHas('overdueTotal',0)->assertViewHas('unpaidTotal',150000);
        $this->travelTo(Carbon::parse('2026-12-21 10:00:00','Asia/Jakarta'));
        $this->get(route('bendahara.dashboard'))->assertViewHas('overdueTotal',150000)->assertViewHas('counts',['lunas'=>0,'belum_lunas'=>0,'menunggak'=>1,'total'=>1]);
        $this->post(route('bendahara.pembayaran.store'),['bill_id'=>$bill->id,'paid_at'=>'2026-12-21','method'=>'tunai'])->assertSessionHasNoErrors();
        $this->get(route('bendahara.dashboard'))->assertViewHas('unpaidCount',0)->assertViewHas('overdueTotal',0)->assertViewHas('balance',150000);
        $this->delete(route('bendahara.pembayaran.destroy',Payment::sole()))->assertSessionHasNoErrors();
        $this->get(route('bendahara.dashboard'))->assertViewHas('unpaidCount',1)->assertViewHas('overdueTotal',150000)->assertViewHas('balance',0);
    }

    public function test_expense_record_and_delete_are_reflected_without_recalculating_stored_balance(): void
    {
        $this->pay($this->bill($this->siti,$this->dec),'2026-12-16');
        $path=tempnam(sys_get_temp_dir(),'kasdash');
        try {
            file_put_contents($path,file_get_contents(database_path('seeders/fixtures/nota-demo-1.png')));
            $file=new UploadedFile($path,'nota.png',null,null,true);
            $this->actingAs($this->admin)->post(route('bendahara.pengeluaran.store'),[
                'spent_at'=>'2026-12-19','category'=>'konsumsi','description'=>'Transaksi uji dashboard','amount'=>50000,'receipt'=>$file,
            ])->assertSessionHasNoErrors();
            $expense=Expense::sole();
            $this->get(route('bendahara.dashboard'))->assertOk()->assertViewHas('balance',100000)->assertViewHas('expense',50000)
                ->assertSee(route('bendahara.pengeluaran.show',['expense'=>$expense->id,'modal'=>'receipt']));
            $this->delete(route('bendahara.pengeluaran.destroy',$expense))->assertSessionHasNoErrors();
            $this->get(route('bendahara.dashboard'))->assertViewHas('balance',150000)->assertViewHas('expense',0)->assertDontSee('Transaksi uji dashboard');
        } finally {
            @unlink($path);
        }
    }

    public function test_unpaid_badge_and_list_include_old_bills_not_only_selected_period(): void
    {
        $old=$this->bill($this->ahmad,$this->nov);
        $current=$this->bill($this->siti,$this->dec);
        $this->member('Nonaktif Uji','inactive@test.invalid',MemberStatus::Nonaktif);
        $this->actingAs($this->admin)->get(route('bendahara.dashboard'))
            ->assertOk()->assertViewHas('activeMembers',2)->assertViewHas('unpaidCount',2)
            ->assertViewHas('unpaid',fn ($rows)=>$rows->pluck('id')->all()===[$old->id,$current->id])
            ->assertSee('2 tagihan belum lunas semua periode')->assertSee(route('bendahara.tagihan.show',$old))
            ->assertSee(route('bendahara.tagihan.index',['bulan'=>12,'tahun'=>2026,'status'=>'menunggak']));
    }

    public function test_member_dashboard_only_exposes_own_bill_and_payments_and_group_expenses(): void
    {
        $mine=$this->bill($this->siti,$this->dec);
        $other=$this->bill($this->ahmad,$this->dec);
        $ownPayment=$this->pay($mine,'2026-12-17');
        $otherPayment=$this->pay($other,'2026-12-18');
        $expense=$this->expense('Rapat umum','2026-12-18');
        $this->actingAs($this->siti->user)->get(route('anggota.dashboard',['member_id'=>$this->ahmad->id]))
            ->assertOk()->assertViewHas('bill',fn ($bill)=>$bill->id===$mine->id)
            ->assertViewHas('history',fn ($history)=>$history->pluck('id')->all()===[$ownPayment->id])
            ->assertViewHas('balance',275000)->assertViewHas('personalOverdue',0)
            ->assertSee(route('anggota.riwayat.show',$ownPayment))->assertDontSee(route('anggota.riwayat.show',$otherPayment))
            ->assertSee(route('anggota.pengeluaran.show',$expense))->assertDontSee('Catat Pengeluaran');
    }

    public function test_member_without_current_bill_has_empty_state_and_private_overdue(): void
    {
        $this->bill($this->siti,$this->nov);
        $this->bill($this->ahmad,$this->nov);
        $this->actingAs($this->siti->user)->get(route('anggota.dashboard'))
            ->assertOk()->assertViewHas('bill',null)->assertViewHas('personalOverdue',150000)
            ->assertSee('Belum diterbitkan')->assertSee('Belum ada pembayaran iuran Anda')->assertSee('Belum ada pengeluaran.');
    }

    public function test_dashboard_marks_missing_receipt_instead_of_claiming_attachment(): void
    {
        $expense=$this->expense('Nota hilang','2026-12-19',10000,false);
        $this->actingAs($this->admin)->get(route('bendahara.dashboard'))
            ->assertOk()->assertSee('Pengeluaran • Nota tidak tersedia')->assertDontSee('Pengeluaran • Nota Terlampir');
        $this->actingAs($this->siti->user)->get(route('anggota.dashboard'))
            ->assertOk()->assertSee('Nota tidak tersedia')->assertSee(route('anggota.pengeluaran.show',$expense));
    }

    public function test_invalid_period_is_rejected_without_querying_invalid_dates(): void
    {
        $this->actingAs($this->admin);
        foreach (['2026-13','1999-01','2101-01','December'] as $invalid) {
            $this->from(route('bendahara.dashboard'))->get(route('bendahara.dashboard',['periode'=>$invalid]))
                ->assertRedirect(route('bendahara.dashboard'))->assertSessionHasErrors('periode');
        }
    }
}
