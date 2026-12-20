<?php

namespace Tests\Feature;

use App\Mail\AccessGrantedMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccessEmailService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccessEmailPlatformLogoFallbackTest extends TestCase
{
    public function test_access_email_uses_platform_logo_when_product_logo_is_empty(): void
    {
        Mail::fake();
        $this->seedPlatformSmtp();
        config(['getfy.app_logo' => '/images/logo.png']);

        User::factory()->create(['role' => User::ROLE_INFOPRODUTOR, 'tenant_id' => 1]);
        $buyer = User::factory()->create(['tenant_id' => 1, 'email' => 'buyer-logo@test.com']);

        $product = $this->createTestProduct([
            'type' => Product::TYPE_AREA_MEMBROS,
            'checkout_slug' => 'curso-logo-plataforma',
            'checkout_config' => [
                'email_template' => Product::defaultEmailTemplate(),
            ],
        ]);

        $order = Order::create([
            'tenant_id' => 1,
            'user_id' => $buyer->id,
            'product_id' => $product->id,
            'status' => 'completed',
            'amount' => 50,
            'email' => 'buyer-logo@test.com',
            'metadata' => ['access_password_temp' => encrypt('senha123')],
        ]);

        $result = app(AccessEmailService::class)->sendForOrder($order, true);

        $this->assertTrue($result->success);

        Mail::assertSent(AccessGrantedMail::class, function (AccessGrantedMail $mail) {
            return str_contains($mail->htmlBody, 'data-email-logo="1"')
                && str_contains($mail->htmlBody, '/images/logo.png');
        });
    }

    public function test_access_email_keeps_custom_product_logo(): void
    {
        Mail::fake();
        $this->seedPlatformSmtp();
        config(['getfy.app_logo' => '/images/logo.png']);

        User::factory()->create(['role' => User::ROLE_INFOPRODUTOR, 'tenant_id' => 1]);
        $buyer = User::factory()->create(['tenant_id' => 1, 'email' => 'buyer-custom-logo@test.com']);

        $template = Product::defaultEmailTemplate();
        $template['logo_url'] = 'https://cdn.example.com/produto-logo.png';

        $product = $this->createTestProduct([
            'type' => Product::TYPE_AREA_MEMBROS,
            'checkout_slug' => 'curso-logo-custom',
            'checkout_config' => [
                'email_template' => $template,
            ],
        ]);

        $order = Order::create([
            'tenant_id' => 1,
            'user_id' => $buyer->id,
            'product_id' => $product->id,
            'status' => 'completed',
            'amount' => 50,
            'email' => 'buyer-custom-logo@test.com',
            'metadata' => ['access_password_temp' => encrypt('senha123')],
        ]);

        $result = app(AccessEmailService::class)->sendForOrder($order, true);

        $this->assertTrue($result->success);

        Mail::assertSent(AccessGrantedMail::class, function (AccessGrantedMail $mail) {
            return str_contains($mail->htmlBody, 'https://cdn.example.com/produto-logo.png')
                && ! str_contains($mail->htmlBody, '/images/logo.png');
        });
    }

    private function seedPlatformSmtp(): void
    {
        Setting::set('smtp_host', 'smtp.example.com', null);
        Setting::set('smtp_port', '587', null);
        Setting::set('smtp_username', 'user', null);
        Setting::set('smtp_password', encrypt('secret'), null);
        Setting::set('smtp_encryption', 'tls', null);
        Setting::set('email_provider', 'smtp', null);
    }
}
