<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** No app das lojas não existe a página inicial (landing): sair e abrir "/" levam ao login. */
class AppLogoutToLoginTest extends TestCase
{
    private const APP_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 BrasaPay-App/ios/1.0.0';

    private const BROWSER_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureInstalled::class]);
    }

    private function seller(): User
    {
        $seller = User::query()->create([
            'name' => 'Seller Sair',
            'email' => 'sair-app@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_INFOPRODUTOR,
            'email_verified_at' => now(),
        ]);
        $seller->update(['tenant_id' => $seller->id]);

        return $seller;
    }

    public function test_logout_inside_app_goes_to_login(): void
    {
        $this->actingAs($this->seller())
            ->withHeader('User-Agent', self::APP_UA)
            ->post('/logout')
            ->assertRedirect('/login');
    }

    public function test_logout_in_browser_still_goes_home(): void
    {
        $this->actingAs($this->seller())
            ->withHeader('User-Agent', self::BROWSER_UA)
            ->post('/logout')
            ->assertRedirect('/');
    }

    public function test_home_inside_app_goes_to_login(): void
    {
        $this->withHeader('User-Agent', self::APP_UA)->get('/')->assertRedirect('/login');
    }
}
