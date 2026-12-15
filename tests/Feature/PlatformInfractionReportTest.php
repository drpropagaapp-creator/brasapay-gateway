<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\MedDispute;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlatformInfractionReportTest extends TestCase
{
    public function test_admin_sees_platform_rate_and_alerts_accounts_above_two_percent(): void
    {
        if (! Schema::hasTable('med_disputes')) {
            $this->markTestSkipped('med_disputes table');
        }

        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();

        $year = (int) now()->year;
        $admin = User::factory()->create([
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);

        $alta = $this->seller('Marina Alta', 'alta@example.com');
        $baixa = $this->seller('Marina Baixa', 'baixa@example.com');
        $altaProduct = $this->createTestProduct(['tenant_id' => (int) $alta->id]);
        $baixaProduct = $this->createTestProduct(['tenant_id' => (int) $baixa->id]);

        $open = $this->order($alta, (int) $altaProduct->id, 'disputed', $year.'-12-10 12:00:00');
        $this->dispute($open, MedDispute::STATUS_OPEN, 2500, $year.'-12-10 15:00:00');
        for ($i = 0; $i < 9; $i++) {
            $this->order($alta, (int) $altaProduct->id, 'completed', $year.'-12-11 12:00:00');
        }

        $won = $this->order($baixa, (int) $baixaProduct->id, 'completed', $year.'-11-08 12:00:00');
        $this->dispute($won, MedDispute::STATUS_RESOLVED_WON, 800, $year.'-11-08 15:00:00');
        for ($i = 0; $i < 49; $i++) {
            $this->order($baixa, (int) $baixaProduct->id, 'completed', $year.'-11-09 12:00:00');
        }

        $this->actingAs($admin)
            ->get(route('plataforma.disputas.infracoes', ['year' => $year]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Platform/MedDisputes/Infracoes')
                ->where('platform.recebidos', 2)
                ->where('platform.ganhos', 1)
                ->where('platform.pendentes', 1)
                ->where('platform.perdidos', 0)
                ->where('platform.processadas', 60)
                ->where('platform.percentual', 3.33)
                ->where('platform.retido_cents', 2500)
                ->where('summary.percentual', 3.33)
                ->where('months.11.recebidos', 1)
                ->where('months.10.ganhos', 1)
                ->has('alerts', 1)
                ->where('alerts.0.email', 'alta@example.com')
                ->where('alerts.0.alerta', true)
                ->where('alerts.0.percentual', 10)
                ->has('sellers', 2)
                ->where('sellers.0.email', 'alta@example.com')
                ->where('sellers.1.email', 'baixa@example.com')
                ->where('sellers.1.percentual', 2)
                ->where('sellers.1.alerta', false));

        $this->actingAs($admin)
            ->get(route('plataforma.disputas.infracoes', ['year' => $year, 'name' => 'alta']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('platform.percentual', 3.33)
                ->where('summary.recebidos', 1)
                ->where('summary.processadas', 10)
                ->where('summary.percentual', 10)
                ->has('sellers', 1)
                ->where('sellers.0.name', 'Marina Alta')
                ->has('alerts', 1));

        $this->actingAs($admin)
            ->get(route('plataforma.disputas.infracoes', ['year' => $year, 'email' => 'BAIXA@EXAMPLE.COM']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('platform.percentual', 3.33)
                ->where('summary.percentual', 2)
                ->has('alerts', 0)
                ->where('sellers.0.alerta', false));
    }

    public function test_seller_cannot_open_platform_infraction_report(): void
    {
        $this->withoutMiddleware(EnsureInstalled::class);

        $seller = $this->seller('Seller', 'seller-infracoes@example.com');

        $this->actingAs($seller)
            ->get(route('plataforma.disputas.infracoes'))
            ->assertForbidden();
    }

    private function seller(string $name, string $email): User
    {
        $seller = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role' => User::ROLE_INFOPRODUTOR,
        ]);
        $seller->forceFill(['tenant_id' => $seller->id])->save();

        return $seller;
    }

    private function order(User $seller, int $productId, string $status, string $createdAt): Order
    {
        $order = Order::create([
            'tenant_id' => (int) $seller->id,
            'user_id' => $seller->id,
            'product_id' => $productId,
            'status' => $status,
            'amount' => 20,
            'email' => 'comprador@example.com',
            'payment_method' => 'pix',
            'gateway' => 'cajupay',
        ]);
        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $order;
    }

    private function dispute(Order $order, string $status, int $amountCents, string $openedAt): void
    {
        MedDispute::create([
            'order_id' => $order->id,
            'tenant_id' => (int) $order->tenant_id,
            'responsible_party' => MedDispute::PARTY_PLATFORM,
            'cajupay_dispute_id' => 'platform-report-'.$order->id,
            'status' => $status,
            'amount_cents' => $amountCents,
            'opened_at' => $openedAt,
        ]);
    }
}
