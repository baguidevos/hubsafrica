<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        // 1. Replace destructive ON DELETE CASCADE with ON DELETE SET NULL on optional FKs
        $this->ensureForeignKeyDeleteRule('enrollments', 'project_id', 'projects', 'set null');
        $this->ensureForeignKeyDeleteRule('deliverable_submissions', 'project_id', 'projects', 'set null');
        $this->ensureForeignKeyDeleteRule('indicator_entries', 'project_id', 'projects', 'set null');
        $this->ensureForeignKeyDeleteRule('indicator_entries', 'enrollment_id', 'enrollments', 'set null');

        // 2. Defensively clean up any orphaned references before adding missing FKs
        if (Schema::hasTable('form_builder_forms') && Schema::hasTable('saes')) {
            DB::table('form_builder_forms')
                ->whereNotNull('sae_id')
                ->whereNotIn('sae_id', DB::table('saes')->select('id'))
                ->update(['sae_id' => null]);
        }

        if (Schema::hasTable('form_builder_submissions') && Schema::hasTable('users')) {
            DB::table('form_builder_submissions')
                ->whereNotNull('user_id')
                ->whereNotIn('user_id', DB::table('users')->select('id'))
                ->update(['user_id' => null]);
        }

        if (Schema::hasTable('form_unlocks') && Schema::hasTable('form_builder_forms')) {
            DB::table('form_unlocks')
                ->whereNotIn('form_id', DB::table('form_builder_forms')->select('id'))
                ->delete();
        }

        if (Schema::hasTable('form_unlocks') && Schema::hasTable('form_builder_submissions')) {
            DB::table('form_unlocks')
                ->whereNotNull('submission_id')
                ->whereNotIn('submission_id', DB::table('form_builder_submissions')->select('id'))
                ->update(['submission_id' => null]);
        }

        if (Schema::hasTable('form_attempts') && Schema::hasTable('form_builder_forms')) {
            DB::table('form_attempts')
                ->whereNotIn('form_id', DB::table('form_builder_forms')->select('id'))
                ->delete();
        }

        // 3. Add missing foreign key constraints on form tables (idempotent)
        $this->ensureForeignKeyDeleteRule('form_builder_forms', 'sae_id', 'saes', 'set null');
        $this->ensureForeignKeyDeleteRule('form_builder_submissions', 'user_id', 'users', 'set null');
        $this->ensureForeignKeyDeleteRule('form_unlocks', 'form_id', 'form_builder_forms', 'cascade');
        $this->ensureForeignKeyDeleteRule('form_unlocks', 'submission_id', 'form_builder_submissions', 'set null');
        $this->ensureForeignKeyDeleteRule('form_attempts', 'form_id', 'form_builder_forms', 'cascade');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        $this->dropForeignKeyIfExists('form_attempts', 'form_id');
        $this->dropForeignKeyIfExists('form_unlocks', 'form_id');
        $this->dropForeignKeyIfExists('form_unlocks', 'submission_id');
        $this->dropForeignKeyIfExists('form_builder_submissions', 'user_id');
        $this->dropForeignKeyIfExists('form_builder_forms', 'sae_id');

        $this->ensureForeignKeyDeleteRule('indicator_entries', 'project_id', 'projects', 'cascade');
        $this->ensureForeignKeyDeleteRule('indicator_entries', 'enrollment_id', 'enrollments', 'cascade');
        $this->ensureForeignKeyDeleteRule('deliverable_submissions', 'project_id', 'projects', 'cascade');
        $this->ensureForeignKeyDeleteRule('enrollments', 'project_id', 'projects', 'cascade');
    }

    private function ensureForeignKeyDeleteRule(
        string $tableName,
        string $column,
        string $referencedTable,
        string $onDeleteRule,
    ): void {
        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, $column) || ! Schema::hasTable($referencedTable)) {
            return;
        }

        $existingForeignKey = $this->findForeignKeyForColumn($tableName, $column);

        if (
            $existingForeignKey !== null
            && $existingForeignKey['foreign_table'] === $referencedTable
            && strtolower((string) $existingForeignKey['on_delete']) === strtolower($onDeleteRule)
        ) {
            return;
        }

        if ($existingForeignKey !== null && $existingForeignKey['name'] !== null) {
            Schema::table($tableName, function (Blueprint $table) use ($existingForeignKey): void {
                $table->dropForeign($existingForeignKey['name']);
            });
        }

        Schema::table($tableName, function (Blueprint $table) use ($column, $referencedTable, $onDeleteRule): void {
            $constraint = $table->foreign($column)
                ->references('id')
                ->on($referencedTable);

            if ($onDeleteRule === 'set null') {
                $constraint->nullOnDelete();
            } elseif ($onDeleteRule === 'cascade') {
                $constraint->cascadeOnDelete();
            }
        });
    }

    private function dropForeignKeyIfExists(string $tableName, string $column): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        $existingForeignKey = $this->findForeignKeyForColumn($tableName, $column);

        if ($existingForeignKey === null || $existingForeignKey['name'] === null) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($existingForeignKey): void {
            $table->dropForeign($existingForeignKey['name']);
        });
    }

    /**
     * @return array{name: string|null, columns: list<string>, foreign_schema: string|null, foreign_table: string, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}|null
     */
    private function findForeignKeyForColumn(string $tableName, string $column): ?array
    {
        foreach (Schema::getForeignKeys($tableName) as $foreignKey) {
            if ($foreignKey['columns'] === [$column]) {
                return $foreignKey;
            }
        }

        return null;
    }
};
