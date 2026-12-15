<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\ApiApplication;
use App\Models\MedDispute;
use App\Models\Order;
use App\Models\TeamRole;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SellerInfractionReportTest extends TestCase
{
    public function test_seller_sees_infractions_from_every_acquirer_in_the_account(): void
    {
        if (! Schema::hasTable('med_disputes')) {
            $this->markTestSkipped('med_disputes table');
        }

        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();

        $seller = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ]);
        $seller->forceFill(['tenant_id' => $seller->id])->save();
        $product = $this->createTestProduct(['tenant_id' => (int) $seller->id]);

        $openOrder = $this->order($seller, $product->id, 'disputed', 'pushinpay', '2026-12-10 12:00:00');
        $paidOrder = $this->order($seller, $product->id, 'completed', 'cajupay', '2026-12-11 12:00:00');
        $canceledOrder = $this->order($seller, $product->id, 'cancelled', 'stripe', '2026-12-12 12:00:00');
        $wonOrder = $this->order($seller, $product->id, 'completed', 'cajupay', '2026-11-08 12:00:00');

        $this->dispute($openOrder, MedDispute::STATUS_OPEN, MedDispute::PARTY_TENANT, 1998, '2026-12-10 15:00:00');
        $this->dispute($canceledOrder, MedDispute::STATUS_CANCELLED, MedDispute::PARTY_TENANT, 500, '2026-12-12 15:00:00');
        $this->dispute($wonOrder, MedDispute::STATUS_RESOLVED_WON, MedDispute::PARTY_TENANT, 800, '2026-11-08 15:00:00');

        $other = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ]);
        $other->forceFill(['tenant_id' => $other->id])->save();
        $otherProduct = $this->createTestProduct(['tenant_id' => (int) $other->id]);
        $foreign = $this->order($other, $otherProduct->id, 'disputed', 'pushinpay', '2026-12-01 12:00:00');
        $this->dispute($foreign, MedDispute::STATUS_OPEN, MedDispute::PARTY_TENANT, 9000, '2026-12-01 15:00:00');

        $apiApp = ApiApplication::create([
            'tenant_id' => $seller->id,
            'name' => 'API PIX',
            'slug' => ApiApplication::SLUG_GLOBAL_PIX_API,
            'api_key_hash' => ApiApplication::hashApiKey('infracoes-test'),
            'is_active' => true,
        ]);
        $hidden = $this->order($seller, $product->id, 'disputed', 'pushinpay', '2026-12-20 12:00:00', [
            'payment_method' => 'pix',
            'api_application_id' => $apiApp->id,
            'metadata' => ['source' => 'api'],
        ]);
        $this->dispute($hidden, MedDispute::STATUS_OPEN, MedDispute::PARTY_PLATFORM, 1000, '2026-12-20 15:00:00');

        $this->actingAs($seller)
            ->get(route('relatorios.infracoes', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Relatorios/Infracoes')
                ->where('summary.recebidos', 3)
                ->where('summary.ganhos', 1)
                ->where('summary.perdidos', 0)
                ->where('summary.pendentes', 1)
                ->where('summary.canceladas', 1)
                ->where('summary.pago', 4)
                ->where('summary.cancelado', 1)
                ->where('summary.processadas', 5)
                ->where('summary.percentual', 60)
                ->where('summary.retido_cents', 1998)
                ->where('months.10.ganhos', 1)
                ->where('months.11.recebidos', 2)
                ->where('months.11.pago', 3)
                ->where('months.11.percentual', 50)
                ->where('acquirers', function ($rows) {
                    $slugs = collect($rows)->pluck('slug')->all();

                    return in_array('pushinpay', $slugs, true)
                        && in_array('cajupay', $slugs, true)
                        && in_array('stripe', $slugs, true);
                }));

        $this->actingAs($seller)
            ->get(route('relatorios.infracoes', ['year' => 2026, 'gateway' => 'pushinpay']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.recebidos', 1)
                ->where('summary.pendentes', 1)
                ->where('summary.pago', 2)
                ->where('summary.processadas', 2)
                ->where('summary.retido_cents', 1998));

        $csv = $this->actingAs($seller)
            ->get(route('relatorios.infracoes.export', ['year' => 2026]));
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Dezembro', $body);
        $this->assertStringContainsString('50,00', $body);
        $this->assertNotNull($paidOrder->id);
    }

    public function test_team_member_without_reports_permission_is_forbidden(): void
    {
        $this->withoutMiddleware(EnsureInstalled::class);

        $owner = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ]);
        $owner->forceFill(['tenant_id' => $owner->id])->save();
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
            ->get(route('relatorios.infracoes'))
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function order(User $seller, int $productId, string $status, string $gateway, string $createdAt, array $extra = []): Order
    {
        $order = Order::create(array_merge([
            'tenant_id' => (int) $seller->id,
            'user_id' => $seller->id,
            'product_id' => $productId,
            'status' => $status,
            'amount' => 20,
            'email' => 'med@example.com',
            'payment_method' => 'pix',
            'gateway' => $gateway,
        ], $extra));
        $order->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $order;
    }

    private function dispute(Order $order, string $status, string $party, int $amountCents, string $openedAt): void
    {
        MedDispute::create([
            'order_id' => $order->id,
            'tenant_id' => (int) $order->tenant_id,
            'responsible_party' => $party,
            'cajupay_dispute_id' => 'report-'.$order->id.'-'.$status,
            'status' => $status,
            'amount_cents' => $amountCents,
            'opened_at' => $openedAt,
        ]);
    }
}
