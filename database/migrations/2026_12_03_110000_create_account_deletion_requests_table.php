<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedido de encerramento da conta pelo próprio seller (exigência do Google Play e da App Store).
 *
 * O pedido não apaga nada sozinho: num gateway, a conta só pode ser excluída depois de zerar saldo, saques e
 * disputas. A equipe da plataforma conclui a exclusão (PlatformAdminDeletionService) e os registros financeiros
 * ficam guardados pelo prazo legal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('account_deletion_requests')) {
            return;
        }

        Schema::create('account_deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('status', 16)->default('pending')->index();
            $table->text('reason')->nullable();
            $table->string('source', 16)->default('web');
            $table->timestamp('requested_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_requests');
    }
};
