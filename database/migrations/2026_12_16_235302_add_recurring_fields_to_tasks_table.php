<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (!Schema::hasColumn('tasks', 'recurring_schedule_id')) {
                $table->foreignId('recurring_schedule_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('recurring_schedules')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('tasks', 'occurrence_date')) {
                $table->date('occurrence_date')
                    ->nullable()
                    ->after('recurring_schedule_id')
                    ->index();
            }

            if (!Schema::hasColumn('tasks', 'is_cancelled')) {
                $table->boolean('is_cancelled')
                    ->default(false)
                    ->after('is_completed')
                    ->index();
            }

            $table->index(['user_id', 'recurring_schedule_id', 'occurrence_date'], 'tasks_user_rule_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex('tasks_user_rule_date_idx');

            if (Schema::hasColumn('tasks', 'is_cancelled')) {
                $table->dropColumn('is_cancelled');
            }

            if (Schema::hasColumn('tasks', 'occurrence_date')) {
                $table->dropColumn('occurrence_date');
            }

            if (Schema::hasColumn('tasks', 'recurring_schedule_id')) {
                $table->dropConstrainedForeignId('recurring_schedule_id');
            }
        });
    }
};
    