<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::create(['name'=>'Bendahara Uji','email'=>'admin@test.invalid','password'=>'testing-only','role'=>Role::Bendahara]);
    }

    private function member(string $email = 'member@test.invalid', MemberStatus $status = MemberStatus::Aktif): User
    {
        $user = User::create(['name'=>'Anggota Uji','email'=>$email,'password'=>'testing-only','role'=>Role::Anggota]);
        Member::create(['user_id'=>$user->id,'joined_at'=>today()->toDateString(),'status'=>$status]);
        return $user;
    }

    private function credentials(User $user, string $password = 'testing-only'): array
    {
        return ['email'=>$user->email,'password'=>$password];
    }

    public function test_public_landing_login_without_registration(): void
    {
        $this->get('/')->assertOk()->assertSee('Masuk ke KasKita');
        $this->get('/login')->assertOk()->assertSee('Masuk ke Akun Anda')->assertDontSee('Simulasi Prototype');
        $this->get('/register')->assertNotFound();
    }

    public function test_guest_cannot_access_private_routes(): void
    {
        foreach (['/dashboard', '/bendahara/dashboard', '/anggota/dashboard'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
        $this->post('/logout')->assertRedirect(route('login'));
        $this->get('/logout')->assertStatus(405);
    }

    public function test_bendahara_authenticates_and_redirects_to_own_dashboard(): void
    {
        $user = $this->admin();
        $this->assertTrue(Hash::check('testing-only', $user->password));
        $this->withSession(['url.intended'=>route('anggota.dashboard')]);
        $this->post('/login', $this->credentials($user))->assertRedirect(route('bendahara.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect(route('bendahara.dashboard'));
        $this->get('/bendahara/dashboard')->assertOk()->assertSee('Saldo Kas')->assertHeader('Cache-Control');
        $this->get('/anggota/dashboard')->assertForbidden();
    }

    public function test_active_member_authenticates_with_normalized_email(): void
    {
        $user = $this->member();
        $this->post('/login', ['email'=>'  MEMBER@TEST.INVALID  ', 'password'=>'testing-only'])
            ->assertRedirect(route('anggota.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect(route('anggota.dashboard'));
        $this->get('/anggota/dashboard')->assertOk()->assertSee('Riwayat Pembayaran Saya');
        $this->get('/bendahara/dashboard')->assertForbidden();
    }

    public function test_invalid_password_does_not_authenticate(): void
    {
        $user = $this->admin();
        $this->from('/login')->post('/login', $this->credentials($user, 'wrong-password'))
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull(session()->getOldInput('password'));
    }

    public function test_inactive_and_orphan_member_cannot_login(): void
    {
        $inactive = $this->member('inactive@test.invalid', MemberStatus::Nonaktif);
        $orphan = User::create(['name'=>'Tanpa Member','email'=>'orphan@test.invalid','password'=>'testing-only','role'=>Role::Anggota]);
        foreach ([$inactive, $orphan] as $user) {
            $this->from('/login')->post('/login', $this->credentials($user))
                ->assertRedirect('/login')->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }

    public function test_deactivated_member_is_logged_out_on_next_private_request(): void
    {
        $user = $this->member();
        $this->actingAs($user)->get('/anggota/dashboard')->assertOk();
        $user->member()->update(['status'=>MemberStatus::Nonaktif->value]);
        $this->get('/anggota/dashboard')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_rate_limiter_blocks_sixth_attempt_for_same_email_and_ip(): void
    {
        $user = $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', $this->credentials($user, 'wrong'))->assertSessionHasErrors('email');
        }
        $this->from('/login')->post('/login', $this->credentials($user))->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_logout_invalidates_authenticated_session(): void
    {
        $user = $this->member();
        $this->actingAs($user)->withSession(['test-marker'=>'private'])->post('/logout')
            ->assertRedirect(route('login'))->assertSessionMissing('test-marker');
        $this->assertGuest();
        $this->get('/anggota/dashboard')->assertRedirect(route('login'));
    }

    public function test_member_dashboard_scopes_private_history_to_current_member(): void
    {
        $admin = $this->admin();
        $first = $this->member('first@test.invalid');
        $second = $this->member('second@test.invalid');
        $period = BillingPeriod::create(['month'=>now()->month,'year'=>now()->year,'amount'=>987654,'due_date'=>now()->endOfMonth()->toDateString(),'created_by'=>$admin->id]);
        foreach ([[$first, 150000], [$second, 987654]] as [$user, $amount]) {
            $bill = Bill::create(['billing_period_id'=>$period->id,'member_id'=>$user->member()->firstOrFail()->id,'amount'=>$amount]);
            Payment::create(['bill_id'=>$bill->id,'amount'=>$amount,'paid_at'=>today()->toDateString(),'method'=>PaymentMethod::Tunai,'reference_code'=>'REF-TEST-'.$user->id,'recorded_by'=>$admin->id]);
        }
        $this->actingAs($first)->get('/anggota/dashboard?member_id='.$second->member()->firstOrFail()->id)
            ->assertOk()->assertSee('Rp 150.000')->assertDontSee('Rp 987.654');
    }

    public function test_dashboard_reads_real_period_and_transaction_values(): void
    {
        $admin = $this->admin();
        $member = $this->member();
        $prior = now()->startOfMonth()->subMonth();
        $period = BillingPeriod::create(['month'=>$prior->month,'year'=>$prior->year,'amount'=>150000,'due_date'=>$prior->copy()->endOfMonth()->toDateString(),'created_by'=>$admin->id]);
        $bill = Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->member()->firstOrFail()->id,'amount'=>150000]);
        Payment::create(['bill_id'=>$bill->id,'amount'=>150000,'paid_at'=>$prior->toDateString(),'method'=>PaymentMethod::Tunai,'reference_code'=>'REF-REAL-TEST','recorded_by'=>$admin->id]);
        $this->actingAs($admin)->get('/bendahara/dashboard?periode='.$prior->format('Y-m'))
            ->assertOk()->assertViewHas('income', 150000)->assertViewHas('balance', 150000)->assertViewHas('counts', ['lunas'=>1,'belum_lunas'=>0,'menunggak'=>0,'total'=>1]);
    }
}
