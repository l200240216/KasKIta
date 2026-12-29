<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CashService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class QrisIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $payer;
    private Bill $bill;
    private const BASE = 'https://api.sandbox.midtrans.com';

    protected function setUp(): void
    {
        parent::setUp();
        config(['qris.enabled'=>true,'qris.server_key'=>'SB-fake-key-for-tests-only','qris.merchant_id'=>'MTEST']);
        Http::preventStrayRequests();
        $this->admin = User::create(['name'=>'Bendahara Uji','email'=>'admin@test.invalid','password'=>'test-password','role'=>Role::Bendahara]);
        $this->payer = $this->member('payer');
        $period = BillingPeriod::create([
            'month'=>now()->month,'year'=>now()->year,'amount'=>150000,
            'due_date'=>now()->endOfMonth()->toDateString(),'created_by'=>$this->admin->id,
        ]);
        $this->bill = Bill::create(['billing_period_id'=>$period->id,'member_id'=>$this->payer->member->id,'amount'=>150000]);
    }

    private function member(string $name): User
    {
        $user = User::create(['name'=>$name,'email'=>$name.'@test.invalid','password'=>'test-password','role'=>Role::Anggota]);
        Member::create(['user_id'=>$user->id,'joined_at'=>'2026-01-01','status'=>MemberStatus::Aktif]);
        return $user;
    }

    private function payload(string $order, string $status = 'pending', array $overrides = []): array
    {
        return array_replace([
            'order_id'=>$order,'transaction_id'=>'test-txn-'.substr($order,-12),'payment_type'=>'qris',
            'currency'=>'IDR','merchant_id'=>'MTEST','fraud_status'=>'accept','gross_amount'=>'150000.00',
            'transaction_status'=>$status,'status_code'=>$status === 'settlement' ? '200' : ($status === 'expire' ? '202' : '201'),
            'settlement_time'=>now('Asia/Jakarta')->subMinute()->format('Y-m-d H:i:s'),
            'actions'=>[['name'=>'generate-qr-code','method'=>'GET','url'=>self::BASE.'/v2/qris/txn-123/qr-code']],
        ],$overrides);
    }

    private function fakeChargeAndStatus(string $status = 'settlement', array $overrides = []): void
    {
        Http::fake(function (Request $req) use ($status, $overrides) {
            if ($req->method() === 'POST' && $req->url() === self::BASE.'/v2/charge') {
                return Http::response($this->payload($req['transaction_details']['order_id']));
            }
            if ($req->method() === 'GET' && preg_match('#^'.preg_quote(self::BASE,'#').'/v2/([^/]+)/status$#D',$req->url(),$m)) {
                return Http::response($this->payload(rawurldecode($m[1]),$status,$overrides));
            }
            $this->fail('Unexpected HTTP request');
        });
    }

    private function createAttempt(): int
    {
        return (int)$this->actingAs($this->payer)->postJson(route('anggota.qris.create',$this->bill),['amount'=>1,'status'=>'settled'])
            ->assertOk()->assertJsonPath('amount',150000)->json('id');
    }

    public function test_disabled_and_wrong_owner_never_call_provider(): void
    {
        Http::fake();
        config(['qris.enabled'=>false]);
        $this->actingAs($this->payer)->postJson(route('anggota.qris.create',$this->bill))->assertNotFound();
        config(['qris.enabled'=>true]);
        $this->actingAs($this->member('other'))->postJson(route('anggota.qris.create',$this->bill))->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('anggota.qris.create',$this->bill))->assertForbidden();
        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_attempts',0);
    }

    public function test_pending_reuses_order_ignores_client_amount_and_does_not_add_cash(): void
    {
        $this->fakeChargeAndStatus();
        $id = $this->createAttempt();
        $this->assertSame($id,$this->createAttempt());
        $this->getJson(route('anggota.qris.show',$id))->assertOk()->assertJsonPath('status','pending');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $req)=>$req->url() === self::BASE.'/v2/charge'
            && $req['transaction_details']['gross_amount'] === 150000 && $req['payment_type'] === 'qris');
        $this->assertDatabaseCount('payments',0);
        $this->assertSame(0,app(CashService::class)->balance());
    }

    public function test_verified_settlement_is_idempotent_and_credits_cash_exactly_once(): void
    {
        $this->fakeChargeAndStatus();
        $id = $this->createAttempt();
        $this->postJson(route('anggota.qris.refresh',$id))->assertOk()->assertJsonPath('status','settled');
        $this->postJson(route('anggota.qris.refresh',$id))->assertOk()->assertJsonPath('status','settled');
        $this->assertDatabaseCount('payments',1);
        $this->assertDatabaseHas('payments',['bill_id'=>$this->bill->id,'amount'=>150000,'method'=>'qris']);
        $this->assertDatabaseHas('payment_attempts',['id'=>$id,'active_bill_id'=>null,'status'=>'settled']);
        $this->assertDatabaseHas('audit_logs',['auditable_type'=>'payment','action'=>'created','user_id'=>null]);
        $this->assertSame(150000,app(CashService::class)->balance());
        $this->assertSame('lunas',$this->bill->fresh()->status->value);
        $this->postJson(route('anggota.qris.create',$this->bill))->assertUnprocessable();
    }

    public function test_other_member_cannot_read_or_refresh_attempt(): void
    {
        $this->fakeChargeAndStatus();
        $id = $this->createAttempt();
        $this->actingAs($this->member('other'))->getJson(route('anggota.qris.show',$id))->assertForbidden();
        $this->postJson(route('anggota.qris.refresh',$id))->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_wrong_amount_enters_review_without_crediting_cash(): void
    {
        $this->fakeChargeAndStatus('settlement',['gross_amount'=>'1.00']);
        $id = $this->createAttempt();
        $this->postJson(route('anggota.qris.refresh',$id))->assertOk()->assertJsonPath('status','needs_review');
        $this->postJson(route('anggota.qris.create',$this->bill))->assertUnprocessable();
        $this->assertDatabaseCount('payments',0);
        $this->assertSame(0,app(CashService::class)->balance());
    }

    public function test_provider_error_preserves_slot_and_allows_same_order_reconciliation(): void
    {
        Http::fake(function (Request $req) {
            if ($req->method() === 'POST') {
                return Http::response([],503);
            }
            $order = basename(dirname($req->url()));
            return Http::response($this->payload($order,'settlement'));
        });
        $id = $this->createAttempt();
        $this->getJson(route('anggota.qris.show',$id))->assertJsonPath('status','unknown');
        $this->assertSame($id,$this->createAttempt());
        Http::assertSentCount(1);
        $this->postJson(route('anggota.qris.refresh',$id))->assertOk()->assertJsonPath('status','settled');
        $this->assertDatabaseCount('payments',1);
    }

    public function test_confirmed_expiry_releases_slot_but_preserves_attempt_history(): void
    {
        $this->fakeChargeAndStatus('expire');
        $id = $this->createAttempt();
        $this->postJson(route('anggota.qris.refresh',$id))->assertOk()->assertJsonPath('status','expired');
        $this->assertNotSame($id,$this->createAttempt());
        $this->assertDatabaseCount('payment_attempts',2);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_manual_payment_is_blocked_while_attempt_is_pending(): void
    {
        $this->fakeChargeAndStatus();
        $this->createAttempt();
        $this->expectException(ValidationException::class);
        app(PaymentService::class)->record($this->admin,[
            'bill_id'=>$this->bill->id,'paid_at'=>today()->toDateString(),'method'=>'tunai',
        ]);
    }

    public function test_manual_service_cannot_forge_qris_payment(): void
    {
        $this->expectException(ValidationException::class);
        app(PaymentService::class)->record($this->admin,[
            'bill_id'=>$this->bill->id,'paid_at'=>today()->toDateString(),'method'=>'qris',
        ]);
    }

    public function test_settled_qris_payment_cannot_be_deleted_manually(): void
    {
        $this->fakeChargeAndStatus();
        $id = $this->createAttempt();
        $this->postJson(route('anggota.qris.refresh',$id))->assertOk()->assertJsonPath('status','settled');
        $this->expectException(ValidationException::class);
        app(PaymentService::class)->destroy($this->admin,Payment::firstOrFail());
    }

    public function test_period_with_attempt_cannot_be_deleted(): void
    {
        $this->fakeChargeAndStatus();
        $this->createAttempt();
        $this->expectException(ValidationException::class);
        app(BillingService::class)->destroy($this->admin,$this->bill->billingPeriod);
    }
}
