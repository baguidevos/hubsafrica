<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('selection_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sae_id')->constrained('saes')->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->foreignId('cohort_id')->nullable()->constrained('cohorts')->nullOnDelete();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_name');
            $table->string('status')->default('COMPLETED');
            $table->boolean('reject_remaining')->default(true);
            $table->boolean('send_admission_emails')->default(false);
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->timestamp('admission_emails_dispatched_at')->nullable();
            $table->timestamp('rejection_emails_dispatched_at')->nullable();
            $table->json('unmatched_rows')->nullable();
            $table->timestamps();

            $table->index(['sae_id', 'cohort_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('selection_import_batches');
    }
};
