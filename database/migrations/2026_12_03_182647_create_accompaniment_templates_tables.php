<?php

use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableTarget;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accompaniment_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sae_id')->constrained('saes')->cascadeOnDelete();
            $table->foreignId('level_id')->nullable()->constrained('levels')->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->string('badge')->nullable();
            $table->unsignedSmallInteger('duration_weeks')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_public')->default(false);
            $table->timestamps();

            $table->unique(['sae_id', 'slug']);
            $table->index(['sae_id', 'level_id']);
            $table->index(['is_public', 'is_active']);
        });

        Schema::create('accompaniment_template_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accompaniment_template_id')
                ->constrained('accompaniment_templates', indexName: 'acc_tpl_phases_tpl_fk')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('name');
            $table->unsignedSmallInteger('duration_weeks')->nullable();
            $table->text('description')->nullable();
            $table->text('objectives')->nullable();
            $table->text('passing_criteria')->nullable();
            $table->timestamps();

            $table->index(['accompaniment_template_id', 'position'], 'acc_tpl_phases_tpl_pos_idx');
        });

        Schema::create('accompaniment_template_deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accompaniment_template_id')
                ->constrained('accompaniment_templates', indexName: 'acc_tpl_deliv_tpl_fk')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('phase_position')->nullable();
            $table->string('target_type')->default(DeliverableTarget::STARTUP->value);
            $table->string('responsible_role')->default(DeliverableResponsibleRole::FONDATEUR->value);
            $table->unsignedSmallInteger('sequence_order')->default(1);
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('max_score')->default(100);
            $table->unsignedSmallInteger('passing_score')->default(70);
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->timestamps();

            $table->index(['accompaniment_template_id', 'phase_position'], 'acc_tpl_deliv_tpl_phase_idx');
        });

        Schema::create('accompaniment_template_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accompaniment_template_id')
                ->constrained('accompaniment_templates', indexName: 'acc_tpl_crit_tpl_fk')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('weight')->default(20);
            $table->unsignedSmallInteger('max_score')->default(100);
            $table->timestamps();

            $table->index(['accompaniment_template_id', 'position'], 'acc_tpl_crit_tpl_pos_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accompaniment_template_criteria');
        Schema::dropIfExists('accompaniment_template_deliverables');
        Schema::dropIfExists('accompaniment_template_phases');
        Schema::dropIfExists('accompaniment_templates');
    }
};
