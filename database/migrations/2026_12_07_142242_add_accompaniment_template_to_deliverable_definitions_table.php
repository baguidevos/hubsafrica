<?php

use App\AccompanimentTemplates\CubeMethodologyTemplate;
use App\AccompanimentTemplates\StartupLoopAfricinnovTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliverable_definitions', function (Blueprint $table): void {
            if (! Schema::hasColumn('deliverable_definitions', 'accompaniment_template_id')) {
                $table->foreignId('accompaniment_template_id')
                    ->nullable()
                    ->after('program_phase_id')
                    ->constrained('accompaniment_templates')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('deliverable_definitions', 'accompaniment_template_name')) {
                $table->string('accompaniment_template_name')
                    ->nullable()
                    ->after('accompaniment_template_id')
                    ->index();
            }
        });

        $this->backfillExistingDeliverableDefinitions();
    }

    public function down(): void
    {
        Schema::table('deliverable_definitions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('accompaniment_template_id');
            $table->dropColumn('accompaniment_template_name');
        });
    }

    private function backfillExistingDeliverableDefinitions(): void
    {
        if (Schema::hasTable('accompaniment_template_deliverables') && Schema::hasTable('accompaniment_templates')) {
            $templateDeliverables = DB::table('accompaniment_template_deliverables')
                ->join('accompaniment_templates', 'accompaniment_templates.id', '=', 'accompaniment_template_deliverables.accompaniment_template_id')
                ->select(
                    'accompaniment_templates.id as template_id',
                    'accompaniment_templates.sae_id',
                    'accompaniment_templates.name as template_name',
                    'accompaniment_template_deliverables.name as deliverable_name',
                    'accompaniment_template_deliverables.target_type',
                )
                ->get();

            foreach ($templateDeliverables as $item) {
                DB::table('deliverable_definitions')
                    ->whereNull('accompaniment_template_name')
                    ->where('sae_id', $item->sae_id)
                    ->where('name', $item->deliverable_name)
                    ->where('target_type', $item->target_type)
                    ->update([
                        'accompaniment_template_id' => $item->template_id,
                        'accompaniment_template_name' => $item->template_name,
                    ]);
            }
        }

        $builtInTemplates = [
            new CubeMethodologyTemplate,
            new StartupLoopAfricinnovTemplate,
        ];

        foreach ($builtInTemplates as $template) {
            $deliverableNames = collect($template->getStartupDeliverables())
                ->merge($template->getProgrammeDeliverables())
                ->pluck('name')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($deliverableNames === []) {
                continue;
            }

            DB::table('deliverable_definitions')
                ->whereNull('accompaniment_template_name')
                ->whereIn('name', $deliverableNames)
                ->update([
                    'accompaniment_template_name' => $template->getTitle(),
                ]);
        }
    }
};
