<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ofertas Cakto por valor E por nome: a oferta leva o nome do produto do seller,
 * que é o que o comprador vê no checkout da Cakto (Apple Pay, Google Pay, PicPay).
 * label_key = sha1 do nome ('' = ofertas antigas, só por valor).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cakto_offers') || Schema::hasColumn('cakto_offers', 'label_key')) {
            return;
        }

        Schema::table('cakto_offers', function (Blueprint $table) {
            $table->string('label_key', 40)->default('')->after('amount_cents');
        });

        Schema::table('cakto_offers', function (Blueprint $table) {
            $table->dropUnique(['cakto_product_id', 'amount_cents']);
            $table->unique(['cakto_product_id', 'amount_cents', 'label_key'], 'cakto_offers_product_amount_label_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('cakto_offers') || ! Schema::hasColumn('cakto_offers', 'label_key')) {
            return;
        }

        Schema::table('cakto_offers', function (Blueprint $table) {
            $table->dropUnique('cakto_offers_product_amount_label_unique');
        });
        Schema::table('cakto_offers', function (Blueprint $table) {
            $table->dropColumn('label_key');
            $table->unique(['cakto_product_id', 'amount_cents']);
        });
    }
};
