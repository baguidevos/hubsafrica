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
        Schema::create('selection_import_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('selection_import_batches')->cascadeOnDelete();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->string('outcome');
            $table->string('previous_status')->nullable();
            $table->string('matched_by')->nullable();
            $table->integer('imported_score')->nullable();
            $table->text('imported_comment')->nullable();
            $table->timestamp('email_notified_at')->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'application_id']);
            $table->index(['batch_id', 'outcome', 'email_notified_at'], 'selection_items_batch_outcome_notified_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('selection_import_items');
    }
};
