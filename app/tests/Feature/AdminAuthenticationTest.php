<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_authenticated_user_can_open_dashboard(): void
    {
        $admin = Admin::create(['store_id' => 1, 'email' => 'dashboard@example.test', 'password' => 'secret-password']);

        $this->actingAs($admin, 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertSee('Dashboard Pengelola')
            ->assertSee('Menu toko')
            ->assertSee('Riwayat Pesanan');
    }

    public function test_login_page_uses_the_racik_tea_admin_design(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('login-layout', false)
            ->assertSee('Masuk Pengelola')
            ->assertSee('Kata sandi')
            ->assertDontSee('/admin/setup');
    }

    public function test_user_can_log_in_using_env_credentials(): void
    {
        config()->set('admin.email', 'admin@raciktea.test');
        config()->set('admin.password', 'correct-password');

        $this->post('/admin/login', [
            'email' => 'admin@raciktea.test',
            'password' => 'correct-password',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs(Admin::where('email', 'admin@raciktea.test')->first(), 'admin');
        $this->assertDatabaseHas('admins', ['email' => 'admin@raciktea.test']);
    }

    public function test_login_is_case_insensitive_and_uses_canonical_email(): void
    {
        config()->set('admin.email', 'Admin@RacikTea.test');
        config()->set('admin.password', 'correct-password');

        $this->post('/admin/login', [
            'email' => 'admin@raciktea.TEST',
            'password' => 'correct-password',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs(Admin::where('email', 'Admin@RacikTea.test')->first(), 'admin');
        $this->assertDatabaseHas('admins', ['email' => 'Admin@RacikTea.test']);
        $this->assertSame(1, Admin::count());
    }

    public function test_login_fails_with_wrong_password(): void
    {
        config()->set('admin.email', 'admin@raciktea.test');
        config()->set('admin.password', 'correct-password');

        $this->post('/admin/login', [
            'email' => 'admin@raciktea.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_fails_when_admin_env_is_not_configured(): void
    {
        config()->set('admin.email', null);
        config()->set('admin.password', null);

        $this->post('/admin/login', [
            'email' => 'admin@raciktea.test',
            'password' => 'anything',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_public_admin_setup_page_is_not_available(): void
    {
        $this->get('/admin/setup')->assertNotFound();
    }

    public function test_login_form_uses_relative_action_url(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('action="/admin/login"', false);
    }

    public function test_expired_csrf_on_login_redirects_back_with_message(): void
    {
        $handler = $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $request = \Illuminate\Http\Request::create('/admin/login', 'POST', [
            'email' => 'admin@raciktea.test',
            'password' => 'secret',
        ]);
        $request->setLaravelSession($this->app['session']->driver());

        $rendered = $handler->render($request, new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.'));

        $this->assertTrue($rendered->isRedirection());
        $this->assertStringEndsWith('/admin/login', $rendered->headers->get('Location'));
        $this->assertSame('admin@raciktea.test', $request->session()->getOldInput('email'));
        $this->assertNull($request->session()->getOldInput('password'));
        $this->assertTrue($request->session()->has('errors'));
    }

    public function test_trust_proxies_respects_https_forwarded_proto(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.10',
        ])->get('/admin/login');

        $response->assertOk();
        $this->assertTrue(request()->isSecure());
    }
}
