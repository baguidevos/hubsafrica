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
        Schema::table('coaches', function (Blueprint $table) {
            if (! Schema::hasColumn('coaches', 'can_access_sae_panel')) {
                $table->boolean('can_access_sae_panel')->default(false)->after('is_external');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('coaches', function (Blueprint $table) {
            if (Schema::hasColumn('coaches', 'can_access_sae_panel')) {
                $table->dropColumn('can_access_sae_panel');
            }
        });
    }
};
