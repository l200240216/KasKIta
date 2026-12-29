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

class QrisRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://api.sandbox.midtrans.com';
    private User $payer;
    private Bill $bill;
    private int $charges = 0;
    private string $firstCharge = 'unauthorized';
    private string $statusReply = 'missing';
    private string $recoveryReply = 'pending';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['qris.enabled'=>true,'qris.server_key'=>'fake-sandbox-recovery-key','qris.merchant_id'=>'MTEST']);
        Http::preventStrayRequests();
        $admin = User::create(['name'=>'Admin','email'=>'recovery-admin@test.invalid','password'=>'test-only','role'=>Role::Bendahara]);
        $this->payer = $this->member('payer');
        $period = BillingPeriod::create(['month'=>now()->month,'year'=>now()->year,'amount'=>150000,
            'due_date'=>now()->endOfMonth()->toDateString(),'created_by'=>$admin->id]);
        $this->bill = Bill::create(['billing_period_id'=>$period->id,'member_id'=>$this->payer->member->id,'amount'=>150000]);
        Http::fake(function (Request $req) {
            if ($req->method() === 'POST' && $req->url() === self::BASE.'/v2/charge') {
                $this->charges++;
                $reply = $this->charges === 1 ? $this->firstCharge : $this->recoveryReply;
                if ($reply === 'unauthorized') {
                    return Http::response([],401);
                }
                if ($reply === 'duplicate') {
                    return Http::response(['status_code'=>'406'],200);
                }
                return Http::response($this->payload($req['transaction_details']['order_id']));
            }
            if ($req->method() === 'GET' && preg_match('#^'.preg_quote(self::BASE,'#').'/v2/([^/]+)/status$#D',$req->url(),$m)) {
                if ($this->statusReply === 'missing') {
                    return Http::response(['status_code'=>'404','status_message'=>"Transaction doesn't exist."],200);
                }
                if ($this->statusReply === 'unauthorized') {
                    return Http::response([],401);
                }
                return Http::response($this->payload(rawurldecode($m[1]),$this->statusReply));
            }
            $this->fail('Unexpected API request');
        });
    }

    private function member(string $name): User
    {
        $user = User::create(['name'=>$name,'email'=>'recovery-'.$name.'@test.invalid','password'=>'test-only','role'=>Role::Anggota]);
        Member::create(['user_id'=>$user->id,'joined_at'=>today()->toDateString(),'status'=>MemberStatus::Aktif]);
        return $user;
    }

    private function payload(string $order, string $status = 'pending'): array
    {
        return [
            'order_id'=>$order,'transaction_id'=>'recovery-'.substr($order,-12),'merchant_id'=>'MTEST',
            'payment_type'=>'qris','currency'=>'IDR','gross_amount'=>'150000.00','fraud_status'=>'accept',
            'transaction_status'=>$status,'status_code'=>$status === 'settlement' ? '200' : '201',
            'settlement_time'=>now('Asia/Jakarta')->subMinute()->format('Y-m-d H:i:s'),
            'actions'=>[['name'=>'generate-qr-code','method'=>'GET','url'=>self::BASE.'/v2/qris/recovery-test/qr-code']],
        ];
    }

    private function start(): PaymentAttempt
    {
        $id = $this->actingAs($this->payer)->postJson(route('anggota.qris.create',$this->bill))
            ->assertOk()->json('id');
        return PaymentAttempt::findOrFail($id);
    }

    private function checkMissing(PaymentAttempt $a): void
    {
        $this->postJson(route('anggota.qris.refresh',$a))->assertOk()
            ->assertJsonPath('status','unknown')->assertJsonPath('review_reason','order_not_found');
    }

    public function test_recovery_uses_original_order_amount_and_slot_after_confirmed_missing(): void
    {
        $a = $this->start();
        $this->assertSame('charge_http_401',$a->review_reason);
        $this->checkMissing($a);
        $this->get(route('anggota.iuran.show',$this->bill))->assertOk()->assertSee('Pulihkan QRIS');
        $this->post(route('anggota.qris.recover',$a),['amount'=>1,'order_id'=>'different'])
            ->assertStatus(303)->assertRedirect(route('anggota.iuran.show',$this->bill));
        $this->assertSame('pending',$a->fresh()->status->value);
        $this->assertDatabaseCount('payment_attempts',1);
        $this->assertDatabaseCount('payments',0);
        $this->assertSame(2,$this->charges);
        $requests = Http::recorded(fn (Request $r)=>$r->method()==='POST');
        $this->assertCount(2,$requests);
        foreach ($requests as [$r,$response]) {
            $this->assertSame($a->order_id,$r['transaction_details']['order_id']);
            $this->assertSame(150000,$r['transaction_details']['gross_amount']);
        }
        $this->statusReply='settlement';
        $this->postJson(route('anggota.qris.refresh',$a))->assertJsonPath('status','settled');
        $this->postJson(route('anggota.qris.refresh',$a))->assertJsonPath('status','settled');
        $this->assertDatabaseCount('payments',1);
        $this->assertSame(150000,app(CashService::class)->balance());
        $this->postJson(route('anggota.qris.recover',$a))->assertJsonPath('status','settled');
        $this->assertSame(2,$this->charges);
    }

    public function test_recover_requires_previous_authenticated_missing_status(): void
    {
        $a = $this->start();
        $this->postJson(route('anggota.qris.recover',$a))->assertJsonPath('review_reason','charge_http_401');
        $this->assertSame(1,$this->charges);
        Http::assertSentCount(1);
    }

    public function test_new_status_pending_prevents_recovery_charge(): void
    {
        $a = $this->start();
        $this->checkMissing($a);
        $this->statusReply='pending';
        $this->postJson(route('anggota.qris.recover',$a))->assertJsonPath('status','pending');
        $this->assertSame(1,$this->charges);
    }

    public function test_failed_second_status_check_does_not_charge(): void
    {
        $a = $this->start();
        $this->checkMissing($a);
        $this->statusReply='unauthorized';
        $this->postJson(route('anggota.qris.recover',$a))->assertJsonPath('review_reason','status_http_401');
        $this->assertSame(1,$this->charges);
        $this->assertDatabaseCount('payments',0);
    }

    public function test_prior_provider_transaction_never_qualifies_as_missing_unacknowledged(): void
    {
        $this->firstCharge='pending';
        $a = $this->start();
        $this->postJson(route('anggota.qris.refresh',$a))->assertJsonPath('review_reason','status_code_404');
        $this->get(route('anggota.iuran.show',$this->bill))->assertOk()->assertDontSee('Pulihkan QRIS');
        $this->postJson(route('anggota.qris.recover',$a))->assertOk();
        $this->assertSame(1,$this->charges);
    }

    public function test_other_member_cannot_recover_attempt(): void
    {
        $a = $this->start();
        $this->checkMissing($a);
        $this->actingAs($this->member('other'))->postJson(route('anggota.qris.recover',$a))->assertForbidden();
        $this->assertSame(1,$this->charges);
    }

    public function test_duplicate_order_response_keeps_reservation_and_no_payment(): void
    {
        $a = $this->start();
        $this->checkMissing($a);
        $this->recoveryReply='duplicate';
        $this->postJson(route('anggota.qris.recover',$a))->assertJsonPath('status','unknown')->assertJsonPath('review_reason','charge_code_406');
        $this->assertDatabaseCount('payment_attempts',1);
        $this->assertDatabaseCount('payments',0);
        $this->assertNotNull($a->fresh()->active_bill_id);
        $this->assertSame(2,$this->charges);
    }

    public function test_fresh_in_flight_charge_is_not_reopened_by_missing_status(): void
    {
        $a = $this->start();
        $a->forceFill(['status'=>'creating','review_reason'=>'recovering_same_order','updated_at'=>now()])->save();
        $this->postJson(route('anggota.qris.refresh',$a))->assertJsonPath('status','creating');
        $this->postJson(route('anggota.qris.recover',$a))->assertJsonPath('status','creating');
        $this->assertSame(1,$this->charges);
        $this->travel(2)->minutes();
        $this->checkMissing($a);
        $this->travelBack();
    }
}
