<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * packstub/filament-form-builder 1.6.0+:
 * Ajoute la table form_builder_receipts (garde idempotente).
 */
return new class extends Migration
{
    public function up(): void
    {
        $forms = config('packstub-form-builder.tables.forms', 'form_builder_forms');
        $receipts = config('packstub-form-builder.tables.receipts', 'form_builder_receipts');

        if (Schema::hasTable($receipts)) {
            return;
        }

        Schema::create($receipts, function (Blueprint $table) use ($forms): void {
            $table->id();
            $table->foreignId('form_id')->constrained($forms)->cascadeOnDelete();
            $table->foreignId('share_link_id')->nullable()->index();
            $table->foreignId('user_id')->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->json('files')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['form_id', 'fingerprint']);
            $table->index(['form_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('packstub-form-builder.tables.receipts', 'form_builder_receipts'));
    }
};
