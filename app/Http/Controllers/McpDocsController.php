<?php

namespace App\Http\Controllers;

use App\Services\Mcp\McpCatalogService;
use App\Services\Mcp\McpFinanceService;
use App\Services\Mcp\McpMembersService;
use App\Services\Mcp\McpSalesService;
use App\Services\Mcp\McpSellerMoneyService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Documentação pública do MCP do vendedor (/docs/mcp).
 * A lista de ferramentas sai das mesmas definições que o servidor MCP entrega à IA,
 * então a documentação nunca fica desatualizada.
 */
class McpDocsController extends Controller
{
    public function __invoke(
        McpCatalogService $catalog,
        McpSalesService $sales,
        McpMembersService $members,
        McpFinanceService $finance,
        McpSellerMoneyService $sellerMoney,
    ): Response {
        $groups = [
            ['title' => 'Catálogo e funil', 'tools' => $catalog->toolDefinitions()],
            ['title' => 'Vendas', 'tools' => $sales->toolDefinitions()],
            ['title' => 'Área de membros e alunos', 'tools' => $members->toolDefinitions()],
            ['title' => 'Financeiro', 'tools' => array_merge($finance->toolDefinitions(), $sellerMoney->toolDefinitions())],
        ];

        $out = [];
        foreach ($groups as $group) {
            $tools = [];
            foreach ($group['tools'] as $tool) {
                $name = (string) ($tool['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $schema = is_array($tool['inputSchema'] ?? null) ? $tool['inputSchema'] : [];
                $props = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
                $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
                $params = [];
                foreach ($props as $key => $def) {
                    $def = is_array($def) ? $def : [];
                    $params[] = [
                        'name' => (string) $key,
                        'type' => is_string($def['type'] ?? null) ? $def['type'] : (is_array($def['type'] ?? null) ? implode(' | ', $def['type']) : 'object'),
                        'required' => in_array($key, $required, true),
                        'description' => (string) ($def['description'] ?? ''),
                    ];
                }
                $tools[] = [
                    'name' => $name,
                    'description' => (string) ($tool['description'] ?? ''),
                    'params' => $params,
                ];
            }
            if ($tools !== []) {
                $out[] = ['title' => $group['title'], 'tools' => $tools];
            }
        }

        return Inertia::render('Docs/Mcp', [
            'serverUrl' => url('/mcp'),
            'toolGroups' => $out,
            'pageTitle' => 'BrasaPay MCP',
            'docSubtitle' => 'Conecte sua IA à conta',
            'layoutFullWidth' => true,
            'publicMode' => true,
        ]);
    }
}
