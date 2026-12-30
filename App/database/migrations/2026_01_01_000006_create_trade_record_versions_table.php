<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_record_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_record_id')->constrained('trade_records')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->decimal('value_usd', 18, 2);
            $table->string('status', 30)->index(); // pending_verification | approved | rejected | superseded
            $table->string('change_type', 20)->default('initial'); // initial | revision | resubmission
            $table->text('change_notes')->nullable();
            $table->foreignId('submitted_by')->constrained('users');
            $table->timestamp('submitted_at')->useCurrent();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('upload_batch_id')->nullable()->constrained('upload_batches')->nullOnDelete();
            $table->char('row_fingerprint', 64)->index();
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->unique(['trade_record_id', 'version_number'], 'uq_record_version');
            $table->index(['is_published', 'trade_record_id'], 'idx_trv_published');
        });

        Schema::table('trade_records', function (Blueprint $table) {
            $table->foreign('current_version_id', 'fk_tr_current_version')
                ->references('id')
                ->on('trade_record_versions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('trade_records', function (Blueprint $table) {
                $table->dropForeign('fk_tr_current_version');
            });
        }

        Schema::dropIfExists('trade_record_versions');
    }
};
