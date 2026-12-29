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
use Illuminate\Support\Str;
use Tests\TestCase;

class QrisWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-signature-secret-not-server-key';
    private const SERVER = 'test-server-key';
    private const BASE = 'https://api.sandbox.midtrans.com';
    private const URI = '/webhooks/midtrans/qris';
    private PaymentAttempt $attempt;
    private Bill $bill;
    private User $payer;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'qris.enabled'=>true,'qris.webhook_enabled'=>true,'qris.server_key'=>self::SERVER,
            'qris.signature_secret_key'=>self::SECRET,'qris.merchant_id'=>'MTEST',
        ]);
        Http::preventStrayRequests();

        $admin = User::create(['name'=>'Admin','email'=>'webhook-admin@test.invalid','password'=>'test-only','role'=>Role::Bendahara]);
        $this->payer = User::create(['name'=>'Payer','email'=>'webhook-payer@test.invalid','password'=>'test-only','role'=>Role::Anggota]);
        $member = Member::create(['user_id'=>$this->payer->id,'joined_at'=>today()->toDateString(),'status'=>MemberStatus::Aktif]);
        $period = BillingPeriod::create(['month'=>now()->month,'year'=>now()->year,'amount'=>150000,
            'due_date'=>now()->endOfMonth()->toDateString(),'created_by'=>$admin->id]);
        $this->bill = Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->id,'amount'=>150000]);
        $this->attempt = new PaymentAttempt;
        $this->attempt->forceFill([
            'bill_id'=>$this->bill->id,'active_bill_id'=>$this->bill->id,'initiated_by'=>$this->payer->id,
            'order_id'=>'KSK-SBX-'.Str::uuid(),'provider'=>'midtrans','environment'=>'sandbox','amount'=>150000,
            'status'=>'pending','provider_transaction_id'=>'webhook-provider-txn','provider_status'=>'pending',
            'qr_url'=>self::BASE.'/v2/qris/webhook-provider-txn/qr-code',
        ])->save();
    }

    private function notice(array $overrides = [], string $key = self::SECRET): array
    {
        $n = array_replace([
            'order_id'=>$this->attempt->order_id,'gross_amount'=>'150000.00','status_code'=>'200',
            'transaction_status'=>'settlement','payment_type'=>'qris','transaction_id'=>'webhook-provider-txn',
        ],$overrides);
        $n['signature_key'] = hash('sha512',$n['order_id'].$n['status_code'].$n['gross_amount'].$key);
        return $n;
    }

    private function fakeStatus(string $state = 'settlement', array $overrides = []): void
    {
        Http::fake(function (Request $request) use ($state,$overrides) {
            $this->assertSame('GET', $request->method());
            $this->assertSame(self::BASE.'/v2/'.$this->attempt->order_id.'/status', $request->url());
            $this->assertTrue($request->hasHeader('Authorization','Basic '.base64_encode(self::SERVER.':')));
            return Http::response(array_replace([
                'order_id'=>$this->attempt->order_id,'transaction_id'=>'webhook-provider-txn',
                'merchant_id'=>'MTEST','payment_type'=>'qris','currency'=>'IDR','fraud_status'=>'accept',
                'gross_amount'=>'150000.00','transaction_status'=>$state,
                'status_code'=>match ($state) { 'pending'=>'201','expire'=>'202',default=>'200' },
                'settlement_time'=>now('Asia/Jakarta')->subMinute()->format('Y-m-d H:i:s'),
            ],$overrides));
        });
    }

    public function test_signed_webhook_without_login_settles_and_replay_credits_once(): void
    {
        $this->fakeStatus();
        $this->postJson(self::URI,$this->notice())->assertOk()->assertJsonPath('status','received');
        $this->postJson(self::URI,$this->notice())->assertOk();
        $this->assertDatabaseCount('payments',1);
        $this->assertDatabaseHas('payments',['bill_id'=>$this->bill->id,'amount'=>150000,'method'=>'qris']);
        $this->assertDatabaseHas('payment_attempts',['id'=>$this->attempt->id,'status'=>'settled','active_bill_id'=>null]);
        $this->assertDatabaseCount('audit_logs',1);
        $this->assertDatabaseHas('audit_logs',['action'=>'created','auditable_type'=>'payment','user_id'=>null]);
        $this->assertSame(150000,app(CashService::class)->balance());
        $this->assertSame('lunas',$this->bill->fresh()->status->value);
        Http::assertSentCount(2);
    }

    public function test_bad_signature_and_server_key_are_rejected_without_provider_requests(): void
    {
        Http::fake();
        $this->postJson(self::URI,$this->notice([],self::SERVER))->assertUnauthorized();
        $n = $this->notice();
        $n['gross_amount']='1.00'; // Changes signed bytes.
        $this->postJson(self::URI,$n)->assertUnauthorized();
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments',0);
    }

    public function test_disabled_webhook_does_not_disable_manual_status_feature(): void
    {
        Http::fake();
        config(['qris.webhook_enabled'=>false]);
        $this->postJson(self::URI,$this->notice())->assertNotFound();
        $this->assertTrue(app(\App\Services\Qris\MidtransSandboxClient::class)->available());
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments',0);
    }

    public function test_missing_secret_or_merchant_fails_closed(): void
    {
        Http::fake();
        config(['qris.signature_secret_key'=>'']);
        $this->postJson(self::URI,$this->notice())->assertStatus(503);
        config(['qris.signature_secret_key'=>self::SECRET,'qris.merchant_id'=>'']);
        $this->postJson(self::URI,$this->notice())->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_non_sandbox_configuration_fails_closed(): void
    {
        Http::fake();
        config(['qris.environment'=>'production']);
        $this->postJson(self::URI,$this->notice())->assertStatus(503);
        Http::assertNothingSent();
        $this->assertDatabaseCount('payments',0);
    }

    public function test_malformed_payload_or_wrong_method_is_rejected(): void
    {
        Http::fake();
        $this->postJson(self::URI,['order_id'=>$this->attempt->order_id])->assertBadRequest();
        $this->postJson(self::URI,$this->notice(['gross_amount'=>150000]))->assertBadRequest();
        $this->postJson(self::URI,['padding'=>str_repeat('a',17000)])->assertStatus(413);
        $this->getJson(self::URI)->assertStatus(405);
        Http::assertNothingSent();
    }

    public function test_signed_notice_for_unknown_order_is_ignored(): void
    {
        Http::fake();
        $this->postJson(self::URI,$this->notice(['order_id'=>'KSK-SBX-'.Str::uuid()]))
            ->assertOk()->assertJsonPath('status','ignored');
        $this->postJson(self::URI,$this->notice(['order_id'=>'other-project']))
            ->assertOk()->assertJsonPath('status','ignored');
        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_attempts',1);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_notification_status_field_cannot_mark_payment_lunas(): void
    {
        $this->fakeStatus('pending');
        $this->postJson(self::URI,$this->notice(['status_code'=>'201','transaction_status'=>'settlement']))->assertOk();
        $this->assertSame('pending',$this->attempt->fresh()->status->value);
        $this->assertDatabaseCount('payments',0);
        $this->assertSame(0,app(CashService::class)->balance());
    }

    public function test_signed_final_notice_with_status_still_pending_returns_retry(): void
    {
        $this->fakeStatus('pending');
        $this->postJson(self::URI,$this->notice())->assertStatus(503)->assertJsonPath('status','retry_later');
        $this->assertSame('pending',$this->attempt->fresh()->status->value);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_provider_unavailable_or_missing_order_keeps_local_state(): void
    {
        $url = self::BASE.'/v2/'.$this->attempt->order_id.'/status';
        Http::fake([$url=>Http::sequence()->push(['status_code'=>'404'],200)->push([],503)]);
        $this->postJson(self::URI,$this->notice())->assertStatus(503);
        $this->postJson(self::URI,$this->notice())->assertStatus(503);
        $this->assertSame('pending',$this->attempt->fresh()->status->value);
        $this->assertDatabaseCount('payments',0);
        $this->assertNotNull($this->attempt->fresh()->active_bill_id);
    }

    public function test_wrong_authoritative_amount_blocks_settlement(): void
    {
        $this->fakeStatus('settlement',['gross_amount'=>'1.00']);
        $this->postJson(self::URI,$this->notice())->assertOk();
        $this->assertSame('needs_review',$this->attempt->fresh()->status->value);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_wrong_authoritative_merchant_blocks_settlement(): void
    {
        $this->fakeStatus('settlement',['merchant_id'=>'OTHER']);
        $this->postJson(self::URI,$this->notice())->assertOk();
        $this->assertSame('needs_review',$this->attempt->fresh()->status->value);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_verified_expiry_releases_slot_without_credit(): void
    {
        $this->fakeStatus('expire');
        $this->postJson(self::URI,$this->notice(['status_code'=>'202','transaction_status'=>'expire']))->assertOk();
        $this->assertSame('expired',$this->attempt->fresh()->status->value);
        $this->assertNull($this->attempt->fresh()->active_bill_id);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_old_pending_notification_after_settlement_keeps_payment(): void
    {
        $this->fakeStatus();
        $this->postJson(self::URI,$this->notice())->assertOk();
        // Even a delayed event is reconciled against the latest Status API.
        $this->postJson(self::URI,$this->notice(['status_code'=>'201','transaction_status'=>'pending']))->assertOk();
        $this->assertSame('settled',$this->attempt->fresh()->status->value);
        $this->assertDatabaseCount('payments',1);
        $this->assertSame(150000,app(CashService::class)->balance());
    }
}
