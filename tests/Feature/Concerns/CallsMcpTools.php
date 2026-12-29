<?php

namespace Tests\Feature\Concerns;

use App\Http\Middleware\EnsureInstalled;
use App\Models\Product;
use App\Models\User;
use App\Services\SellerIntegrationVisibility;
use App\Support\WebhookUrlValidator;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

trait CallsMcpTools
{
    protected function setUpMcp(): void
    {
        $this->withoutMiddleware([EnsureInstalled::class, ValidateCsrfToken::class, ThrottleRequests::class]);
        Cache::forget('setting.global.'.SellerIntegrationVisibility::settingKey(SellerIntegrationVisibility::MCP));
        Storage::fake('public');
        WebhookUrlValidator::setDnsResolver(static fn (string $host): array => str_contains($host, 'interno')
            ? ['10.0.0.5']
            : ['93.184.216.34']);
    }

    protected function tearDownMcp(): void
    {
        WebhookUrlValidator::setDnsResolver(null);
    }

    protected function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    protected function pdf(string $text = 'aula'): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Title (".$text.") >>\nendobj\ntrailer\n<< >>\n%%EOF\n";
    }

    /**
     * @return array{download_url: string, file_id: string, mime_type: string, file_name: string}
     */
    protected function attachment(string $name, string $mime): array
    {
        return [
            'download_url' => 'https://files.example.com/'.rawurlencode($name).'?sig=abc',
            'file_id' => 'file_'.md5($name),
            'mime_type' => $mime,
            'file_name' => $name,
        ];
    }

    protected function makeSeller(): User
    {
        $seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $seller->forceFill([
            'tenant_id' => $seller->id,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ])->save();

        return $seller->fresh();
    }

    protected function memberProduct(User $seller, string $name = 'Curso'): Product
    {
        return $this->createTestProduct([
            'tenant_id' => $seller->id,
            'name' => $name,
            'type' => Product::TYPE_AREA_MEMBROS,
            'approval_status' => Product::APPROVAL_APPROVED,
            'is_active' => true,
        ]);
    }

    protected function enableMcp(User $seller): string
    {
        SellerIntegrationVisibility::setTenantMode(
            SellerIntegrationVisibility::MCP,
            (int) $seller->id,
            SellerIntegrationVisibility::MODE_ENABLED
        );

        return (string) $this->actingAs($seller)->postJson(route('integrations.mcp.store'))->assertCreated()->json('token');
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function rpc(string $token, string $method, array $params = [])
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => $params,
        ], ['Authorization' => 'Bearer '.$token])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected function tool(string $token, string $name, array $arguments, bool $expectError = false): array
    {
        $response = $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        $text = (string) $response->json('result.content.0.text');
        $this->assertSame($expectError, (bool) $response->json('result.isError'), $text);

        return json_decode($text, true);
    }
}
