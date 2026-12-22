<?php

namespace Tests\Unit;

use App\Models\BrandingSetting;
use App\Services\BrandingEmailData;
use Tests\TestCase;

class BrandingEmailDataTest extends TestCase
{
    public function test_falls_back_to_platform_logo_when_branding_settings_are_empty(): void
    {
        config(['getfy.app_logo' => '/images/logo.png']);

        $data = BrandingEmailData::forTenant(null);

        $this->assertNotNull($data['logo_url']);
        $this->assertStringContainsString('/images/logo.png', (string) $data['logo_url']);
        $this->assertMatchesRegularExpression('#^https?://#i', (string) $data['logo_url']);
    }

    public function test_uses_stored_platform_logo_when_configured(): void
    {
        BrandingSetting::query()->create([
            'tenant_id' => null,
            'data' => ['app_logo' => '/images/logo.png'],
        ]);

        $data = BrandingEmailData::forTenant(null);

        $this->assertNotNull($data['logo_url']);
        $this->assertStringContainsString('/images/logo.png', (string) $data['logo_url']);
        $this->assertMatchesRegularExpression('#^https?://#i', (string) $data['logo_url']);
    }

    public function test_absolute_asset_url_keeps_already_absolute_urls(): void
    {
        $this->assertSame(
            'https://cdn.example.com/logo.png',
            BrandingEmailData::absoluteAssetUrl('https://cdn.example.com/logo.png')
        );
    }
}
