<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\User;
use Tests\TestCase;

class SellerDefenseGuideTest extends TestCase
{
    public function test_seller_opens_the_defense_guide_with_the_platform_name(): void
    {
        $this->withoutMiddleware(EnsureInstalled::class);
        $this->withoutVite();
        config(['getfy.app_name' => 'Stacker']);

        $seller = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ]);
        $seller->forceFill(['tenant_id' => $seller->id])->save();

        $this->actingAs($seller)
            ->get(route('disputas.defense-guide'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Disputas/GuiaDefesa')
                ->where('platform_name', 'Stacker'));
    }
}
