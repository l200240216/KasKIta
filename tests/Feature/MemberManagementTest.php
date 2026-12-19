<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::create([
            'name'=>'Bendahara Uji', 'email'=>'treasurer@test.invalid',
            'password'=>'testing-only', 'role'=>Role::Bendahara,
        ]);
    }

    private function data(array $overrides = []): array
    {
        return array_replace([
            'name'=>'Rina Marlina', 'email'=>'rina@test.invalid', 'phone'=>'0812-3456-7890',
            'password'=>'test-pass-123', 'password_confirmation'=>'test-pass-123',
        ], $overrides);
    }

    private function member(string $email = 'member@test.invalid', string $name = 'Anggota Uji', MemberStatus $status = MemberStatus::Aktif): Member
    {
        $user = User::create([
            'name'=>$name, 'email'=>$email, 'password'=>'testing-only', 'role'=>Role::Anggota,
        ]);
        return Member::create([
            'user_id'=>$user->id, 'phone'=>'081234567890',
            'joined_at'=>today()->toDateString(), 'status'=>$status,
        ]);
    }

    private function bill(Member $member): Bill
    {
        $period = BillingPeriod::create([
            'month'=>now()->month, 'year'=>now()->year, 'amount'=>150000,
            'due_date'=>now()->endOfMonth()->toDateString(), 'created_by'=>$this->admin->id,
        ]);
        return Bill::create(['billing_period_id'=>$period->id, 'member_id'=>$member->id, 'amount'=>150000]);
    }

    public function test_member_index_and_all_modal_views_render(): void
    {
        $member = $this->member();
        $this->actingAs($this->admin)->get(route('bendahara.anggota.index'))
            ->assertOk()->assertSee('Data Anggota')->assertSee($member->user->email);
        $this->get(route('bendahara.anggota.index',['modal'=>'add']))->assertOk()->assertSee('Tambah Anggota Baru');
        foreach (['detail'=>'Detail Anggota','edit'=>'Edit Data Anggota','status'=>'Nonaktifkan Anggota?','delete'=>'Hapus Data Anggota?'] as $modal => $title) {
            $this->get(route('bendahara.anggota.show',['member'=>$member,'modal'=>$modal]))->assertOk()->assertSee($title);
        }
    }

    public function test_guest_and_member_cannot_access_admin_member_routes(): void
    {
        $member = $this->member();
        $this->get(route('bendahara.anggota.index'))->assertRedirect(route('login'));
        $this->actingAs($member->user);
        $this->get(route('bendahara.anggota.index'))->assertForbidden();
        $this->get(route('bendahara.anggota.show',$member))->assertForbidden();
        $this->post(route('bendahara.anggota.store'),$this->data())->assertForbidden();
        $this->put(route('bendahara.anggota.update',$member),$this->data())->assertForbidden();
        $this->patch(route('bendahara.anggota.status',$member),['status'=>'nonaktif'])->assertForbidden();
        $this->delete(route('bendahara.anggota.destroy',$member))->assertForbidden();
        $this->assertDatabaseHas('members',['id'=>$member->id,'status'=>'aktif']);
    }

    public function test_create_member_creates_hashed_active_account_and_audit_not_bill(): void
    {
        $this->actingAs($this->admin)->post(route('bendahara.anggota.store'),$this->data([
            'email'=>'  RINA@TEST.INVALID  ', 'role'=>'bendahara','status'=>'nonaktif',
        ]))->assertRedirect(route('bendahara.anggota.index'))->assertSessionHasNoErrors();

        $user = User::where('email','rina@test.invalid')->firstOrFail();
        $this->assertSame(Role::Anggota,$user->role);
        $this->assertTrue(Hash::check('test-pass-123',$user->password));
        $this->assertNotSame('test-pass-123',$user->password);
        $member = $user->member()->firstOrFail();
        $this->assertSame(MemberStatus::Aktif,$member->status);
        $this->assertSame(today()->toDateString(),$member->joined_at->toDateString());
        $this->assertSame(0,$member->bills()->count());
        $log = AuditLog::where('auditable_type','member')->where('auditable_id',$member->id)->firstOrFail();
        $this->assertSame('created',$log->action);
        $this->assertSame($this->admin->id,$log->user_id);
        $this->assertArrayNotHasKey('password',$log->new_values);
        $this->assertStringNotContainsString('test-pass-123',json_encode($log->new_values));
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.store'),['email'=>$user->email,'password'=>'test-pass-123'])
            ->assertRedirect(route('anggota.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_create_rejects_duplicate_email_and_password_mismatch_without_partial_account(): void
    {
        $this->actingAs($this->admin)->post(route('bendahara.anggota.store'),$this->data([
            'email'=>strtoupper($this->admin->email), 'password_confirmation'=>'different',
        ]))->assertRedirect(route('bendahara.anggota.index',['modal'=>'add']))
            ->assertSessionHasErrors(['email','password']);
        $this->assertDatabaseCount('users',1);
        $this->assertDatabaseCount('members',0);
        $this->assertDatabaseCount('audit_logs',0);
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
    }

    public function test_search_and_status_filter_preserve_unfiltered_summary_and_pagination(): void
    {
        $target = $this->member('rina@test.invalid','Rina Marlina',MemberStatus::Nonaktif);
        $this->member('other@test.invalid','Rina Lain');
        for ($i=1;$i<=5;$i++) {
            $this->member('test'.$i.'@test.invalid','Anggota '.$i);
        }
        $this->actingAs($this->admin)->get(route('bendahara.anggota.index',['q'=>'rina','status'=>'nonaktif']))
            ->assertOk()->assertViewHas('total',7)->assertViewHas('active',6)->assertViewHas('inactive',1)
            ->assertViewHas('members',fn ($paginator) => $paginator->total() === 1 && $paginator->first()->id === $target->id)
            ->assertSee('Rina Marlina')->assertDontSee('Rina Lain');
        $this->get(route('bendahara.anggota.index'))->assertOk()
            ->assertViewHas('members',fn ($paginator) => $paginator->count() === 5 && $paginator->total() === 7);
    }

    public function test_update_edits_profile_without_changing_role_password_or_history(): void
    {
        $member = $this->member();
        $bill = $this->bill($member);
        $oldPassword = $member->user->password;
        $oldJoin = $member->joined_at->toDateString();
        $this->actingAs($this->admin)->put(route('bendahara.anggota.update',$member),[
            'name'=>'Nama Baru','email'=>'baru@test.invalid','phone'=>'0811111111',
            'password'=>'do-not-change','role'=>'bendahara','status'=>'nonaktif','joined_at'=>'2000-01-01',
        ])->assertRedirect(route('bendahara.anggota.index'))->assertSessionHasNoErrors();
        $fresh = $member->fresh('user');
        $this->assertSame('Nama Baru',$fresh->user->name);
        $this->assertSame('baru@test.invalid',$fresh->user->email);
        $this->assertSame('0811111111',$fresh->phone);
        $this->assertSame($oldPassword,$fresh->user->password);
        $this->assertSame(Role::Anggota,$fresh->user->role);
        $this->assertSame(MemberStatus::Aktif,$fresh->status);
        $this->assertSame($oldJoin,$fresh->joined_at->toDateString());
        $this->assertDatabaseHas('bills',['id'=>$bill->id,'member_id'=>$member->id,'amount'=>150000]);
        $log = AuditLog::where('auditable_type','member')->where('auditable_id',$member->id)->firstOrFail();
        $this->assertSame('updated',$log->action);
        $this->assertSame('Nama Baru',$log->new_values['name']);
        $this->assertSame('Anggota Uji',$log->old_values['name']);
    }

    public function test_update_accepts_own_email_but_rejects_other_account_email(): void
    {
        $member = $this->member();
        $this->actingAs($this->admin)->put(route('bendahara.anggota.update',$member),[
            'name'=>'Nama Baru','email'=>$member->user->email,'phone'=>null,
        ])->assertSessionHasNoErrors();
        $this->put(route('bendahara.anggota.update',$member),[
            'name'=>'Tidak Disimpan','email'=>$this->admin->email,
        ])->assertSessionHasErrors('email')->assertRedirect(route('bendahara.anggota.show',['member'=>$member,'modal'=>'edit']));
        $this->assertSame('Nama Baru',$member->user->fresh()->name);
    }

    public function test_deactivation_preserves_existing_bills_and_denies_active_session(): void
    {
        $member = $this->member();
        $bill = $this->bill($member);
        $this->actingAs($this->admin)->patch(route('bendahara.anggota.status',$member),['status'=>'nonaktif'])
            ->assertRedirect(route('bendahara.anggota.index'));
        $this->assertSame(MemberStatus::Nonaktif,$member->fresh()->status);
        $this->assertDatabaseHas('bills',['id'=>$bill->id]);
        $this->assertDatabaseHas('audit_logs',['auditable_type'=>'member','auditable_id'=>$member->id,'action'=>'updated']);
        $this->actingAs($member->user)->get(route('anggota.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post(route('login.store'),['email'=>$member->user->email,'password'=>'testing-only'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_reactivation_allows_member_to_login_again(): void
    {
        $member = $this->member(status:MemberStatus::Nonaktif);
        $this->actingAs($this->admin)->patch(route('bendahara.anggota.status',$member),['status'=>'aktif'])
            ->assertRedirect(route('bendahara.anggota.index'));
        $this->assertSame(MemberStatus::Aktif,$member->fresh()->status);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.store'),['email'=>$member->user->email,'password'=>'testing-only'])
            ->assertRedirect(route('anggota.dashboard'));
        $this->assertAuthenticatedAs($member->user);
    }

    public function test_delete_unused_member_removes_profile_and_account_but_keeps_audit(): void
    {
        $member = $this->member();
        $userId = $member->user_id;
        $this->actingAs($this->admin)->delete(route('bendahara.anggota.destroy',$member))
            ->assertRedirect(route('bendahara.anggota.index'));
        $this->assertDatabaseMissing('members',['id'=>$member->id]);
        $this->assertDatabaseMissing('users',['id'=>$userId]);
        $this->assertDatabaseHas('audit_logs',['auditable_type'=>'member','auditable_id'=>$member->id,'action'=>'deleted','user_id'=>$this->admin->id]);
    }

    public function test_delete_with_current_bill_is_rejected_even_if_member_inactive(): void
    {
        $member = $this->member(status:MemberStatus::Nonaktif);
        $bill = $this->bill($member);
        $this->actingAs($this->admin)->delete(route('bendahara.anggota.destroy',$member))
            ->assertRedirect(route('bendahara.anggota.show',['member'=>$member,'modal'=>'delete']))
            ->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('members',['id'=>$member->id]);
        $this->assertDatabaseHas('users',['id'=>$member->user_id]);
        $this->assertDatabaseHas('bills',['id'=>$bill->id]);
        $this->assertDatabaseCount('audit_logs',0);
    }

    public function test_delete_with_historical_period_audit_is_rejected(): void
    {
        $member = $this->member();
        DB::transaction(function () use ($member): void {
            app(AuditLogger::class)->log($this->admin,'deleted','billing_period',123,['member_ids'=>[(int) $member->id]],null);
        });
        $this->actingAs($this->admin)->delete(route('bendahara.anggota.destroy',$member))->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('members',['id'=>$member->id]);
        $this->assertDatabaseHas('users',['id'=>$member->user_id]);
    }
}
