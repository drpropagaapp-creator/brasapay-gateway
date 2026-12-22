<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('api_applications')) {
            return;
        }

        // No BrasaPay a coluna já existe (2026_11_12_010000) e guarda revogações reais:
        // repetir o backfill abaixo reativaria chaves revogadas e aplicações desligadas.
        if (Schema::hasColumn('api_applications', 'legacy_key_active')) {
            return;
        }

        Schema::table('api_applications', function (Blueprint $table) {
            $table->boolean('legacy_key_active')->default(true)->after('is_active');
        });

        // O toggle da chave principal gravava em is_active e desligava a aplicação inteira.
        DB::table('api_applications')->update([
            'legacy_key_active' => DB::raw('is_active'),
        ]);
        DB::table('api_applications')->update([
            'is_active' => true,
        ]);
    }

    public function down(): void
    {
        // A coluna pertence à migração 2026_11_12_010000.
    }
};
