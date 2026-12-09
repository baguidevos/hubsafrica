<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $formsTable = config('packstub-form-builder.tables.forms', 'form_builder_forms');

        if (! Schema::hasTable($formsTable) || Schema::hasColumn($formsTable, 'user_id')) {
            return;
        }

        Schema::table($formsTable, function (Blueprint $table): void {
            $table->foreignId('user_id')
                ->nullable()
                ->index()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        $formsTable = config('packstub-form-builder.tables.forms', 'form_builder_forms');

        if (! Schema::hasTable($formsTable) || ! Schema::hasColumn($formsTable, 'user_id')) {
            return;
        }

        Schema::table($formsTable, function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
