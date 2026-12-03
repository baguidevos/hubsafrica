<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<int, string> */
    private array $saeStatusTables = [
        'accompaniment_tool_access_requests',
        'accompaniment_tool_payments',
        'application_evaluations',
        'coaching_sessions',
        'coach_assignments',
        'cohort_phases',
        'deliverable_submissions',
        'evaluations',
        'form_unlocks',
        'indicators',
        'sae_users',
    ];

    public function up(): void
    {
        $this->ensureIndexExists('audit_logs', ['entity', 'entity_id'], 'audit_logs_entity_entity_id_index');

        foreach ($this->saeStatusTables as $tableName) {
            $this->ensureIndexExists($tableName, ['sae_id', 'status'], "{$tableName}_sae_id_status_index");
        }

        $this->dropIndexIfExists('documents', 'documents_documentable_type_documentable_id_index');
    }

    public function down(): void
    {
        $this->ensureIndexExists('documents', ['documentable_type', 'documentable_id'], 'documents_documentable_type_documentable_id_index');

        foreach ($this->saeStatusTables as $tableName) {
            $this->dropIndexIfExists($tableName, "{$tableName}_sae_id_status_index");
        }

        $this->dropIndexIfExists('audit_logs', 'audit_logs_entity_entity_id_index');
    }

    /**
     * @param  list<string>  $columns
     */
    private function ensureIndexExists(string $tableName, array $columns, string $indexName): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        foreach ($columns as $column) {
            if (! Schema::hasColumn($tableName, $column)) {
                return;
            }
        }

        if (Schema::hasIndex($tableName, $indexName) || Schema::hasIndex($tableName, $columns)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
            $table->index($columns, $indexName);
        });
    }

    private function dropIndexIfExists(string $tableName, string $indexName): void
    {
        if (! Schema::hasTable($tableName) || ! Schema::hasIndex($tableName, $indexName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
            $table->dropIndex($indexName);
        });
    }
};
