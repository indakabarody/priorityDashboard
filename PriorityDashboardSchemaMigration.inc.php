<?php
/**
 * @file PriorityDashboardSchemaMigration.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityDashboardSchemaMigration
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database schema migration for the Priority Dashboard plugin.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityDashboardSchemaMigration extends Migration
{
    /**
     * Run the database migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Capsule::schema()->hasTable('priority_articles')) {
            Capsule::schema()->create('priority_articles', function (Blueprint $table) {
                $table->bigIncrements('priority_article_id');
                $table->bigInteger('context_id');
                $table->bigInteger('submission_id');
                $table->string('token_hash', 64);
                $table->string('token_seed', 64);
                $table->smallInteger('is_active')->default(1);
                $table->text('internal_note')->nullable();
                $table->text('author_note')->nullable();
                $table->smallInteger('is_turnitin_waiting')->default(0);
                $table->dateTime('turnitin_waiting_since')->nullable();
                $table->dateTime('turnitin_revision_received_at')->nullable();
                $table->smallInteger('enrolled_stage_id')->default(1);
                $table->smallInteger('enrolled_round')->default(0);
                $table->bigInteger('enrolled_by');
                $table->dateTime('enrolled_at');
                $table->dateTime('completed_at')->nullable();
                $table->dateTime('updated_at')->nullable();

                $table->unique(['submission_id'], 'priority_articles_submission_unique');
                $table->unique(['token_hash'], 'priority_articles_token_hash_unique');
                $table->index(['context_id', 'is_active'], 'priority_articles_context_active_idx');
                $table->index(['enrolled_at'], 'priority_articles_enrolled_at_idx');
            });
        }

        if (!Capsule::schema()->hasTable('priority_sla_config')) {
            Capsule::schema()->create('priority_sla_config', function (Blueprint $table) {
                $table->bigIncrements('sla_config_id');
                $table->bigInteger('context_id');
                $table->string('stage_key', 40);
                $table->integer('min_days')->default(0);
                $table->integer('target_days')->default(0);
                $table->string('day_type', 16)->default('working');
                $table->smallInteger('has_sla')->default(1);

                $table->unique(['context_id', 'stage_key'], 'priority_sla_config_context_stage_unique');
            });
        }

        if (!Capsule::schema()->hasTable('priority_stage_log')) {
            Capsule::schema()->create('priority_stage_log', function (Blueprint $table) {
                $table->bigIncrements('stage_log_id');
                $table->bigInteger('submission_id');
                $table->string('stage_key', 40);
                $table->integer('round')->default(0);
                $table->integer('sub_round')->default(0);
                $table->dateTime('started_at')->nullable();
                $table->dateTime('due_at')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->dateTime('paused_since')->nullable();
                $table->integer('paused_days')->default(0);
                $table->integer('net_days')->default(0);
                $table->integer('target_days')->default(0);
                $table->string('day_type', 16)->default('working');
                $table->string('sla_status', 32)->default('pending');
                $table->smallInteger('is_manual_transition')->default(0);

                $table->index(['submission_id'], 'priority_stage_log_submission_idx');
                $table->unique(['submission_id', 'stage_key', 'round', 'sub_round'], 'priority_stage_log_unique');
            });
        }

        if (!Capsule::schema()->hasTable('priority_activity_log')) {
            Capsule::schema()->create('priority_activity_log', function (Blueprint $table) {
                $table->bigIncrements('activity_log_id');
                $table->bigInteger('submission_id');
                $table->string('event_type', 64);
                $table->string('source_key', 128);
                $table->string('message_key', 128);
                $table->text('message_params')->nullable();
                $table->bigInteger('actor_user_id')->nullable();
                $table->dateTime('occurred_at');

                $table->index(['submission_id', 'occurred_at'], 'priority_activity_log_sub_time_idx');
                $table->unique(['submission_id', 'source_key'], 'priority_activity_log_source_unique');
            });
        }

        if (!Capsule::schema()->hasTable('priority_reminders')) {
            Capsule::schema()->create('priority_reminders', function (Blueprint $table) {
                $table->bigIncrements('reminder_id');
                $table->bigInteger('context_id');
                $table->bigInteger('submission_id');
                $table->bigInteger('stage_log_id')->nullable();
                $table->string('reminder_type', 40);
                $table->string('reference_date', 10);
                $table->bigInteger('sent_to_user_id')->nullable();
                $table->dateTime('sent_at');
                $table->bigInteger('acknowledged_by')->nullable();
                $table->dateTime('acknowledged_at')->nullable();
                $table->text('action_note')->nullable();

                $table->index(['context_id', 'reminder_type'], 'priority_reminders_context_type_idx');
                $table->index(['submission_id', 'stage_log_id'], 'priority_reminders_sub_stage_idx');
            });
        }

        if (!Capsule::schema()->hasTable('priority_holidays')) {
            Capsule::schema()->create('priority_holidays', function (Blueprint $table) {
                $table->bigIncrements('holiday_id');
                $table->bigInteger('context_id')->default(0);
                $table->date('holiday_date');
                $table->string('description', 255);

                $table->unique(['context_id', 'holiday_date'], 'priority_holidays_context_date_unique');
            });
        }

        if (!Capsule::schema()->hasTable('priority_user_access')) {
            Capsule::schema()->create('priority_user_access', function (Blueprint $table) {
                $table->bigIncrements('access_id');
                $table->bigInteger('context_id');
                $table->bigInteger('user_id');
                $table->bigInteger('assigned_by');
                $table->dateTime('assigned_at');

                $table->unique(['context_id', 'user_id'], 'priority_user_access_unique');
                $table->index(['user_id'], 'priority_user_access_user_idx');
            });
        }

        if (!Capsule::schema()->hasTable('priority_access_logs')) {
            Capsule::schema()->create('priority_access_logs', function (Blueprint $table) {
                $table->bigIncrements('access_log_id');
                $table->bigInteger('context_id')->default(0);
                $table->bigInteger('target_user_id')->nullable();
                $table->bigInteger('actor_user_id')->nullable();
                $table->string('action_type', 40);
                $table->string('ip_address', 45)->nullable();
                $table->string('request_uri', 255)->nullable();
                $table->dateTime('created_at');

                $table->index(['context_id', 'created_at'], 'priority_access_logs_ctx_date_idx');
            });
        }

        if (!Capsule::schema()->hasTable('priority_access_attempts')) {
            Capsule::schema()->create('priority_access_attempts', function (Blueprint $table) {
                $table->bigIncrements('attempt_id');
                $table->bigInteger('submission_id')->nullable();
                $table->string('token_hash_prefix', 16);
                $table->string('ip_address', 45);
                $table->smallInteger('is_success')->default(0);
                $table->dateTime('attempted_at');

                $table->index(['ip_address', 'token_hash_prefix', 'attempted_at'], 'priority_attempts_rate_idx');
                $table->index(['attempted_at'], 'priority_attempts_retention_idx');
            });
        }
    }

    /**
     * Reverse the database migrations.
     *
     * @return void
     */
    public function down()
    {
        $tables = ['priority_access_attempts', 'priority_access_logs', 'priority_user_access', 'priority_holidays', 'priority_reminders', 'priority_activity_log', 'priority_stage_log', 'priority_sla_config', 'priority_articles'];
        foreach ($tables as $tableName) {
            Capsule::schema()->dropIfExists($tableName);
        }
    }
}
