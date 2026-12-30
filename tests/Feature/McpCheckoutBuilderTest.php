<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\LandingPageVersion;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CallsMcpTools;
use Tests\TestCase;

class McpCheckoutBuilderTest extends TestCase
{
    use CallsMcpTools;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMcp();
    }

    protected function tearDown(): void
    {
        $this->tearDownMcp();
        parent::tearDown();
    }

    public function test_uploaded_images_go_to_the_checkout_and_the_rest_is_kept(): void
    {
        Http::fake(['*' => Http::response($this->png(), 200)]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $config = $product->checkout_config ?? [];
        $config['payment_gateways'] = ['pix' => 'cajupay'];
        $config['deliverable_link'] = 'https://entrega.example.com/x';
        $config['timer'] = ['enabled' => true, 'text' => 'Acaba já', 'minutes' => 10];
        $product->update(['checkout_config' => $config]);
        $id = (string) $product->id;
        $gateways = $product->fresh()->checkout_config['payment_gateways'];
        $this->assertSame('cajupay', $gateways['pix']);

        $images = $this->tool($token, 'checkout.upload_images', [
            'product_id' => $id,
            'images' => [$this->attachment('banner.png', 'image/png'), $this->attachment('foto.png', 'image/png')],
        ])['images'];
        $this->assertCount(2, $images);

        $this->tool($token, 'checkout.update_config', [
            'product_id' => $id,
            'template' => 'focus',
            'appearance' => ['custom_enabled' => true, 'primary_color' => '#22C55E', 'banners' => [['image' => $images[0]['url'], 'link' => 'https://site.example.com']]],
            'timer' => ['minutes' => 20, 'background_color' => '#B91C1C', 'font' => 'Poppins', 'font_size' => 'large'],
            'add_reviews' => [['author' => 'Ana', 'description' => 'Gostei muito', 'stars' => 5, 'photo' => $images[1]['url']]],
        ]);

        $saved = $product->fresh()->checkout_config;
        $this->assertSame('focus', $saved['template']);
        $this->assertTrue($saved['appearance']['custom_enabled']);
        $this->assertSame('#22C55E', $saved['appearance']['primary_color']);
        $this->assertTrue($saved['timer']['custom_enabled']);
        $this->assertSame('Poppins', $saved['timer']['font']);
        $this->assertSame($images[0]['url'], $saved['appearance']['banners'][0]['image']);
        $this->assertSame('Ana', $saved['reviews'][0]['author']);
        $this->assertSame($images[1]['url'], $saved['reviews'][0]['photo']);
        $this->assertSame(20, $saved['timer']['minutes']);
        $this->assertSame('Acaba já', $saved['timer']['text']);
        $this->assertTrue($saved['timer']['enabled']);
        $this->assertSame($gateways, $saved['payment_gateways']);
        $this->assertSame('https://entrega.example.com/x', $saved['deliverable_link']);

        // Um segundo depoimento entra sem apagar o primeiro; a leitura não mostra pagamento nem entrega.
        $this->tool($token, 'checkout.update_config', ['product_id' => $id, 'add_reviews' => [['author' => 'Bia']]]);
        $read = $this->tool($token, 'checkout.get_config', ['product_id' => $id]);
        $this->assertSame(['Ana', 'Bia'], array_column($read['reviews'], 'author'));
        $this->assertArrayHasKey('testimonials', $read['landing_block_types']);
        foreach (['payment_gateways', 'cajupay', 'entrega.example.com'] as $private) {
            $this->assertStringNotContainsString($private, (string) json_encode($read));
        }
    }

    public function test_bad_values_are_refused_without_saving(): void
    {
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $before = $product->fresh()->checkout_config;

        foreach ([
            ['payment_gateways' => ['pix' => 'x']],
            ['appearance' => ['primary_color' => 'red;}body{display:none']],
            ['appearance' => ['logo' => 'x']],
            ['timer' => ['font' => 'Comic Sans']],
            ['support_button' => ['url' => 'javascript:alert(1)']],
            ['back_redirect' => ['url' => 'data:text/html,x']],
            ['redirect_after_purchase' => 'javascript:alert(1)'],
            ['vturb_embed' => '<script src="https://mau.example.com/x.js"></script>'],
            ['template' => 'outro'],
            ['exit_popup' => ['coupon_code' => 'NAOEXISTE']],
        ] as $arguments) {
            $this->tool($token, 'checkout.update_config', ['product_id' => (string) $product->id] + $arguments, expectError: true);
        }
        $this->assertEquals($before, $product->fresh()->checkout_config);
    }

    public function test_exit_popup_only_accepts_a_coupon_of_the_same_account(): void
    {
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $coupon = fn (int $tenant, string $code): Coupon => Coupon::create([
            'tenant_id' => $tenant, 'code' => $code, 'type' => Coupon::TYPE_PERCENT, 'value' => 10, 'is_active' => true,
        ]);
        $own = $coupon((int) $seller->id, 'FICA10');
        $coupon((int) $this->makeSeller()->id, 'ALHEIO');
        $id = (string) $product->id;

        $this->tool($token, 'checkout.update_config', ['product_id' => $id, 'exit_popup' => ['enabled' => true, 'title' => 'Espere', 'coupon_code' => 'fica10']]);
        $this->assertSame($own->id, $product->fresh()->checkout_config['exit_popup']['coupon_id']);
        $this->tool($token, 'checkout.update_config', ['product_id' => $id, 'exit_popup' => ['coupon_code' => 'ALHEIO']], expectError: true);
    }

    public function test_landing_is_built_and_edited_by_blocks(): void
    {
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $config = $product->checkout_config ?? [];
        $config['landing'] = ['headline' => 'Página antiga', 'mode' => 'sections'];
        $product->update(['checkout_config' => $config]);
        $id = (string) $product->id;

        $landing = $this->tool($token, 'checkout.set_landing', [
            'product_id' => $id,
            'blocks' => [
                ['type' => 'hero', 'props' => ['title' => 'Aprenda hoje', 'button_text' => 'Quero']],
                ['type' => 'testimonials', 'props' => ['title' => 'Quem fez', 'items' => [['name' => 'Ana', 'text' => 'Ótimo', 'rating' => 5]]]],
                ['type' => 'html', 'props' => ['html' => '<p>Oi</p><script>alert(1)</script>', 'css' => 'p{color:red}']],
                ['type' => 'checkout'],
            ],
        ]);
        $this->assertTrue($landing['no_ar']);
        $this->assertSame(['hero', 'testimonials', 'html', 'checkout'], array_column($landing['blocks'], 'type'));
        $this->assertStringNotContainsString('<script', (string) json_encode($product->fresh()->checkout_config['landing']['blocks']));
        // A página antiga fica guardada para o vendedor poder voltar.
        $versions = LandingPageVersion::query()->where('product_id', $id)->orderBy('id')->get();
        $this->assertSame('Página antiga', $versions[0]->landing['headline']);
        $this->assertCount(2, $versions);

        $testimonials = $landing['blocks'][1]['id'];
        $this->tool($token, 'checkout.edit_landing_block', [
            'product_id' => $id, 'action' => 'update', 'block_id' => $testimonials,
            'append_items' => [['name' => 'Bia', 'text' => 'Recomendo', 'rating' => 4]],
        ]);
        $this->tool($token, 'checkout.edit_landing_block', [
            'product_id' => $id, 'action' => 'add', 'type' => 'faq', 'position' => 3,
            'props' => ['items' => [['q' => 'Tem garantia?', 'a' => '7 dias']]],
        ]);
        $this->tool($token, 'checkout.edit_landing_block', ['product_id' => $id, 'action' => 'move', 'block_id' => $testimonials, 'position' => 0]);
        $after = $this->tool($token, 'checkout.edit_landing_block', ['product_id' => $id, 'action' => 'remove', 'block_id' => $landing['blocks'][2]['id']]);
        $this->assertSame(['testimonials', 'hero', 'faq', 'checkout'], array_column($after['blocks'], 'type'));

        $blocks = $product->fresh()->checkout_config['landing']['blocks'];
        $this->assertSame('Quem fez', $blocks[0]['props']['title']);
        $this->assertSame(['Ana', 'Bia'], array_column($blocks[0]['props']['items'], 'name'));

        $this->tool($token, 'checkout.edit_landing_block', ['product_id' => $id, 'action' => 'add', 'type' => 'checkout'], expectError: true);
        $this->tool($token, 'checkout.set_landing', ['product_id' => $id, 'blocks' => [['type' => 'inventado']]], expectError: true);
    }

    public function test_landing_can_be_saved_without_going_live(): void
    {
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);

        $out = $this->tool($token, 'checkout.set_landing', [
            'product_id' => (string) $product->id, 'publish' => false,
            'blocks' => [['type' => 'hero', 'props' => ['title' => 'Rascunho']]],
        ]);
        $this->assertFalse($out['no_ar']);
        $this->assertNotSame('landing', $product->fresh()->checkout_config['template'] ?? 'original');
    }

    public function test_custom_upsell_page_needs_both_buttons_and_asks_before_replacing(): void
    {
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $offered = $this->memberProduct($seller, 'Mentoria');
        $config = $product->checkout_config ?? [];
        $config['upsell'] = ['enabled' => true, 'products' => [['product_id' => (string) $offered->id]]];
        $product->update(['checkout_config' => $config]);
        $id = (string) $product->id;
        $page = fn (string $title): string => '<!DOCTYPE html><html><head><meta name="viewport" content="width=device-width"><style>h1{color:red}</style></head><body><h1>'
            .$title.'</h1><button data-upsell="aceitar">Sim</button><button data-upsell="recusar">Não</button></body></html>';

        $missing = $this->tool($token, 'checkout.set_upsell_page', ['product_id' => $id, 'custom_html' => '<button data-upsell="aceitar">Sim</button>'], expectError: true);
        $this->assertStringContainsString('recusar', $missing['message'] ?? json_encode($missing, JSON_UNESCAPED_UNICODE));

        $out = $this->tool($token, 'checkout.set_upsell_page', ['product_id' => $id, 'custom_html' => $page('Oferta')]);
        $this->assertTrue($out['upsell_ativo']);
        $this->assertTrue($out['pagina_personalizada']);
        $this->assertSame('Mentoria', $out['ofertas'][0]['name']);
        $this->assertSame([], $out['avisos']);
        $this->assertCount(3, $out['sugestoes']);
        $saved = $product->fresh()->checkout_config['upsell'];
        $this->assertSame($page('Oferta'), $saved['page']['custom_html']);
        $this->assertSame((string) $offered->id, (string) $saved['products'][0]['product_id']);

        $this->assertSame('needs_confirmation', $this->tool($token, 'checkout.set_upsell_page', ['product_id' => $id, 'custom_html' => $page('Outra')], expectError: true)['code']);
        $this->assertSame($page('Oferta'), $product->fresh()->checkout_config['upsell']['page']['custom_html']);

        $read = $this->tool($token, 'checkout.get_config', ['product_id' => $id]);
        $this->assertTrue($read['upsell']['has_custom_page']);
        $this->assertArrayNotHasKey('custom_html', $read['upsell']);

        $this->tool($token, 'checkout.set_upsell_page', ['product_id' => $id, 'custom_html' => $page('Outra'), 'replace_existing' => true]);
        $this->assertSame($page('Outra'), $product->fresh()->checkout_config['upsell']['page']['custom_html']);
    }

    public function test_another_account_cannot_read_or_change_the_checkout(): void
    {
        $token = $this->enableMcp($this->makeSeller());
        $foreign = $this->memberProduct($this->makeSeller(), 'Alheio');
        $before = $foreign->fresh()->checkout_config;

        foreach ([
            ['checkout.get_config', []],
            ['checkout.update_config', ['template' => 'focus']],
            ['checkout.set_landing', ['blocks' => [['type' => 'hero']]]],
            ['checkout.edit_landing_block', ['action' => 'add', 'type' => 'hero']],
            ['checkout.set_upsell_page', ['headline' => 'X']],
        ] as [$tool, $arguments]) {
            $this->assertSame('not_found', $this->tool($token, $tool, ['product_id' => (string) $foreign->id] + $arguments, expectError: true)['code'], $tool);
        }
        $this->assertEquals($before, $foreign->fresh()->checkout_config);
    }
}
