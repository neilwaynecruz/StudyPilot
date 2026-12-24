<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_preferences', function (Blueprint $table): void {
            $table->unsignedSmallInteger('daily_new_cards_limit')->default(20)->after('flexibility_reserve_percent');
            $table->unsignedSmallInteger('daily_review_limit')->default(60)->after('daily_new_cards_limit');
            $table->unsignedTinyInteger('estimated_minutes_per_card')->default(1)->after('daily_review_limit');
        });
    }

    public function down(): void
    {
        Schema::table('study_preferences', function (Blueprint $table): void {
            $table->dropColumn([
                'daily_new_cards_limit',
                'daily_review_limit',
                'estimated_minutes_per_card',
            ]);
        });
    }
};
