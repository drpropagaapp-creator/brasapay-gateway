<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vakinha_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vakinha_campaign_id')->index();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('order_id')->nullable()->unique();
            $table->string('donor_name');
            $table->boolean('anonymous')->default(false);
            $table->decimal('amount', 12, 2)->default(0);
            $table->text('body');
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('hidden_at')->nullable();
            $table->text('reply_body')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vakinha_messages');
    }
};
