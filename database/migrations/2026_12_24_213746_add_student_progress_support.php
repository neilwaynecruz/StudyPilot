<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('milestones_started_at')->nullable();
            $table->boolean('milestone_celebrations')->default(true);
            $table->boolean('onboarding_dismissed')->default(false);
        });

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->uuid('focus_session_id')->nullable();
            $table->unique(['user_id', 'focus_session_id']);
        });

        Schema::create('weekly_study_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->unsignedSmallInteger('goal_minutes');
            $table->timestamp('reached_at')->nullable();
            $table->unique(['user_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_study_goals');

        Schema::table('study_sessions', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'focus_session_id']);
            $table->dropColumn('focus_session_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['milestones_started_at', 'milestone_celebrations', 'onboarding_dismissed']);
        });
    }
};
