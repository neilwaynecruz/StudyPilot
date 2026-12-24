<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('program')->nullable()->after('email');
            $table->string('semester')->default('1st Semester 2026-2027')->after('program');
            $table->unsignedSmallInteger('weekly_study_goal_hours')->default(15)->after('semester');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['program', 'semester', 'weekly_study_goal_hours']);
        });
    }
};
