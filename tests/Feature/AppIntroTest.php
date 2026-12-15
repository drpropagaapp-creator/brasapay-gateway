<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\User;
use Tests\TestCase;

/**
 * Abertura animada do app das lojas (resources/views/partials/app-intro.blade.php):
 * entra só quando o painel é aberto dentro do app (marca BrasaPay-App no user agent).
 */
class AppIntroTest extends TestCase
{
    private const ANDROID_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36 BrasaPay-App/android/1.0.0';

    private const IOS_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 BrasaPay-App/ios/1.0.0';

    private const BROWSER_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureInstalled::class]);
        // Sem nenhum usuário o /login manda criar o primeiro admin.
        User::factory()->create();
    }

    public function test_login_inside_android_app_has_the_intro(): void
    {
        $html = $this->withHeader('User-Agent', self::ANDROID_UA)->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('id="bp-intro"', $html);
        $this->assertStringContainsString('bp_intro_shown', $html);
    }

    public function test_login_inside_iphone_app_has_the_intro(): void
    {
        $this->withHeader('User-Agent', self::IOS_UA)->get('/login')->assertOk()->assertSee('id="bp-intro"', false);
    }

    public function test_browser_and_pwa_never_get_the_intro(): void
    {
        $this->withHeader('User-Agent', self::BROWSER_UA)->get('/login')->assertOk()->assertDontSee('id="bp-intro"', false);
    }

    public function test_marker_must_be_the_real_app_one(): void
    {
        $this->withHeader('User-Agent', self::BROWSER_UA.' NotBrasaPay-App/android/1.0')->get('/login')->assertOk()
            ->assertDontSee('id="bp-intro"', false);
    }
}
