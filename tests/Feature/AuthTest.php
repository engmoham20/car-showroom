<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
        RateLimiter::clear('ali|127.0.0.1');
    }

    public function test_login_page_is_displayed(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('defer="true"', false);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_user_can_login_with_username(): void
    {
        $user = User::factory()->create(['username' => 'ali', 'password' => 'Secret123']);

        Livewire::test(Login::class)
            ->set('login', 'ali')
            ->set('password', 'Secret123')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_user_can_login_with_email(): void
    {
        $user = User::factory()->create(['email' => 'ali@example.com', 'password' => 'Secret123']);

        Livewire::test(Login::class)
            ->set('login', 'ali@example.com')
            ->set('password', 'Secret123')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['username' => 'ali', 'password' => 'Secret123']);

        Livewire::test(Login::class)
            ->set('login', 'ali')
            ->set('password', 'wrong-password')
            ->call('authenticate')
            ->assertHasErrors('login');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->inactive()->create(['username' => 'ali', 'password' => 'Secret123']);

        Livewire::test(Login::class)
            ->set('login', 'ali')
            ->set('password', 'Secret123')
            ->call('authenticate')
            ->assertHasErrors('login');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        User::factory()->create(['username' => 'ali', 'password' => 'Secret123']);

        $component = Livewire::test(Login::class)->set('login', 'ali')->set('password', 'bad');
        for ($i = 0; $i < 5; $i++) {
            $component->call('authenticate');
        }

        $component->set('password', 'Secret123')->call('authenticate')->assertHasErrors('login');
        $this->assertGuest();
    }

    public function test_inactive_user_session_is_terminated(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
