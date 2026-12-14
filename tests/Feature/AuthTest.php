<?php

namespace Tests\Feature;

use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Selamat Datang Kembali');
        $response->assertSee('Masuk dengan Google');
        $response->assertSee('Belum memiliki akun?');
        $response->assertSee('Ingat saya di perangkat ini');
        $response->assertDontSee('name="remember" checked', false);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
        $response->assertDontSee('Daftar Cepat dengan Google');
        $response->assertSee('Nama Lengkap');
        $response->assertSee('Alamat Email');
        $response->assertSee('Kata Sandi');
        $response->assertSee('Konfirmasi Kata Sandi');
        $response->assertSee('Buat Akun Sekarang');
        $response->assertSee('Sudah memiliki akun?');
    }

    public function test_user_can_register_and_then_login_with_created_credentials(): void
    {
        $registerResponse = $this->post('/register', [
            'name' => 'Sukma Ananda',
            'email' => 'sukma@example.com',
            'password' => 'SukmaPass123',
            'password_confirmation' => 'SukmaPass123',
        ]);

        $registerResponse->assertRedirect(route('beranda'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'name' => 'Sukma Ananda',
            'email' => 'sukma@example.com',
            'role' => 'learner',
        ]);

        // Pengguna logout
        $this->post('/logout');
        $this->assertGuest();

        // Pengguna login kembali menggunakan email dan kata sandi yang baru saja dibuat
        $loginResponse = $this->post('/login', [
            'email' => 'sukma@example.com',
            'password' => 'SukmaPass123',
        ]);

        $loginResponse->assertRedirect(route('beranda'));
        $this->assertAuthenticated();

        $user = User::where('email', 'sukma@example.com')->first();
        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_register_and_be_saved_to_database(): void
    {
        $response = $this->post('/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertRedirect(route('beranda'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'role' => 'learner',
        ]);

        $user = User::where('email', 'budi@example.com')->first();
        $this->assertTrue(Hash::check('secret123', $user->password));
    }

    public function test_registration_fails_with_invalid_data(): void
    {
        $response = $this->post('/register', [
            'name' => '',
            'email' => 'invalid-email',
            'password' => 'short',
            'password_confirmation' => 'mismatch',
        ]);

        $response->assertSessionHasErrors(['name', 'email', 'password']);
        $this->assertGuest();
    }

    public function test_registration_fails_if_email_is_already_taken(): void
    {
        User::factory()->create([
            'email' => 'sukma@example.com',
        ]);

        $response = $this->post('/register', [
            'name' => 'Sukma Ananda',
            'email' => 'sukma@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_users_can_authenticate_using_login(): void
    {
        $user = User::factory()->create([
            'email' => 'sukma@example.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->post('/login', [
            'email' => 'sukma@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('beranda'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_remember_me_keeps_users_signed_in_until_they_log_out(): void
    {
        $user = User::factory()->create([
            'email' => 'remember@example.com',
            'password' => Hash::make('password123'),
        ]);

        $loginResponse = $this->post('/login', [
            'email' => 'remember@example.com',
            'password' => 'password123',
            'remember' => 'on',
        ]);

        $loginResponse->assertRedirect(route('beranda'));
        $recallerName = Auth::guard()->getRecallerName();
        $loginResponse->assertCookieNotExpired($recallerName);
        $this->assertAuthenticatedAs($user);

        $logoutResponse = $this
            ->withCookie($recallerName, $loginResponse->getCookie($recallerName)->getValue())
            ->post('/logout');

        $logoutResponse->assertRedirect(route('beranda'));
        $logoutResponse->assertCookieExpired($recallerName);
        $this->assertGuest();
    }

    public function test_admin_user_is_redirected_to_admin_dashboard_after_login(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@pybeginner.com',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
        ]);

        $response = $this->post('/login', [
            'email' => 'admin@pybeginner.com',
            'password' => 'admin123',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_users_cannot_authenticate_with_invalid_password(): void
    {
        User::factory()->create([
            'email' => 'sukma@example.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->post('/login', [
            'email' => 'sukma@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect(route('beranda'));
        $this->assertGuest();
    }

    public function test_logout_confirmation_is_available_on_learner_and_admin_pages(): void
    {
        $learner = User::factory()->create(['role' => 'learner']);

        $this->actingAs($learner)
            ->get(route('beranda'))
            ->assertOk()
            ->assertSee('id="logout-confirmation"', false)
            ->assertSee('data-confirm-logout', false)
            ->assertSee('Keluar dari akun?');

        $this->get(route('profile'))
            ->assertOk()
            ->assertSee('id="logout-confirmation"', false)
            ->assertSee('data-confirm-logout', false);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="logout-confirmation"', false)
            ->assertSee('data-confirm-logout', false)
            ->assertSee('Ya, Keluar');
    }

    public function test_google_redirect_warns_when_not_configured(): void
    {
        config(['services.google.client_id' => '']);
        config(['services.google.client_secret' => '']);

        $response = $this->get('/auth/google');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['google_error']);
    }

    public function test_google_redirect_requests_account_selection_and_remembers_opt_in_choice(): void
    {
        config(['services.google.client_id' => 'google-client-id']);
        config(['services.google.client_secret' => 'google-client-secret']);

        $response = $this->get('/auth/google?remember=1');

        $response->assertRedirect();
        $response->assertSessionHas('remember_login', true);
        $redirectQuery = [];
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $redirectQuery);
        $response->assertSessionHas('state', $redirectQuery['state']);
        $this->assertSame('select_account', $redirectQuery['prompt']);
    }

    public function test_google_callback_creates_and_authenticates_new_user(): void
    {
        $socialiteUser = Mockery::mock(SocialiteUser::class);
        $socialiteUser->shouldReceive('getId')->andReturn('google-unique-id-123');
        $socialiteUser->shouldReceive('getName')->andReturn('Google User');
        $socialiteUser->shouldReceive('getEmail')->andReturn('googleuser@example.com');
        $socialiteUser->shouldReceive('getAvatar')->andReturn('https://lh3.googleusercontent.com/avatar.jpg');

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->withSession([
            'remember_login' => true,
            'state' => 'valid-oauth-state',
        ])->get('/auth/google/callback?state=valid-oauth-state');

        $response->assertRedirect(route('beranda'));
        $response->assertCookieNotExpired(Auth::guard()->getRecallerName());
        $this->assertAuthenticated();

        $this->assertDatabaseHas('users', [
            'email' => 'googleuser@example.com',
            'google_id' => 'google-unique-id-123',
            'name' => 'Google User',
        ]);
    }

    public function test_google_registered_learner_can_login_with_email_and_password_and_password_is_automatically_saved(): void
    {
        $learner = User::factory()->create([
            'email' => 'learnergoogle@example.com',
            'google_id' => 'google-learner-999',
            'password' => null,
            'role' => 'learner',
        ]);

        $this->assertNull($learner->password);

        $response = $this->post('/login', [
            'email' => 'learnergoogle@example.com',
            'password' => 'mygooglepass123',
        ]);

        $response->assertRedirect(route('beranda'));
        $this->assertAuthenticatedAs($learner);

        $learner->refresh();
        $this->assertNotNull($learner->password);
        $this->assertTrue(Hash::check('mygooglepass123', $learner->password));
    }

    public function test_google_registered_learner_can_login_again_with_saved_password(): void
    {
        $learner = User::factory()->create([
            'email' => 'learnergoogle@example.com',
            'google_id' => 'google-learner-999',
            'password' => Hash::make('mygooglepass123'),
            'role' => 'learner',
        ]);

        $response = $this->post('/login', [
            'email' => 'learnergoogle@example.com',
            'password' => 'mygooglepass123',
        ]);

        $response->assertRedirect(route('beranda'));
        $this->assertAuthenticatedAs($learner);
    }

    public function test_google_registered_learner_cannot_login_with_wrong_password_after_saving(): void
    {
        User::factory()->create([
            'email' => 'learnergoogle@example.com',
            'google_id' => 'google-learner-999',
            'password' => Hash::make('mygooglepass123'),
            'role' => 'learner',
        ]);

        $response = $this->post('/login', [
            'email' => 'learnergoogle@example.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_admin_dashboard_can_be_rendered(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/admin/dashboard');

        $response->assertStatus(200);
        $response->assertSee('PyBeginner');
        $response->assertDontSee('ADMIN WORKSPACE');
        $response->assertSee('Keluar Akun');
    }

    public function test_admin_dashboard_shows_monitoring_metrics_and_evaluations(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/admin/dashboard');

        $response->assertStatus(200);
        $response->assertSee('Dasbor Pemantauan &amp; Penilaian', false);
        $response->assertSee('Total Siswa Terdaftar');
        $response->assertSee('Penilaian &amp; Performa per Latihan Pemrograman', false);
        $response->assertSee('Penilaian per Siswa Teraktif');
        $response->assertSee('Riwayat Evaluasi Pengumpulan Kode Terbaru');
    }

    public function test_admin_materi_displays_synchronized_modules(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/admin/materi');

        $response->assertStatus(200);
        $response->assertSee('Materi Belajar &amp; Modul Kurikulum', false);
        $response->assertSee('Urutan Modul Terintegrasi &amp; Sinkron', false);
    }

    public function test_admin_latihan_displays_bank_soal_and_slug_guidance(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/admin/latihan');

        $response->assertStatus(200);
        $response->assertSee('Pengaruh Slug pada Navigasi');
        $response->assertSee('Memori Tujuan &amp; Batas Waktu', false);
    }

    public function test_web_shows_admin_dashboard_link_when_logged_in_as_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/');

        $response->assertStatus(200);
        $response->assertSee('Dashboard Admin');
    }

    public function test_google_callback_rejects_a_mismatched_oauth_state(): void
    {
        config([
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
        ]);

        $mockResponses = [
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'access_token' => 'google-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
                'scope' => 'openid email profile',
            ], JSON_THROW_ON_ERROR)),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'sub' => 'attacker-google-id',
                'email' => 'attacker@example.com',
                'name' => 'Attacker',
                'email_verified' => true,
            ], JSON_THROW_ON_ERROR)),
        ];

        Socialite::shouldReceive('driver')
            ->with('google')
            ->andReturnUsing(function () use ($mockResponses): GoogleProvider {
                $provider = new GoogleProvider(
                    request(),
                    'google-client-id',
                    'google-client-secret',
                    route('auth.google.callback')
                );
                $provider->setHttpClient(new Client([
                    'handler' => HandlerStack::create(new MockHandler($mockResponses)),
                ]));

                return $provider;
            });

        $response = $this->withSession(['state' => 'expected-oauth-state'])
            ->get('/auth/google/callback?state=attacker-oauth-state&code=authorization-code');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['google_error']);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'attacker@example.com']);
    }
}
