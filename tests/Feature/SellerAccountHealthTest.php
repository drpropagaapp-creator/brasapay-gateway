<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\ApiApplication;
use App\Models\MedDispute;
use App\Models\Order;
use App\Models\TeamRole;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SellerAccountHealthTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_healthy_pix_account_scores_100_and_hides_platform_api_disputes(): void
    {
        if (! Schema::hasTable('med_disputes')) {
            $this->markTestSkipped('med_disputes table');
        }

        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();
        Carbon::setTestNow('2026-12-15 15:00:00');

        $seller = $this->seller('Saudavel');
        $product = $this->createTestProduct(['tenant_id' => (int) $seller->id]);
        for ($i = 0; $i < 11; $i++) {
            $this->order($seller, (int) $product->id, 'completed', 'pix', '2026-12-10 12:00:00');
        }
        $this->order($seller, (int) $product->id, 'pending', 'pix', '2026-12-11 12:00:00');
        $this->order($seller, (int) $product->id, 'pending', 'pix', '2026-12-11 13:00:00');
        $this->order($seller, (int) $product->id, 'completed', 'credit_card', '2026-12-12 12:00:00');

        $apiApp = ApiApplication::create([
            'tenant_id' => $seller->id,
            'name' => 'API PIX',
            'slug' => ApiApplication::SLUG_GLOBAL_PIX_API,
            'api_key_hash' => ApiApplication::hashApiKey('saude-test'),
            'is_active' => true,
        ]);
        $hiddenOrder = $this->order($seller, (int) $product->id, 'disputed', 'pix', '2026-12-12 12:00:00', [
            'api_application_id' => $apiApp->id,
            'metadata' => ['source' => 'api'],
        ]);
        $this->dispute($hiddenOrder, MedDispute::STATUS_OPEN, MedDispute::PARTY_PLATFORM, '2026-12-12 15:00:00');

        $this->actingAs($seller)
            ->get(route('relatorios.saude'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Relatorios/Saude')
                ->where('history.score', 100)
                ->where('history.level', 'healthy')
                ->where('history.all_within_limit', true)
                ->where('history.med.disputes', 0)
                ->where('history.med.paid', 12)
                ->where('history.med.rate', 0)
                ->where('history.conversion.generated', 14)
                ->where('history.conversion.paid', 12)
                ->where('history.conversion.rate', 85.71)
                ->where('recent.score', 100)
                ->where('recent_versus_history', 'same'));
    }

    public function test_med_above_eight_percent_zeroes_the_score(): void
    {
        if (! Schema::hasTable('med_disputes')) {
            $this->markTestSkipped('med_disputes table');
        }

        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();

        $seller = $this->seller('Critico');
        $product = $this->createTestProduct(['tenant_id' => (int) $seller->id]);
        $disputed = $this->order($seller, (int) $product->id, 'disputed', 'pix', '2026-12-10 12:00:00');
        $this->dispute($disputed, MedDispute::STATUS_OPEN, MedDispute::PARTY_TENANT, '2026-12-10 15:00:00');
        for ($i = 0; $i < 9; $i++) {
            $this->order($seller, (int) $product->id, 'completed', 'pix', '2026-12-10 12:00:00');
        }

        $this->actingAs($seller)
            ->get(route('relatorios.saude'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('history.med.rate', 10)
                ->where('history.med.within_limit', false)
                ->where('history.score', 0)
                ->where('history.level', 'critical'));
    }

    public function test_high_return_rate_costs_25_points_when_med_stays_inside_the_limit(): void
    {
        if (! Schema::hasTable('med_disputes')) {
            $this->markTestSkipped('med_disputes table');
        }

        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();

        $seller = $this->seller('Devolucao');
        $product = $this->createTestProduct(['tenant_id' => (int) $seller->id]);
        for ($i = 0; $i < 100; $i++) {
            $this->order($seller, (int) $product->id, 'completed', 'pix', '2026-12-01 12:00:00');
        }
        $lostOrder = $this->order($seller, (int) $product->id, 'refunded', 'pix', '2026-12-02 12:00:00');
        $this->dispute($lostOrder, MedDispute::STATUS_RESOLVED_LOST, MedDispute::PARTY_TENANT, '2026-12-02 15:00:00');

        $this->actingAs($seller)
            ->get(route('relatorios.saude'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('history.med.rate', 0.99)
                ->where('history.med.within_limit', true)
                ->where('history.returns.rate', 100)
                ->where('history.returns.penalty', 25)
                ->where('history.score', 75)
                ->where('history.level', 'healthy')
                ->where('history.all_within_limit', false));
    }

    public function test_low_conversion_costs_points(): void
    {
        if (! Schema::hasTable('med_disputes')) {
            $this->markTestSkipped('med_disputes table');
        }

        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();

        $seller = $this->seller('Conversao');
        $product = $this->createTestProduct(['tenant_id' => (int) $seller->id]);
        for ($i = 0; $i < 3; $i++) {
            $this->order($seller, (int) $product->id, 'completed', 'pix', '2026-12-10 12:00:00');
        }
        for ($i = 0; $i < 7; $i++) {
            $this->order($seller, (int) $product->id, 'pending', 'pix', '2026-12-10 12:00:00');
        }

        $this->actingAs($seller)
            ->get(route('relatorios.saude'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('history.conversion.rate', 30)
                ->where('history.conversion.within_limit', false)
                ->where('history.conversion.penalty', 10)
                ->where('history.score', 90));
    }

    public function test_dispute_older_than_60_days_changes_history_only(): void
    {
        if (! Schema::hasTable('med_disputes')) {
            $this->markTestSkipped('med_disputes table');
        }

        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();
        Carbon::setTestNow('2026-12-15 15:00:00');

        $seller = $this->seller('Janela');
        $product = $this->createTestProduct(['tenant_id' => (int) $seller->id]);
        for ($i = 0; $i < 10; $i++) {
            $old = $this->order($seller, (int) $product->id, 'completed', 'pix', '2026-09-01 12:00:00');
            if ($i === 0) {
                $this->dispute($old, MedDispute::STATUS_OPEN, MedDispute::PARTY_TENANT, '2026-09-01 15:00:00');
            }
        }
        for ($i = 0; $i < 10; $i++) {
            $this->order($seller, (int) $product->id, 'completed', 'pix', '2026-12-10 12:00:00');
        }

        $this->actingAs($seller)
            ->get(route('relatorios.saude'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('history.med.disputes', 1)
                ->where('history.med.paid', 20)
                ->where('history.med.rate', 5)
                ->where('history.score', 46)
                ->where('history.level', 'risk')
                ->where('recent.med.disputes', 0)
                ->where('recent.score', 100)
                ->where('recent.level', 'healthy')
                ->where('recent_versus_history', 'above'));
    }

    public function test_team_member_without_reports_permission_is_forbidden(): void
    {
        $this->withoutMiddleware(EnsureInstalled::class);

        $owner = $this->seller('Dono');
        $role = TeamRole::create([
            'tenant_id' => $owner->id,
            'name' => 'Sem relatórios',
            'permissions' => [
                'dashboard.view' => true,
                'relatorios.view' => false,
            ],
        ]);
        $member = User::factory()->create([
            'role' => User::ROLE_TEAM,
            'tenant_id' => $owner->id,
            'team_role_id' => $role->id,
        ]);

        $this->actingAs($member)
            ->get(route('relatorios.saude'))
            ->assertForbidden();
    }

    private function seller(string $name): User
    {
        $seller = User::factory()->create([
            'name' => $name,
            'role' => User::ROLE_INFOPRODUTOR,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ]);
        $seller->forceFill(['tenant_id' => $seller->id])->save();

        return $seller;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function order(User $seller, int $productId, string $status, string $method, string $createdAt, array $extra = []): Order
    {
        $order = Order::create(array_merge([
            'tenant_id' => (int) $seller->id,
            'user_id' => $seller->id,
            'product_id' => $productId,
            'status' => $status,
            'amount' => 20,
            'email' => 'saude@example.com',
            'payment_method' => $method,
            'gateway' => 'cajupay',
        ], $extra));
        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $order;
    }

    private function dispute(Order $order, string $status, string $party, string $openedAt): void
    {
        MedDispute::create([
            'order_id' => $order->id,
            'tenant_id' => (int) $order->tenant_id,
            'responsible_party' => $party,
            'cajupay_dispute_id' => 'saude-'.$order->id.'-'.$status,
            'status' => $status,
            'amount_cents' => 2000,
            'opened_at' => $openedAt,
        ]);
    }
}
