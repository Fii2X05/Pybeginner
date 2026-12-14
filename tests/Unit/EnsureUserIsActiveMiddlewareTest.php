<?php

namespace Tests\Unit;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class EnsureUserIsActiveMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Memastikan middleware EnsureUserIsActive meneruskan permintaan dari pengunjung (guest).
     */
    public function test_ensure_user_is_active_middleware_allows_guest_requests_to_proceed(): void
    {
        Auth::logout();

        $middleware = new EnsureUserIsActive;
        $request = Request::create('/modul', 'GET');

        $response = $middleware->handle($request, fn () => response('OK', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
    }

    /**
     * Memastikan middleware EnsureUserIsActive meneruskan permintaan dari pengguna yang aktif.
     */
    public function test_ensure_user_is_active_middleware_allows_active_users_to_proceed(): void
    {
        $activeUser = User::factory()->make([
            'role' => 'learner',
            'is_suspended' => false,
        ]);
        Auth::setUser($activeUser);

        $middleware = new EnsureUserIsActive;
        $request = Request::create('/modul', 'GET');

        $response = $middleware->handle($request, fn () => response('OK', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
    }

    /**
     * Memastikan middleware EnsureUserIsActive mengeluarkan pengguna yang ditangguhkan dan mengalihkan ke login.
     */
    public function test_ensure_user_is_active_middleware_logs_out_suspended_user_and_redirects_to_login(): void
    {
        $suspendedUser = User::factory()->create([
            'role' => 'learner',
            'is_suspended' => true,
        ]);
        Auth::login($suspendedUser);

        $session = app('session.store');
        $session->start();

        $middleware = new EnsureUserIsActive;
        $request = Request::create('/modul', 'GET');
        $request->setLaravelSession($session);

        $response = $middleware->handle($request, fn () => response('OK', 200));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(route('login'), $response->getTargetUrl());
        $this->assertFalse(Auth::check());
        $this->assertTrue($session->has('errors'));
    }

    /**
     * Memastikan route belajar utama menggunakan middleware auth dan active.
     */
    public function test_protected_learning_routes_use_active_middleware(): void
    {
        $protectedRoutes = [
            'modul.index',
            'latihan.index',
            'support.create',
        ];

        foreach ($protectedRoutes as $routeName) {
            $this->assertTrue(Route::has($routeName), "Route '{$routeName}' belum terdaftar.");

            $middleware = Route::getRoutes()->getByName($routeName)->gatherMiddleware();
            $this->assertContains('auth', $middleware, "Route '{$routeName}' harus memakai middleware auth.");
            $this->assertContains('active', $middleware, "Route '{$routeName}' harus memakai middleware active.");
        }
    }
}
