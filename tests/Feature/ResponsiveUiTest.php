<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResponsiveUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function treasurer(): User
    {
        return User::create([
            'name' => 'Bendahara UI', 'email' => 'ui-admin@test.invalid',
            'password' => 'testing-only', 'role' => Role::Bendahara,
        ]);
    }

    private function activeMember(): User
    {
        $user = User::create([
            'name' => 'Anggota UI', 'email' => 'ui-member@test.invalid',
            'password' => 'testing-only', 'role' => Role::Anggota,
        ]);
        Member::create(['user_id' => $user->id, 'joined_at' => today()->toDateString(), 'status' => MemberStatus::Aktif]);
        return $user;
    }

    public function test_landing_has_mobile_menu_and_valid_section_targets(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertSee('id="main-content"', false)
            ->assertSee('aria-controls="mobile-menu"', false)
            ->assertSee('id="mobile-menu"', false)
            ->assertSee('id="fitur"', false)
            ->assertSee('id="cara-kerja"', false)
            ->assertSee('Masuk ke KasKita');
    }

    public function test_login_has_accessible_password_toggle(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee('aria-pressed="false"', false)
            ->assertSee('kas-login-card');
    }

    public function test_treasurer_has_both_navigation_modes_on_every_module(): void
    {
        $this->actingAs($this->treasurer());
        foreach (['bendahara.dashboard', 'bendahara.anggota.index', 'bendahara.tagihan.index',
            'bendahara.pembayaran.index', 'bendahara.pengeluaran.index', 'bendahara.laporan.index'] as $name) {
            $this->get(route($name))->assertOk()
                ->assertSee('id="main-content"', false)
                ->assertSee('aria-controls="dashboard-mobile-menu"', false)
                ->assertSee('aria-label="Navigasi bawah"', false)
                ->assertSee('aria-current="page"', false)
                ->assertSee(route('bendahara.laporan.index'))
                ->assertSee('kas-mobile-link');
        }
    }

    public function test_member_has_read_only_menu_and_not_treasurer_links(): void
    {
        $this->actingAs($this->activeMember());
        foreach (['anggota.dashboard', 'anggota.iuran.index', 'anggota.riwayat.index', 'anggota.pengeluaran.index'] as $name) {
            $this->get(route($name))->assertOk()
                ->assertSee('aria-label="Navigasi bawah"', false)
                ->assertSee('aria-current="page"', false)
                ->assertSee('kas-mobile-link')
                ->assertDontSee(route('bendahara.anggota.index'))
                ->assertDontSee(route('bendahara.laporan.index'));
        }
    }

    public function test_member_form_associates_validation_error_with_input(): void
    {
        $url = route('bendahara.anggota.index', ['modal' => 'add']);
        // Exercise the real validation redirect rather than injecting a synthetic error bag.
        $this->actingAs($this->treasurer())
            ->from($url)
            ->post(route('bendahara.anggota.store'), [
                'name' => '',
                'email' => 'ui-invalid@test.invalid',
                'phone' => '081234567890',
                'password' => 'testing-only',
                'password_confirmation' => 'testing-only',
            ])->assertRedirect($url)->assertSessionHasErrors([
                'name' => 'Nama lengkap wajib diisi.',
            ]);

        $this->assertDatabaseMissing('users', ['email' => 'ui-invalid@test.invalid']);
        // Follow with the same session cookie, as a browser would after a POST redirect.
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($url)->assertOk()
            ->assertSee('data-kas-modal', false)
            ->assertSee('aria-labelledby="kas-modal-title"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="name-error"', false)
            ->assertSee('id="name-error"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('Nama lengkap wajib diisi.');
    }

    public function test_expense_upload_form_keeps_multipart_and_accessible_file_feedback(): void
    {
        $this->actingAs($this->treasurer());
        $this->get(route('bendahara.pengeluaran.index', ['modal' => 'create']))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('data-receipt-input', false)
            ->assertSee('data-receipt-name role="status" aria-live="polite"', false)
            ->assertSee('Ukuran maksimal 2 MB');
    }
}
