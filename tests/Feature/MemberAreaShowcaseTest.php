<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureStackerLicense;
use App\Models\Product;
use App\Models\User;
use App\Services\MemberShowcaseService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MemberAreaShowcaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureInstalled::class, EnsureStackerLicense::class, ValidateCsrfToken::class]);
    }

    public function test_vitrine_desligada_nao_expoe_outros_produtos(): void
    {
        $seller = $this->seller();
        $area = $this->area($seller, []);
        $this->product($seller, 'Outro', 50);
        $student = $this->student($area);

        $this->actingAs($student)->get(route('member-area-app.show', ['slug' => $area->checkout_slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MemberAreaApp/Show')->where('showcase', null));

        $this->actingAs($student)->get(route('member-area.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MemberArea/Index')->has('vitrine', 0));
    }

    public function test_comprado_abre_e_nao_comprado_fica_com_cadeado_e_checkout(): void
    {
        $seller = $this->seller();
        $area = $this->area($seller, ['enabled' => true, 'title' => 'Continue sua jornada']);
        $owned = $this->area($seller, [], 'Já comprado', 300);
        $cheap = $this->product($seller, 'Barato', 20);
        $dear = $this->product($seller, 'Caro', 200);
        $this->product($seller, 'Desativado', 5, ['is_active' => false]);
        $this->product($this->seller(), 'De outro vendedor', 1);
        $student = $this->student($area, $owned);

        $this->actingAs($student)->get(route('member-area-app.show', ['slug' => $area->checkout_slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('showcase.title', 'Continue sua jornada')
                ->has('showcase.items', 3)
                ->where('showcase.items.0.id', (string) $owned->id)
                ->where('showcase.items.0.has_access', true)
                ->where('showcase.items.0.checkout_url', null)
                ->where('showcase.items.0.access_url', fn ($url) => str_contains((string) $url, $owned->checkout_slug))
                ->where('showcase.items.1.id', (string) $cheap->id)
                ->where('showcase.items.1.has_access', false)
                ->where('showcase.items.1.access_url', null)
                ->where('showcase.items.1.checkout_url', url('/c/'.$cheap->checkout_slug))
                ->where('showcase.items.2.id', (string) $dear->id)
            );

        $this->actingAs($student)->get(route('member-area.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('vitrine', 2)
                ->where('vitrine.0.id', (string) $cheap->id)
                ->where('vitrine.1.id', (string) $dear->id)
            );
    }

    public function test_painel_salva_vitrine_e_a_lista_de_ocultos_e_substituida(): void
    {
        $seller = $this->seller();
        $area = $this->area($seller, []);
        $a = $this->product($seller, 'A', 10);
        $b = $this->product($seller, 'B', 20);
        $save = fn (array $showcase) => $this->actingAs($seller)
            ->postJson(route('member-builder.config.update.post', ['produto' => $area->id]), [
                'member_area_config' => array_replace($area->fresh()->member_area_config, ['showcase' => $showcase]),
            ])->assertOk();

        $save(['enabled' => true, 'title' => '<b>Mais</b>', 'hidden_product_ids' => [(string) $a->id, (string) $b->id]]);
        $this->assertSame('Mais', $area->fresh()->member_area_config['showcase']['title']);
        $this->assertCount(2, $area->fresh()->member_area_config['showcase']['hidden_product_ids']);

        $save(['enabled' => true, 'title' => 'Mais', 'hidden_product_ids' => [(string) $b->id]]);
        $this->assertSame([(string) $b->id], $area->fresh()->member_area_config['showcase']['hidden_product_ids']);

        $visible = app(MemberShowcaseService::class)->otherProducts($area->fresh());
        $this->assertSame([(string) $a->id], $visible->map(fn (Product $p) => (string) $p->id)->all());
    }

    public function test_login_recebe_as_cores_do_vendedor(): void
    {
        $area = $this->area($this->seller(), []);
        $config = $area->member_area_config;
        $config['theme'] = array_merge($config['theme'], ['custom_enabled' => true, 'primary' => '#65152d']);
        $area->update(['member_area_config' => $config]);

        $this->get(route('member-area.login', ['slug' => $area->checkout_slug]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('product.theme.custom_enabled', true)
                ->where('product.theme.primary', '#65152d')
            );
    }

    private function seller(): User
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'account_status' => 'approved',
            'kyc_status' => User::KYC_APPROVED,
        ]);
        $owner->forceFill(['tenant_id' => $owner->id])->save();

        return $owner->fresh();
    }

    /** @param  array<string, mixed>  $extra */
    private function product(User $seller, string $name, float $price, array $extra = []): Product
    {
        $slug = 'vit'.bin2hex(random_bytes(4));

        return $this->createTestProduct(array_merge([
            'tenant_id' => $seller->id,
            'name' => $name,
            'price' => $price,
            'checkout_slug' => $slug,
            'slug' => $slug,
        ], $extra));
    }

    /** @param  array<string, mixed>  $showcase */
    private function area(User $seller, array $showcase, string $name = 'Área', float $price = 10): Product
    {
        $config = Product::defaultMemberAreaConfig();
        $config['showcase'] = array_replace($config['showcase'], $showcase);

        return $this->product($seller, $name, $price, [
            'type' => Product::TYPE_AREA_MEMBROS,
            'member_area_config' => $config,
        ]);
    }

    private function student(Product ...$products): User
    {
        $student = User::factory()->create(['role' => User::ROLE_CLIENTE]);
        foreach ($products as $product) {
            DB::table('product_user')->insert([
                'product_id' => $product->id,
                'user_id' => $student->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $student;
    }
}
