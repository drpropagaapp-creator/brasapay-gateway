<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vakinha_campaigns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('title');
            $table->string('slug', 120)->unique();
            $table->text('description');
            $table->string('image')->nullable();
            $table->decimal('goal_amount', 12, 2)->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('suggested_amounts')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->decimal('raised_amount', 12, 2)->default(0);
            $table->unsignedInteger('donations_count')->default(0);
            $table->timestamps();
        });

        // SQLite de testes: pedidos de Vakinha nascem sem produto.
        if (Schema::getConnection()->getDriverName() === 'sqlite'
            && Schema::hasTable('orders')
            && Schema::hasColumn('orders', 'product_id')) {
            try {
                Schema::table('orders', function (Blueprint $table) {
                    $table->unsignedBigInteger('product_id')->nullable()->change();
                });
            } catch (\Throwable) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->string('product_id', 36)->nullable()->change();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vakinha_campaigns');
    }
};
