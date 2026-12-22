<?php

namespace Tests\Feature;

use App\Events\OrderCompleted;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\VakinhaCampaign;
use App\Models\VakinhaMessage;
use App\Models\WalletTransaction;
use App\Services\EffectiveMerchantFees;
use App\Services\PaymentService;
use App\Services\Vakinha\VakinhaDonationService;
use App\Services\VakinhaAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class VakinhaFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->allowNullableOrderProductId();
    }

    private function allowNullableOrderProductId(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite' || ! Schema::hasColumn('orders', 'product_id')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function approvedSeller(): User
    {
        $seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $seller->forceFill([
            'tenant_id' => $seller->id,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ])->save();

        return $seller->fresh();
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);
    }

    public function test_vakinha_disabled_by_default_and_seller_cannot_open_menu(): void
    {
        $seller = $this->approvedSeller();

        $this->assertFalse(VakinhaAccess::effectiveForTenant((int) $seller->id));
        $this->actingAs($seller)->get('/vakinhas')->assertNotFound();
        $this->actingAs($seller)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('vakinha_enabled_effective', false)
                ->where('vakinha_dashboard', null));
    }

    public function test_admin_can_enable_vakinha_on_merchant_show_and_edit(): void
    {
        $admin = $this->platformAdmin();
        $seller = $this->approvedSeller();

        $this->actingAs($admin)
            ->post('/plataforma/usuarios/'.$seller->id.'/vakinha', ['enabled' => true])
            ->assertRedirect();

        $this->assertTrue(VakinhaAccess::effectiveForTenant((int) $seller->id));

        $this->actingAs($admin)
            ->get('/plataforma/usuarios/'.$seller->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('merchant.vakinha_enabled', true));

        $this->actingAs($seller)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('vakinha_enabled_effective', true)
                ->has('vakinha_dashboard'));

        $this->actingAs($seller)->get('/vakinhas')->assertOk();
    }

    public function test_seller_can_create_campaign_with_public_slug(): void
    {
        $seller = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);

        $response = $this->actingAs($seller)->post('/vakinhas', [
            'title' => 'Minha Historia Minha Luta',
            'description' => '<p>Pedido de ajuda para o <strong>tratamento</strong>.</p>',
            'image' => UploadedFile::fake()->image('capa.jpg', 800, 450),
            'goal_amount' => 90000,
            'suggested_amounts' => [20, 50, 100],
        ]);

        $campaign = VakinhaCampaign::query()->where('tenant_id', $seller->id)->first();
        $this->assertNotNull($campaign);
        $response->assertRedirect(route('vakinhas.share', $campaign));
        $this->assertSame('minha-historia-minha-luta', $campaign->slug);
        $this->assertSame(VakinhaCampaign::STATUS_ACTIVE, $campaign->status);
        $this->assertStringContainsString('<strong>tratamento</strong>', (string) $campaign->description);

        $this->actingAs($seller)
            ->get('/vakinhas/'.$campaign->id.'/compartilhar')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Vakinhas/Share')
                ->where('campaign.slug', 'minha-historia-minha-luta'));

        $this->get('/vakinha/'.$campaign->slug)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Vakinha/Show')
                ->where('campaign.title', 'Minha Historia Minha Luta')
                ->where('campaign.can_donate', true));
    }

    public function test_public_donation_creates_pix_order(): void
    {
        $seller = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);

        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Teste',
            'slug' => 'acao-teste',
            'description' => 'Descricao',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
            'suggested_amounts' => [20, 50],
        ]);

        $mock = Mockery::mock(PaymentService::class);
        $mock->shouldReceive('createPixPayment')
            ->once()
            ->andReturnUsing(function ($order) {
                $order->update(['gateway' => 'fake', 'gateway_id' => 'tx-vakinha-1']);

                return [
                    'transaction_id' => 'tx-vakinha-1',
                    'gateway' => 'fake',
                    'qrcode' => 'qr-data',
                    'copy_paste' => '00020126580014br.gov.bcb.pix',
                ];
            });
        $this->instance(PaymentService::class, $mock);

        $response = $this->post('/vakinha/'.$campaign->slug.'/doar', [
            'amount' => 35.5,
            'name' => 'Maria Doadora',
            'email' => 'maria@example.com',
            'cpf' => '529.982.247-25',
            'anonymous' => true,
        ]);

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/vakinha/pix', $location);

        $this->get($location)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Vakinha/Pix')
                ->where('amount', 35.5)
                ->where('copy_paste', '00020126580014br.gov.bcb.pix'));

        $order = Order::query()->where('tenant_id', $seller->id)->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertTrue($order->isVakinhaSale());
        $this->assertSame('vakinha', $order->sale_origin);
        $this->assertSame(35.5, (float) $order->amount);
        $this->assertSame($campaign->id, (int) ($order->metadata['vakinha_campaign_id'] ?? 0));
        $this->assertTrue((bool) ($order->metadata['vakinha_anonymous'] ?? false));
        $this->assertNull($order->product_id);
    }

    public function test_paid_donation_updates_campaign_totals_and_uses_vakinha_fee(): void
    {
        if (! Schema::hasTable('wallet_transactions') || ! Schema::hasTable('tenant_wallets')) {
            $this->markTestSkipped('wallet tables');
        }

        Setting::set('merchant_fee_rules', [
            'pix' => ['percent' => 5.0, 'fixed' => 0.0],
            'vakinha' => ['percent' => 2.0, 'fixed' => 0.50],
            'card' => ['percent' => 0, 'fixed' => 0],
            'boleto' => ['percent' => 0, 'fixed' => 0],
            'withdrawal' => ['percent' => 0, 'fixed' => 0],
        ], null);

        Setting::set('merchant_settlement_rules', [
            'pix' => ['days_to_available' => 0, 'reserve_percent' => 0],
            'card' => ['days_to_available' => 0, 'reserve_percent' => 0],
            'boleto' => ['days_to_available' => 0, 'reserve_percent' => 0],
        ], null);

        $seller = $this->approvedSeller();
        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Paga',
            'slug' => 'acao-paga',
            'description' => 'Descricao',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
        ]);

        $order = Order::create([
            'tenant_id' => $seller->id,
            'product_id' => null,
            'status' => 'completed',
            'amount' => 100.00,
            'email' => 'doador@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'checkout_payment_method' => 'pix',
                'vakinha_campaign_id' => $campaign->id,
                'vakinha_campaign_title' => $campaign->title,
                'consumer_name' => 'Doador',
            ],
        ]);

        event(new OrderCompleted($order->fresh()));

        $campaign->refresh();
        $this->assertSame(100.0, (float) $campaign->raised_amount);
        $this->assertSame(1, (int) $campaign->donations_count);

        $fee = EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 100.0, 'vakinha');
        $this->assertSame(2.0, $fee['percent']);
        $this->assertSame(2.5, $fee['fee']);

        $tx = WalletTransaction::query()
            ->where('order_id', $order->id)
            ->where('type', WalletTransaction::TYPE_CREDIT_SALE)
            ->first();
        $this->assertNotNull($tx);
        $this->assertEqualsWithDelta(2.50, (float) $tx->amount_fee, 0.001);
    }

    public function test_disabled_seller_or_paused_campaign_cannot_receive_donation(): void
    {
        $seller = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);

        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Pausada',
            'slug' => 'acao-pausada',
            'description' => 'Descricao',
            'status' => VakinhaCampaign::STATUS_PAUSED,
        ]);

        $this->get('/vakinha/acao-pausada')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('campaign.can_donate', false));

        $this->from('/vakinha/acao-pausada')
            ->post('/vakinha/acao-pausada/doar', [
                'amount' => 20,
                'name' => 'Maria',
                'email' => 'maria@example.com',
                'cpf' => '52998224725',
            ])
            ->assertSessionHasErrors('amount');

        $campaign->status = VakinhaCampaign::STATUS_ACTIVE;
        $campaign->save();
        VakinhaAccess::setTenantEnabled((int) $seller->id, false);

        $this->get('/vakinha/acao-pausada')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('campaign.can_donate', false));
    }

    public function test_admin_lists_campaigns_and_can_filter_vakinha_transactions(): void
    {
        $admin = $this->platformAdmin();
        $seller = $this->approvedSeller();
        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Admin',
            'slug' => 'acao-admin',
            'description' => 'Descricao',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
            'raised_amount' => 80,
            'donations_count' => 2,
        ]);

        $this->actingAs($admin)
            ->get('/plataforma/vakinhas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Platform/Vakinhas/Index')
                ->has('campaigns.data', 1));

        $this->actingAs($admin)
            ->post('/plataforma/vakinhas/'.$campaign->id.'/status', ['status' => 'paused'])
            ->assertRedirect();
        $this->assertSame(VakinhaCampaign::STATUS_PAUSED, $campaign->fresh()->status);

        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 40,
            'email' => 'vakinha@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'vakinha_campaign_id' => $campaign->id,
                'vakinha_campaign_title' => $campaign->title,
                'consumer_name' => 'Maria Doadora',
            ],
        ]);
        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 90,
            'email' => 'checkout@example.com',
            'payment_method' => 'pix',
            'metadata' => ['source' => 'checkout'],
        ]);

        $this->actingAs($admin)
            ->get('/plataforma/transacoes?origin=vakinha')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.origin', 'vakinha')
                ->has('orders.data', 1)
                ->where('orders.data.0.is_vakinha', true)
                ->where('orders.data.0.customer_name', 'Maria Doadora')
                ->where('orders.data.0.customer_email', 'vakinha@example.com'));

        $sales = $this->actingAs($seller)
            ->get('/vendas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Vendas/Index'))
            ->original
            ->getData()['page']['props']['vendas']['data'] ?? [];
        $vakinhaSale = collect($sales)->first(fn ($row) => ($row['email'] ?? null) === 'vakinha@example.com');
        $this->assertNotNull($vakinhaSale);
        $this->assertSame('Maria Doadora', $vakinhaSale['customer_name']);
        $this->assertSame('Vakinha', $vakinhaSale['product_type_label']);
        $this->assertSame('Acao Admin', $vakinhaSale['product_display_name']);
    }

    public function test_admin_can_view_vakinha_details_donors_and_exports(): void
    {
        $admin = $this->platformAdmin();
        $seller = $this->approvedSeller();
        $other = $this->approvedSeller();
        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Detalhe',
            'slug' => 'acao-detalhe',
            'description' => 'Descricao da acao',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
            'goal_amount' => 500,
            'raised_amount' => 80,
            'donations_count' => 1,
        ]);
        $otherCampaign = VakinhaCampaign::create([
            'tenant_id' => $other->id,
            'title' => 'Outra Acao',
            'slug' => 'outra-acao',
            'description' => 'Outra',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
        ]);

        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 80,
            'email' => 'ana.detalhe@example.com',
            'cpf' => '52998224725',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'vakinha_campaign_id' => $campaign->id,
                'vakinha_campaign_title' => $campaign->title,
                'consumer_name' => 'Ana Detalhe',
                'vakinha_anonymous' => true,
            ],
        ]);
        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'pending',
            'amount' => 25,
            'email' => 'bia.detalhe@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'vakinha_campaign_id' => $campaign->id,
                'vakinha_campaign_title' => $campaign->title,
                'consumer_name' => 'Bia Detalhe',
            ],
        ]);
        Order::create([
            'tenant_id' => $other->id,
            'status' => 'completed',
            'amount' => 200,
            'email' => 'outra@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'vakinha_campaign_id' => $otherCampaign->id,
                'consumer_name' => 'Outra Pessoa',
            ],
        ]);

        $this->actingAs($admin)
            ->get('/plataforma/vakinhas/'.$campaign->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Platform/Vakinhas/Show')
                ->where('campaign.title', 'Acao Detalhe')
                ->where('report.raised_amount', 80)
                ->where('report.pending_amount', 25)
                ->where('report.generated_count', 2)
                ->where('report.effectiveness', 50)
                ->where('donations.data.0.name', 'Bia Detalhe')
                ->where('donations.data.1.name', 'Ana Detalhe')
                ->where('donations.data.1.anonymous', true)
                ->where('donations.data.1.cpf', '52998224725')
                ->has('donations.data', 2));

        $this->actingAs($seller)
            ->get('/plataforma/vakinhas/'.$campaign->id)
            ->assertForbidden();

        $donorsCsv = $this->actingAs($admin)
            ->get('/plataforma/vakinhas/'.$campaign->id.'/doadores.csv')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Ana Detalhe', $donorsCsv);
        $this->assertStringContainsString('ana.detalhe@example.com', $donorsCsv);
        $this->assertStringContainsString('Bia Detalhe', $donorsCsv);
        $this->assertStringNotContainsString('Outra Pessoa', $donorsCsv);

        $reportCsv = $this->actingAs($admin)
            ->get('/plataforma/vakinhas/'.$campaign->id.'/relatorio.csv')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Acao Detalhe', $reportCsv);
        $this->assertStringContainsString('80,00', $reportCsv);
        $this->assertStringContainsString('25,00', $reportCsv);
    }

    public function test_seller_can_view_own_vakinha_details_and_export_donors_and_report(): void
    {
        $seller = $this->approvedSeller();
        $other = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);
        VakinhaAccess::setTenantEnabled((int) $other->id, true);

        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Seller',
            'slug' => 'acao-seller',
            'description' => 'Descricao seller',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
            'goal_amount' => 300,
        ]);
        $foreign = VakinhaCampaign::create([
            'tenant_id' => $other->id,
            'title' => 'Acao Alheia',
            'slug' => 'acao-alheia',
            'description' => 'Outra',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
        ]);

        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 80,
            'email' => 'ana.seller@example.com',
            'cpf' => '52998224725',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'vakinha_campaign_id' => $campaign->id,
                'consumer_name' => 'Ana Seller',
                'vakinha_anonymous' => true,
            ],
        ]);
        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'pending',
            'amount' => 25,
            'email' => 'bia.seller@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'vakinha_campaign_id' => $campaign->id,
                'consumer_name' => 'Bia Seller',
            ],
        ]);

        $this->actingAs($seller)
            ->get('/vakinhas/'.$campaign->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Vakinhas/Show')
                ->where('campaign.title', 'Acao Seller')
                ->where('report.raised_amount', 80)
                ->where('report.pending_amount', 25)
                ->where('report.effectiveness', 50)
                ->where('donations.data.0.name', 'Bia Seller')
                ->where('donations.data.1.name', 'Ana Seller')
                ->where('donations.data.1.anonymous', true)
                ->has('donations.data', 2));

        $this->actingAs($seller)
            ->get('/vakinhas/'.$foreign->id)
            ->assertNotFound();

        $donorsCsv = $this->actingAs($seller)
            ->get('/vakinhas/'.$campaign->id.'/doadores.csv')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Ana Seller', $donorsCsv);
        $this->assertStringContainsString('Bia Seller', $donorsCsv);

        $reportCsv = $this->actingAs($seller)
            ->get('/vakinhas/'.$campaign->id.'/relatorio.csv')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Acao Seller', $reportCsv);
        $this->assertStringContainsString('80,00', $reportCsv);

        $this->actingAs($seller)
            ->get('/vakinhas/'.$foreign->id.'/doadores.csv')
            ->assertNotFound();
    }

    public function test_seller_dashboard_includes_vakinha_donation_totals(): void
    {
        $seller = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);

        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 80,
            'email' => 'ana@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'consumer_name' => 'Ana',
                'vakinha_campaign_title' => 'Acao Dash',
                'vakinha_anonymous' => true,
            ],
        ]);
        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 40,
            'email' => 'ana@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'consumer_name' => 'Ana',
                'vakinha_campaign_title' => 'Acao Dash',
            ],
        ]);
        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'pending',
            'amount' => 25,
            'email' => 'bia@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'consumer_name' => 'Bia',
                'vakinha_campaign_title' => 'Acao Dash',
            ],
        ]);
        Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 200,
            'email' => 'produto@example.com',
            'payment_method' => 'pix',
            'metadata' => ['source' => 'checkout'],
        ]);

        $this->actingAs($seller)
            ->get('/dashboard?period=total')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/Index')
                ->where('vakinha_dashboard.total_arrecadado', 120)
                ->where('vakinha_dashboard.doacoes_nao_pagas', 25)
                ->where('vakinha_dashboard.quantidade_geradas', 3)
                ->where('vakinha_dashboard.efetividade', 66.7)
                ->where('vakinha_dashboard.maior_doador.nome', 'Ana')
                ->where('vakinha_dashboard.maior_doador.valor', 120)
                ->where('vakinha_dashboard.maior_doador.quantidade', 2)
                ->where('vakinha_dashboard.maiores_doacoes.0.valor', 80)
                ->where('vakinha_dashboard.maiores_doacoes.0.nome', 'Ana'));
    }

    public function test_vakinha_fee_inherits_pix_when_missing(): void
    {
        Setting::set('merchant_fee_rules', [
            'pix' => ['percent' => 3.5, 'fixed' => 0.4],
            'card' => ['percent' => 0, 'fixed' => 0],
            'boleto' => ['percent' => 0, 'fixed' => 0],
            'withdrawal' => ['percent' => 0, 'fixed' => 0],
        ], null);

        $defaults = EffectiveMerchantFees::platformDefaults();
        $this->assertSame(3.5, $defaults['vakinha']['percent']);
        $this->assertSame(0.4, $defaults['vakinha']['fixed']);
    }

    public function test_public_vakinha_html_shares_campaign_name_for_link_preview(): void
    {
        $seller = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);

        VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Ajuda para o tratamento',
            'slug' => 'ajuda-tratamento',
            'description' => '<p>Pedido de ajuda para o tratamento.</p>',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
        ]);

        $this->get('/vakinha/ajuda-tratamento')
            ->assertOk()
            ->assertSee('property="og:title" content="Ajuda para o tratamento"', false)
            ->assertSee('Pedido de ajuda para o tratamento.', false)
            ->assertInertia(fn ($page) => $page->where('campaign.require_cpf', true));
    }

    public function test_seller_can_hide_cpf_and_donation_does_not_require_it(): void
    {
        $seller = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);

        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Sem CPF',
            'slug' => 'sem-cpf',
            'description' => 'Descricao',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
            'require_cpf' => true,
        ]);

        $this->actingAs($seller)->post('/vakinhas/'.$campaign->id, [
            'title' => 'Sem CPF',
            'description' => 'Descricao',
            'require_cpf' => 0,
        ])->assertRedirect();

        $this->assertFalse((bool) $campaign->fresh()->require_cpf);

        $this->get('/vakinha/sem-cpf')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('campaign.require_cpf', false));

        $mock = Mockery::mock(PaymentService::class);
        $mock->shouldReceive('createPixPayment')
            ->once()
            ->andReturnUsing(function ($order) {
                $order->update(['gateway' => 'fake', 'gateway_id' => 'tx-vakinha-sem-cpf']);

                return [
                    'transaction_id' => 'tx-vakinha-sem-cpf',
                    'gateway' => 'fake',
                    'qrcode' => 'qr-data',
                    'copy_paste' => '00020126580014br.gov.bcb.pix',
                ];
            });
        $this->instance(PaymentService::class, $mock);

        $this->post('/vakinha/sem-cpf/doar', [
            'amount' => 20,
            'name' => 'Maria Doadora',
            'email' => 'maria@example.com',
        ])->assertRedirect();

        $order = Order::query()->where('tenant_id', $seller->id)->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertNull($order->cpf);
    }

    public function test_donor_message_is_public_only_after_payment_and_seller_can_reply_or_delete(): void
    {
        $seller = $this->approvedSeller();
        $other = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);
        VakinhaAccess::setTenantEnabled((int) $other->id, true);

        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Mensagem',
            'slug' => 'acao-mensagem',
            'description' => 'Descricao',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
        ]);

        $mock = Mockery::mock(PaymentService::class);
        $mock->shouldReceive('createPixPayment')->once()->andReturn([
            'transaction_id' => 'tx-msg',
            'gateway' => 'fake',
            'qrcode' => 'qr-data',
            'copy_paste' => '00020126580014br.gov.bcb.pix',
        ]);
        $this->instance(PaymentService::class, $mock);

        $this->post('/vakinha/acao-mensagem/doar', [
            'amount' => 40,
            'name' => 'Maria Doadora',
            'email' => 'maria.mensagem@example.com',
            'cpf' => '52998224725',
            'anonymous' => true,
            'message' => '  <b>Força</b> nessa caminhada.  ',
        ])->assertRedirect();

        $message = VakinhaMessage::query()->where('vakinha_campaign_id', $campaign->id)->first();
        $this->assertNotNull($message);
        $this->assertSame('Força nessa caminhada.', $message->body);
        $this->assertNull($message->published_at);
        $this->assertTrue($message->anonymous);

        $this->get('/vakinha/acao-mensagem')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('messages.total', 0)
                ->has('messages.data', 0));

        $order = Order::query()->findOrFail($message->order_id);
        event(new OrderCompleted($order->fresh()));

        $this->get('/vakinha/acao-mensagem')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('messages.total', 1)
                ->where('messages.data.0.name', 'Anônimo')
                ->where('messages.data.0.body', 'Força nessa caminhada.')
                ->where('messages.data.0.reply', null))
            ->assertDontSee('maria.mensagem@example.com')
            ->assertDontSee('Maria Doadora');

        $this->actingAs($seller)
            ->get('/vakinhas/'.$campaign->id.'?aba=mensagens')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('messages.data.0.name', 'Maria Doadora')
                ->where('messages.data.0.anonymous', true)
                ->where('messages.data.0.body', 'Força nessa caminhada.'));

        $this->actingAs($other)
            ->post('/vakinhas/'.$campaign->id.'/mensagens/'.$message->id.'/resposta', ['body' => 'Obrigado'])
            ->assertNotFound();

        $this->actingAs($seller)
            ->post('/vakinhas/'.$campaign->id.'/mensagens/'.$message->id.'/resposta', ['body' => '  Obrigado pelo carinho.  '])
            ->assertRedirect();

        $this->assertSame('Obrigado pelo carinho.', $message->fresh()->reply_body);

        $this->get('/vakinha/acao-mensagem')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('messages.data.0.reply.body', 'Obrigado pelo carinho.')
                ->where('messages.data.0.reply.author', $seller->name));

        $this->actingAs($seller)
            ->from('/vakinhas/'.$campaign->id.'?aba=mensagens')
            ->post('/vakinhas/'.$campaign->id.'/mensagens/'.$message->id.'/resposta', ['body' => 'De novo'])
            ->assertSessionHasErrors('body');

        $this->actingAs($seller)
            ->delete('/vakinhas/'.$campaign->id.'/mensagens/'.$message->id)
            ->assertRedirect();

        $this->assertNotNull($message->fresh()->hidden_at);
        $this->get('/vakinha/acao-mensagem')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('messages.total', 0));
    }

    public function test_refund_hides_vakinha_message_and_public_list_paginates(): void
    {
        $seller = $this->approvedSeller();
        VakinhaAccess::setTenantEnabled((int) $seller->id, true);
        $campaign = VakinhaCampaign::create([
            'tenant_id' => $seller->id,
            'title' => 'Acao Lista',
            'slug' => 'acao-lista',
            'description' => 'Descricao',
            'status' => VakinhaCampaign::STATUS_ACTIVE,
        ]);

        $order = Order::create([
            'tenant_id' => $seller->id,
            'status' => 'completed',
            'amount' => 30,
            'email' => 'refund@example.com',
            'payment_method' => 'pix',
            'sale_origin' => 'vakinha',
            'metadata' => [
                'source' => 'vakinha',
                'vakinha_campaign_id' => $campaign->id,
                'vakinha_counted' => true,
                'consumer_name' => 'Doador Reembolso',
            ],
        ]);
        $hiddenCandidate = VakinhaMessage::query()->create([
            'vakinha_campaign_id' => $campaign->id,
            'tenant_id' => $seller->id,
            'order_id' => $order->id,
            'donor_name' => 'Doador Reembolso',
            'anonymous' => false,
            'amount' => 30,
            'body' => 'Mensagem reembolsada',
            'published_at' => now(),
        ]);

        VakinhaDonationService::reversePaidDonation($order->fresh());
        $this->assertNotNull($hiddenCandidate->fresh()->hidden_at);

        VakinhaMessage::query()->create([
            'vakinha_campaign_id' => $campaign->id,
            'tenant_id' => $seller->id,
            'donor_name' => 'Ainda nao',
            'amount' => 10,
            'body' => 'Mensagem pendente',
        ]);

        foreach (range(1, 21) as $index) {
            VakinhaMessage::query()->create([
                'vakinha_campaign_id' => $campaign->id,
                'tenant_id' => $seller->id,
                'donor_name' => 'Doador '.$index,
                'amount' => 10,
                'body' => 'Recado '.$index,
                'published_at' => now()->subMinutes($index),
            ]);
        }

        $this->get('/vakinha/acao-lista')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('messages.total', 21)
                ->where('messages.per_page', 20)
                ->has('messages.data', 20)
                ->where('messages.data.0.body', 'Recado 1')
                ->missing('messages.data.20'));

        $this->get('/vakinha/acao-lista?mensagens=2')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('messages.data', 1)
                ->where('messages.data.0.body', 'Recado 21'));

        $this->actingAs($seller)
            ->get('/vakinhas/'.$campaign->id.'?aba=mensagens')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('messages.total', 21));
    }
}
