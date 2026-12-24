<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PruneDemoAccounts extends Command
{
    protected $signature = 'demo:prune {--hours=24 : Delete temporary demo accounts older than this many hours}';

    protected $description = 'Safely remove expired ephemeral demo workspaces (@studypilot.local)';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours);

        // Strictly scoped to ephemeral @studypilot.local accounts so real and seeded dev users are never touched
        $expired = User::query()
            ->where('email', 'like', 'demo-%@studypilot.local')
            ->where('created_at', '<', $cutoff)
            ->get();

        $count = 0;
        foreach ($expired as $user) {
            $user->tokens()->delete();
            $user->delete();
            $count++;
        }

        $this->info("Pruned {$count} expired demo account(s).");

        return self::SUCCESS;
    }
}
