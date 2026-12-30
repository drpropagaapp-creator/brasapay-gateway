<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Services\SellerIntegrationVisibility;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CallsMcpTools;
use Tests\TestCase;

class McpRateLimitTest extends TestCase
{
    use CallsMcpTools;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureInstalled::class, ValidateCsrfToken::class]);
        Cache::flush();
        Cache::forget('setting.global.'.SellerIntegrationVisibility::settingKey(SellerIntegrationVisibility::MCP));
    }

    public function test_a_long_import_fits_and_the_limit_tells_the_ai_to_wait_and_repeat(): void
    {
        $seller = $this->makeSeller();
        $token = $this->enableMcp($seller);
        for ($i = 0; $i < 240; $i++) {
            $this->rpc($token, 'ping');
        }

        $blocked = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 77, 'method' => 'ping'], ['Authorization' => 'Bearer '.$token]);
        $blocked->assertStatus(429)->assertJsonPath('id', 77);
        $this->assertGreaterThan(0, (int) $blocked->headers->get('Retry-After'));
        $this->assertStringContainsString('repita o mesmo pedido', (string) $blocked->json('error.message'));

        // O limite é por conta: a de outro vendedor continua livre.
        $this->rpc($this->enableMcp($this->makeSeller()), 'ping');
    }

    public function test_requests_without_a_token_keep_the_lower_limit(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        }
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(429);
    }
}
