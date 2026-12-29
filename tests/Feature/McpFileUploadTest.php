<?php

namespace Tests\Feature;

use App\Models\McpPlatformKey;
use App\Models\MemberLesson;
use App\Models\MemberModule;
use App\Models\MemberSection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CallsMcpTools;
use Tests\TestCase;

class McpFileUploadTest extends TestCase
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

    public function test_product_cover_comes_from_a_chat_attachment_or_a_public_link(): void
    {
        Http::fake(['*' => Http::response($this->png(), 200, ['Content-Type' => 'image/png'])]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);

        $out = $this->tool($token, 'catalog.set_product_image', [
            'product_id' => (string) $product->id,
            'image' => $this->attachment('capa.png', 'image/png'),
        ]);
        $first = (string) $product->fresh()->image;
        $this->assertMatchesRegularExpression('#^products/.+\.png$#', $first);
        Storage::disk('public')->assertExists($first);
        $this->assertStringContainsString($first, $out['product']['image_url']);

        $this->tool($token, 'catalog.set_product_image', [
            'product_id' => (string) $product->id,
            'image_url' => 'https://site.example.com/nova.png',
        ]);
        $this->assertNotSame($first, $product->fresh()->image);
        $this->assertStringNotContainsString('example.com', (string) $product->fresh()->image);
    }

    public function test_module_cover_and_banner(): void
    {
        Http::fake(['*' => Http::response($this->png(), 200)]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $module = $this->module($product);

        $out = $this->tool($token, 'members.set_image', [
            'product_id' => (string) $product->id,
            'target' => 'module_cover',
            'module_id' => $module->id,
            'image' => $this->attachment('modulo.png', 'image/png'),
        ]);
        $thumb = (string) $module->fresh()->thumbnail;
        Storage::disk('public')->assertExists($thumb);
        $this->assertSame($out['image_url'], $out['module']['cover_url']);

        $hero = $this->tool($token, 'members.set_image', [
            'product_id' => (string) $product->id,
            'target' => 'hero_desktop',
            'image_url' => 'https://site.example.com/banner.png',
        ]);
        $this->assertSame($hero['image_url'], $product->fresh()->member_area_config['hero']['image_url_desktop']);

        $structure = $this->tool($token, 'members.get_structure', ['product_id' => (string) $product->id]);
        $this->assertSame($out['image_url'], $structure['sections'][0]['modules'][0]['cover_url']);
    }

    public function test_lesson_receives_one_or_more_pdfs(): void
    {
        Http::fake(['*' => Http::response($this->pdf(), 200, ['Content-Type' => 'application/pdf'])]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $module = $this->module($product);

        $created = $this->tool($token, 'members.create_lesson', [
            'product_id' => (string) $product->id,
            'module_id' => $module->id,
            'title' => 'Apostila',
            'type' => 'pdf',
            'files' => [$this->attachment('Apostila.pdf', 'application/pdf'), $this->attachment('Exercícios.pdf', 'application/pdf')],
        ]);
        $this->assertSame(['Apostila.pdf', 'Exercícios.pdf'], array_column($created['lesson']['files'], 'name'));

        // Sem nome nem extensão no link: o tipo vem do conteúdo.
        $added = $this->tool($token, 'members.add_lesson_files', [
            'product_id' => (string) $product->id,
            'lesson_id' => $created['lesson']['id'],
            'file_urls' => [['url' => 'https://site.example.com/baixar', 'name' => 'Gabarito']],
        ]);
        $this->assertSame(['Apostila.pdf', 'Exercícios.pdf', 'Gabarito.pdf'], array_column($added['lesson']['files'], 'name'));

        $lesson = MemberLesson::query()->findOrFail($created['lesson']['id']);
        $this->assertCount(3, $lesson->content_files);
        $this->assertSame($lesson->content_files[0]['url'], $lesson->content_url);
        $this->assertStringNotContainsString('example.com', (string) json_encode($lesson->content_files));
        $this->assertCount(3, Storage::disk('public')->allFiles('member-area/'.$product->id));

        $replaced = $this->tool($token, 'members.add_lesson_files', [
            'product_id' => (string) $product->id,
            'lesson_id' => $lesson->id,
            'files' => $this->attachment('Nova.pdf', 'application/pdf'),
            'replace' => true,
        ]);
        $this->assertSame(['Nova.pdf'], array_column($replaced['lesson']['files'], 'name'));
    }

    public function test_changing_the_link_of_a_lesson_with_files_takes_effect(): void
    {
        Http::fake(['*' => Http::response($this->pdf(), 200)]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $created = $this->tool($token, 'members.create_lesson', [
            'product_id' => (string) $product->id,
            'module_id' => $this->module($product)->id,
            'title' => 'Apostila',
            'type' => 'pdf',
            'files' => [$this->attachment('Apostila.pdf', 'application/pdf')],
        ]);

        $out = $this->tool($token, 'members.update_lesson', [
            'product_id' => (string) $product->id,
            'lesson_id' => $created['lesson']['id'],
            'content_url' => 'https://site.example.com/outra.pdf',
        ]);
        $this->assertSame(['https://site.example.com/outra.pdf'], array_column($out['lesson']['files'], 'url'));
    }

    public function test_invalid_files_are_refused_and_nothing_is_stored(): void
    {
        Http::fake([
            '*/pagina*' => Http::response('<html><body>Faça login</body></html>', 200, ['Content-Type' => 'image/png']),
            '*/falso.pdf*' => Http::response('<html><script>alert(1)</script></html>', 200, ['Content-Type' => 'application/pdf']),
            '*/bom.pdf*' => Http::response($this->pdf(), 200),
            '*/grande.png*' => Http::response($this->png().str_repeat('0', 6 * 1024 * 1024), 200),
            '*/sumiu.png*' => Http::response('', 404),
            '*/vazio.png*' => Http::response('', 200),
        ]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);
        $module = $this->module($product);

        foreach (['pagina' => 'invalid_file', 'grande.png' => 'too_large', 'sumiu.png' => 'download_failed', 'vazio.png' => 'invalid_file'] as $path => $code) {
            $error = $this->tool($token, 'catalog.set_product_image', [
                'product_id' => (string) $product->id,
                'image_url' => 'https://site.example.com/'.$path,
            ], expectError: true);
            $this->assertSame($code, $error['code'], $path);
        }
        $this->assertNull($product->fresh()->image);

        // Um arquivo ruim no meio: nem o bom é gravado, nem a aula é criada.
        $error = $this->tool($token, 'members.create_lesson', [
            'product_id' => (string) $product->id,
            'module_id' => $module->id,
            'title' => 'Apostila',
            'type' => 'pdf',
            'file_urls' => [['url' => 'https://site.example.com/bom.pdf'], ['url' => 'https://site.example.com/falso.pdf']],
        ], expectError: true);
        $this->assertSame('invalid_file', $error['code']);
        $this->assertSame(0, MemberLesson::query()->where('product_id', $product->id)->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_internal_addresses_are_blocked_also_after_a_redirect(): void
    {
        Http::fake([
            'https://site.example.com/pula' => Http::response('', 302, ['Location' => 'https://interno.example.com/segredo.png']),
            'https://site.example.com/ip' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
            'https://site.example.com/ok' => Http::response('', 302, ['Location' => '/final.png']),
            'https://site.example.com/final.png' => Http::response($this->png(), 200),
            '*' => Http::response($this->png(), 200),
        ]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $product = $this->memberProduct($seller);

        $blocked = [
            'http://site.example.com/capa.png',
            'https://localhost/capa.png',
            'https://127.0.0.1/capa.png',
            'https://169.254.169.254/latest/meta-data',
            'https://[::1]/capa.png',
            'https://interno.example.com/capa.png',
            'https://user:senha@site.example.com/capa.png',
            'https://site.example.com:8443/capa.png',
            'https://site.example.com/pula',
            'https://site.example.com/ip',
        ];
        foreach ($blocked as $url) {
            $error = $this->tool($token, 'catalog.set_product_image', ['product_id' => (string) $product->id, 'image_url' => $url], expectError: true);
            $this->assertSame('invalid_url', $error['code'], $url);
        }
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'interno') || str_contains($request->url(), '169.254'));
        $this->assertNull($product->fresh()->image);

        $this->tool($token, 'catalog.set_product_image', ['product_id' => (string) $product->id, 'image_url' => 'https://site.example.com/ok']);
        $this->assertNotNull($product->fresh()->image);
    }

    public function test_another_account_is_refused_before_any_download(): void
    {
        Http::fake(['*' => Http::response($this->png(), 200)]);
        $token = $this->enableMcp($this->makeSeller());
        $foreign = $this->memberProduct($this->makeSeller(), 'Curso alheio');
        $module = $this->module($foreign);
        $id = (string) $foreign->id;
        $image = $this->attachment('capa.png', 'image/png');

        foreach ([
            ['catalog.set_product_image', ['product_id' => $id, 'image' => $image]],
            ['members.set_image', ['product_id' => $id, 'target' => 'module_cover', 'module_id' => $module->id, 'image' => $image]],
            ['members.create_lesson', ['product_id' => $id, 'module_id' => $module->id, 'title' => 'X', 'type' => 'pdf', 'files' => [$image]]],
            ['checkout.upload_images', ['product_id' => $id, 'images' => [$image]]],
        ] as [$tool, $arguments]) {
            $error = $this->tool($token, $tool, $arguments, expectError: true);
            $this->assertSame('Produto não encontrado neste catálogo.', $error['message'], $tool);
        }
        Http::assertNothingSent();
    }

    public function test_module_of_another_product_is_refused(): void
    {
        Http::fake(['*' => Http::response($this->png(), 200)]);
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        $module = $this->module($this->memberProduct($seller, 'Outro curso'));

        $this->tool($token, 'members.set_image', [
            'product_id' => (string) $this->memberProduct($seller)->id,
            'target' => 'module_cover',
            'module_id' => $module->id,
            'image' => $this->attachment('capa.png', 'image/png'),
        ], expectError: true);
        Http::assertNothingSent();
    }

    public function test_file_fields_are_declared_the_way_chatgpt_requires(): void
    {
        $seller = $this->makeSeller();
        $sellerTools = collect($this->rpc($this->enableMcp($seller), 'tools/list')->json('result.tools'))->keyBy('name');
        $admin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN]);
        $admin->forceFill(['tenant_id' => null])->save();
        $agencyTools = collect($this->rpc(McpPlatformKey::issue('Agência', $admin->fresh())['plain'], 'tools/list')->json('result.tools'))->keyBy('name');

        $expected = [
            'catalog.set_product_image' => ['image'],
            'members.set_image' => ['image'],
            'members.create_lesson' => ['files'],
            'members.add_lesson_files' => ['files'],
            'checkout.upload_images' => ['images'],
        ];
        foreach ($expected as $name => $params) {
            foreach ([$sellerTools[$name], $agencyTools['seller_'.str_replace('.', '_', $name)]] as $tool) {
                $this->assertSame($params, $tool['_meta']['openai/fileParams'], $name);
                $schema = $tool['inputSchema']['properties'][$params[0]];
                $file = $schema['type'] === 'array' ? $schema['items'] : $schema;
                $this->assertSame(['download_url', 'file_id', 'mime_type', 'file_name'], array_keys($file['properties']));
                $this->assertSame(['download_url', 'file_id'], $file['required']);
                $this->assertFalse($file['additionalProperties']);
            }
        }
        $this->assertCount(count($expected), $sellerTools->filter(fn ($t) => isset($t['_meta']['openai/fileParams'])));
    }

    public function test_agency_key_uploads_inside_the_client_account(): void
    {
        Http::fake(['*' => Http::response($this->png(), 200)]);
        $seller = $this->makeSeller();
        $product = $this->memberProduct($seller);
        $admin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN]);
        $admin->forceFill(['tenant_id' => null])->save();
        $key = McpPlatformKey::issue('Agência', $admin->fresh())['plain'];

        $this->tool($key, 'seller_catalog_set_product_image', [
            'tenant_id' => $seller->id,
            'product_id' => (string) $product->id,
            'image' => $this->attachment('capa.png', 'image/png'),
        ]);
        $this->assertNotNull($product->fresh()->image);

        $this->tool($key, 'seller_checkout_get_config', [
            'tenant_id' => $this->makeSeller()->id,
            'product_id' => (string) $product->id,
        ], expectError: true);
    }

    private function module(Product $product): MemberModule
    {
        $section = MemberSection::query()->create([
            'product_id' => $product->id, 'title' => 'Seção', 'position' => 1, 'section_type' => 'courses',
        ]);

        return MemberModule::query()->create([
            'member_section_id' => $section->id, 'product_id' => $product->id, 'title' => 'Módulo', 'position' => 1,
        ]);
    }
}
