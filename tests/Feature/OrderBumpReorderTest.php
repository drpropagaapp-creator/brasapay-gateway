<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\Product;
use App\Models\ProductOrderBump;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

class OrderBumpReorderTest extends TestCase
{
    private function seller(): User
    {
        $seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $seller->forceFill([
            'tenant_id' => $seller->id,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ])->save();

        return $seller->fresh();
    }

    public function test_seller_can_reorder_order_bumps_and_checkout_follows_that_order(): void
    {
        $this->withoutMiddleware([EnsureInstalled::class, ValidateCsrfToken::class]);
        $seller = $this->seller();
        $main = $this->createTestProduct([
            'tenant_id' => $seller->id,
            'name' => 'Principal',
            'is_active' => true,
            'approval_status' => Product::APPROVAL_APPROVED,
        ]);
        $first = $this->createTestProduct(['tenant_id' => $seller->id, 'name' => 'Bump A']);
        $last = $this->createTestProduct(['tenant_id' => $seller->id, 'name' => 'Bump E']);

        $bumpA = ProductOrderBump::create([
            'product_id' => $main->id,
            'target_product_id' => $first->id,
            'title' => 'Primeiro',
            'cta_title' => 'Quero',
            'position' => 1,
        ]);
        $bumpE = ProductOrderBump::create([
            'product_id' => $main->id,
            'target_product_id' => $last->id,
            'title' => 'Último',
            'cta_title' => 'Quero',
            'position' => 2,
        ]);

        $this->actingAs($seller)
            ->postJson(route('produtos.order-bumps.reorder', $main), [
                'ids' => [$bumpE->id, $bumpA->id],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $ordered = $main->fresh()->orderBumps()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([(int) $bumpE->id, (int) $bumpA->id], $ordered);
        $this->assertSame(1, (int) $bumpE->fresh()->position);
        $this->assertSame(2, (int) $bumpA->fresh()->position);
    }

    public function test_reorder_rejects_a_partial_list(): void
    {
        $this->withoutMiddleware([EnsureInstalled::class, ValidateCsrfToken::class]);
        $seller = $this->seller();
        $main = $this->createTestProduct(['tenant_id' => $seller->id, 'name' => 'Principal']);
        $target = $this->createTestProduct(['tenant_id' => $seller->id, 'name' => 'Extra']);
        $bump = ProductOrderBump::create([
            'product_id' => $main->id,
            'target_product_id' => $target->id,
            'title' => 'Único',
            'cta_title' => 'Quero',
            'position' => 1,
        ]);
        $other = $this->createTestProduct(['tenant_id' => $seller->id, 'name' => 'Outro alvo']);
        $second = ProductOrderBump::create([
            'product_id' => $main->id,
            'target_product_id' => $other->id,
            'title' => 'Segundo',
            'cta_title' => 'Quero',
            'position' => 2,
        ]);

        $this->actingAs($seller)
            ->postJson(route('produtos.order-bumps.reorder', $main), [
                'ids' => [$second->id],
            ])
            ->assertStatus(422);

        $this->assertSame(1, (int) $bump->fresh()->position);
        $this->assertSame(2, (int) $second->fresh()->position);
    }
}
