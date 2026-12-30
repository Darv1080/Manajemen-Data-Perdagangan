<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('raw_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_batch_id')->nullable()->constrained('upload_batches')->nullOnDelete();
            $table->unsignedInteger('source_row_number')->nullable();
            $table->string('reporter_name', 120)->nullable();
            $table->string('partner_name', 120)->nullable();
            $table->string('hs_code', 20)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('trade_type', 20)->nullable();
            $table->decimal('value_usd', 18, 2)->nullable();
            $table->string('source_name', 120)->nullable();
            $table->char('row_fingerprint', 64)->nullable()->index();
            $table->char('business_key_hash', 64)->nullable()->index();
            $table->string('classification', 30)->index(); // new | exact_duplicate | revision | multi_source | invalid
            $table->json('validation_errors')->nullable();
            $table->foreignId('linked_version_id')->nullable()->constrained('trade_record_versions')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_import_rows');
    }
};
