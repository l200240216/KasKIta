<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QrisUiTest extends TestCase
{
    use RefreshDatabase;

    private User $payer;
    private Bill $bill;
    private User $admin;
    private const BASE = 'https://api.sandbox.midtrans.com';
    private const QR = self::BASE.'/v2/qris/ui-transaction-123/qr-code';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['qris.enabled'=>true,'qris.server_key'=>'sandbox-test-only','qris.merchant_id'=>'MUI']);
        Http::preventStrayRequests();
        $this->admin = User::create(['name'=>'Bendahara UI','email'=>'qris-ui-admin@test.invalid','password'=>'test-only','role'=>Role::Bendahara]);
        $this->payer = $this->member('payer');
        $period = BillingPeriod::create(['month'=>now()->month,'year'=>now()->year,'amount'=>150000,
            'due_date'=>now()->endOfMonth()->toDateString(),'created_by'=>$this->admin->id]);
        $this->bill = Bill::create(['billing_period_id'=>$period->id,'member_id'=>$this->payer->member->id,'amount'=>150000]);
    }

    private function member(string $name): User
    {
        $user = User::create(['name'=>$name,'email'=>'qris-ui-'.$name.'@test.invalid','password'=>'test-only','role'=>Role::Anggota]);
        Member::create(['user_id'=>$user->id,'joined_at'=>today()->toDateString(),'status'=>MemberStatus::Aktif]);
        return $user;
    }

    private function fakeProvider(string $status = 'settlement', string $qrUrl = self::QR, bool $failCharge = false, string $amount = '150000.00'): void
    {
        Http::fake(function (Request $req) use ($status,$qrUrl,$failCharge,$amount) {
            if ($req->method() === 'POST' && $req->url() === self::BASE.'/v2/charge') {
                if ($failCharge) {
                    return Http::response([],503);
                }
                $order = $req['transaction_details']['order_id'];
                $state = 'pending';
                $gross = '150000.00';
            } elseif ($req->method() === 'GET' && preg_match('#^'.preg_quote(self::BASE,'#').'/v2/([^/]+)/status$#D',$req->url(),$m)) {
                $order = rawurldecode($m[1]);
                $state = $status;
                $gross = $amount;
            } else {
                $this->fail('Unexpected provider request');
            }
            return Http::response([
                'order_id'=>$order,'transaction_id'=>'ui-'.substr($order,-12),'payment_type'=>'qris',
                'merchant_id'=>'MUI','currency'=>'IDR','gross_amount'=>$gross,'fraud_status'=>'accept',
                'transaction_status'=>$state,'status_code'=>match ($state) {'settlement'=>'200','expire'=>'202',default=>'201'},
                'settlement_time'=>now('Asia/Jakarta')->subMinute()->format('Y-m-d H:i:s'),
                'actions'=>[['name'=>'generate-qr-code','method'=>'GET','url'=>$qrUrl]],
            ]);
        });
    }

    private function start(): PaymentAttempt
    {
        $this->actingAs($this->payer)->post(route('anggota.qris.create',$this->bill),['amount'=>1,'status'=>'settlement'])
            ->assertStatus(303)->assertRedirect(route('anggota.iuran.show',$this->bill));
        return PaymentAttempt::where('bill_id',$this->bill->id)->latest('id')->firstOrFail();
    }

    public function test_disabled_feature_has_no_qris_button_or_provider_requests(): void
    {
        Http::fake();
        config(['qris.enabled'=>false]);
        $this->actingAs($this->payer)->get(route('anggota.iuran.index'))
            ->assertOk()->assertDontSee('Bayar QRIS');
        $this->get(route('anggota.iuran.show',$this->bill))->assertOk()->assertDontSee('Bayar dengan QRIS');
        $this->post(route('anggota.qris.create',$this->bill))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_member_can_view_checkout_without_creating_order(): void
    {
        Http::fake();
        $this->actingAs($this->payer)->get(route('anggota.iuran.index'))
            ->assertOk()->assertSee('KasKita Sandbox')->assertSee('Bayar QRIS');
        $this->get(route('anggota.iuran.show',$this->bill))->assertOk()
            ->assertSee('Bayar dengan QRIS')->assertSee(route('anggota.qris.create',$this->bill))->assertSee('Rp 150.000');
        $this->assertDatabaseCount('payment_attempts',0);
        Http::assertNothingSent();
    }

    public function test_browser_checkout_pending_then_verified_settlement_shows_receipt(): void
    {
        $this->fakeProvider();
        $attempt = $this->start();
        $detail = route('anggota.iuran.show',$this->bill);
        $this->get($detail)->assertOk()->assertSee('Menunggu pembayaran')
            ->assertSee(self::QR)->assertSee('Buka Simulator Midtrans')->assertSee('Cek Status Pembayaran');
        $this->get($detail)->assertOk()->assertSee($attempt->order_id);
        $this->assertSame(0,app(CashService::class)->balance());
        Http::assertSentCount(1);
        $this->post(route('anggota.qris.refresh',$attempt))->assertStatus(303)->assertRedirect($detail);
        $this->get($detail)->assertOk()->assertSee('Pembayaran QRIS berhasil')->assertSee('QRIS (Sandbox)')
            ->assertDontSee('Bayar dengan QRIS')->assertDontSee(self::QR);
        $this->assertDatabaseCount('payments',1);
        $this->assertSame(150000,app(CashService::class)->balance());
        $payment = $this->bill->fresh()->payment;
        $this->get(route('anggota.riwayat.show',$payment))->assertOk()
            ->assertSee('Kuitansi simulasi Sandbox')->assertSee('Otomatis (Midtrans Sandbox)');
        Http::assertSentCount(2);
    }

    public function test_provider_failure_shows_same_order_recheck_without_new_charge(): void
    {
        $this->fakeProvider('pending',self::QR,true);
        $a = $this->start();
        $detail = route('anggota.iuran.show',$this->bill);
        $this->get($detail)->assertOk()->assertSee('Status belum dapat dipastikan')
            ->assertSee('Cek Status Pembayaran')->assertDontSee('Bayar dengan QRIS')->assertDontSee('Buat QRIS Baru');
        $this->get($detail)->assertOk()->assertSee($a->order_id);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('payment_attempts',1);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_expired_order_only_allows_new_code_after_verified_closure(): void
    {
        $this->fakeProvider('expire');
        $a = $this->start();
        $detail = route('anggota.iuran.show',$this->bill);
        $this->get($detail)->assertOk()->assertDontSee('Buat QRIS Baru');
        $this->post(route('anggota.qris.refresh',$a))->assertRedirect($detail);
        $this->get($detail)->assertOk()->assertSee('QRIS kedaluwarsa')->assertSee('Buat QRIS Baru')->assertDontSee(self::QR);
        $b = $this->start();
        $this->assertNotSame($a->id,$b->id);
        $this->assertDatabaseCount('payment_attempts',2);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_mismatched_settlement_blocks_qris_retry_in_ui(): void
    {
        $this->fakeProvider('settlement',self::QR,false,'1.00');
        $a = $this->start();
        $this->post(route('anggota.qris.refresh',$a))->assertRedirect(route('anggota.iuran.show',$this->bill));
        $this->get(route('anggota.iuran.show',$this->bill))->assertOk()
            ->assertSee('Perlu diperiksa Bendahara')->assertDontSee('Buat QRIS Baru')->assertDontSee('Bayar dengan QRIS')
            ->assertDontSee(self::QR);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_other_member_cannot_view_qris_order_or_refresh_it(): void
    {
        $this->fakeProvider();
        $attempt = $this->start();
        $this->actingAs($this->member('other'))->get(route('anggota.iuran.show',$this->bill))->assertNotFound();
        $this->get(route('anggota.qris.show',$attempt))->assertForbidden();
        $this->post(route('anggota.qris.refresh',$attempt))->assertForbidden();
        $this->post(route('anggota.qris.create',$this->bill))->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_non_sandbox_image_url_never_displayed(): void
    {
        $unsafe = 'https://example.invalid/v2/qris/unsafe/qr-code';
        $this->fakeProvider('pending',$unsafe);
        $this->start();
        $this->get(route('anggota.iuran.show',$this->bill))->assertOk()
            ->assertDontSee($unsafe)->assertSee('Status belum dapat dipastikan')->assertSee('Cek Status Pembayaran');
    }
}
