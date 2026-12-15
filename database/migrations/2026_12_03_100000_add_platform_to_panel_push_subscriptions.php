<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App da BrasaPay nas lojas: o aparelho do app (Android ou iPhone) vira uma inscrição de push com provider "app".
 * O token do aparelho fica em fcm_token (Android: token do FCM; iPhone: código do aparelho na Apple, APNs).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('panel_push_subscriptions', 'platform')) {
            return;
        }

        Schema::table('panel_push_subscriptions', function (Blueprint $table) {
            $table->string('platform', 16)->nullable()->after('provider');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('panel_push_subscriptions', 'platform')) {
            return;
        }

        Schema::table('panel_push_subscriptions', function (Blueprint $table) {
            $table->dropColumn('platform');
        });
    }
};
