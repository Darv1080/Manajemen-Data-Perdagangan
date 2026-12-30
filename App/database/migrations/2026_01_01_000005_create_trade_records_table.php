<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_country_id')->constrained('countries');
            $table->foreignId('partner_country_id')->constrained('countries');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedSmallInteger('year');
            $table->string('trade_type', 10); // export | import
            $table->foreignId('data_source_id')->constrained('data_sources');
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();

            $table->unique(
                ['reporter_country_id', 'partner_country_id', 'product_id', 'year', 'trade_type', 'data_source_id'],
                'uq_trade_business_key'
            );
            $table->index(['reporter_country_id', 'year', 'trade_type', 'data_source_id'], 'idx_tr_reporter_year_type');
            $table->index(['partner_country_id', 'year'], 'idx_tr_partner_year');
            $table->index(['product_id', 'year'], 'idx_tr_product_year');
            $table->index('current_version_id', 'idx_tr_current_version');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_records');
    }
};
