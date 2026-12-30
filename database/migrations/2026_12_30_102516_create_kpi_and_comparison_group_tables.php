<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Before the system was in use, so that every month has weights and groups.
     */
    private const string FIRST_MONTH = '2026-01';

    /**
     * The requirements' weights, by role.
     */
    private const array WEIGHTS = [
        'rep' => ['confirmed_visits' => 30, 'planned_visits' => 20, 'attendance' => 20, 'supervisor_rating' => 20, 'reports_on_time' => 10],
        'supervisor' => ['reps_performance' => 35, 'daily_reports_review' => 25, 'governorates_coverage' => 15, 'reps_visit_quality' => 10, 'tasks_on_time' => 10, 'reports_on_time' => 5],
        'scientific_manager' => ['visit_plan' => 30, 'target_categories' => 20, 'product_plan' => 15, 'all_reps_performance' => 15, 'tasks_on_time' => 10, 'reports_on_time' => 10],
        'sales_manager' => ['sales' => 35, 'collection' => 25, 'new_customers' => 10, 'repeat_orders' => 10, 'own_visits' => 10, 'report_quality' => 5, 'commitment' => 5],
        'agent' => ['sales_target' => 40, 'payments_on_time' => 30, 'active_customers' => 15, 'repeat_orders' => 15],
        'logistics' => ['count_accuracy' => 30, 'items_availability' => 20, 'warehouse_damage' => 15, 'expired_in_warehouse' => 15, 'tasks_on_time' => 10, 'reports_on_time' => 10],
        'warehouse_worker' => ['tasks_on_time' => 60, 'operations_accuracy' => 40],
        'accounting' => ['manual_rating' => 60, 'reports_on_time' => 20, 'tasks_on_time' => 20],
        'monitoring' => ['flag_handling_speed' => 25, 'flag_closing_rate' => 25, 'fewer_repeated_errors' => 15, 'manual_rating' => 25, 'reports_on_time' => 10],
        'legal' => ['document_renewal' => 25, 'response_speed' => 25, 'dispute_handling' => 15, 'manual_rating' => 25, 'reports_on_time' => 10],
        'it' => ['device_requests' => 30, 'security_events' => 20, 'tasks_on_time' => 20, 'manual_rating' => 20, 'reports_on_time' => 10],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('kpi_weight_sets', function (Blueprint $table) {
            $table->id();
            // The key and not the id: the roles are seeded after the migrations.
            $table->string('role_key', 50);
            $table->char('effective_month', 7);
            $table->json('weights');
            $table->timestamps();

            $table->unique(['role_key', 'effective_month']);
        });

        // Only the id, which stays the same from one month to the next.
        Schema::create('comparison_groups', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });

        Schema::create('comparison_group_sets', function (Blueprint $table) {
            $table->id();
            $table->char('effective_month', 7)->unique();
            $table->timestamps();
        });

        Schema::create('comparison_group_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comparison_group_set_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comparison_group_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->json('role_keys');
            $table->decimal('agent_coefficient', 3, 2);

            $table->unique(['comparison_group_set_id', 'comparison_group_id'], 'comparison_group_versions_set_group_unique');
        });

        Schema::create('comparison_group_version_user', function (Blueprint $table) {
            $table->foreignId('comparison_group_version_id')->constrained(indexName: 'comparison_group_version_user_version_foreign')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();

            $table->primary(['comparison_group_version_id', 'user_id']);
        });

        $this->addTheFirstOnes();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comparison_group_version_user');
        Schema::dropIfExists('comparison_group_versions');
        Schema::dropIfExists('comparison_group_sets');
        Schema::dropIfExists('comparison_groups');
        Schema::dropIfExists('kpi_weight_sets');
    }

    /**
     * Here and not in a seeder: the one of the roles runs on every deployment
     * and would undo what the executive changed.
     */
    private function addTheFirstOnes(): void
    {
        $times = ['created_at' => now(), 'updated_at' => now()];

        foreach (self::WEIGHTS as $role => $weights) {
            DB::table('kpi_weight_sets')->insert([
                'role_key' => $role,
                'effective_month' => self::FIRST_MONTH,
                'weights' => json_encode($weights),
                ...$times,
            ]);
        }

        $setId = DB::table('comparison_group_sets')->insertGetId(['effective_month' => self::FIRST_MONTH, ...$times]);
        $groups = ['المندوبون' => ['rep'], 'الإداريون' => array_values(array_diff(array_keys(self::WEIGHTS), ['rep']))];

        foreach ($groups as $name => $roles) {
            DB::table('comparison_group_versions')->insert([
                'comparison_group_set_id' => $setId,
                'comparison_group_id' => DB::table('comparison_groups')->insertGetId($times),
                'name' => $name,
                'role_keys' => json_encode($roles),
                'agent_coefficient' => 1,
            ]);
        }
    }
};
