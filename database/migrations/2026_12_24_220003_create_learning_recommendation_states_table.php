<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_recommendation_states', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('recommendation_key', 80);
            $table->string('status', 24);
            $table->timestamp('acted_at');
            $table->timestamp('cooldown_until')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'recommendation_key'], 'rec_state_user_key_unique');
            $table->index(['user_id', 'status', 'cooldown_until'], 'rec_state_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_recommendation_states');
    }
};
