<?php

use Illuminate\Support\Facades\Schedule;
Schedule::call(fn () => \App\Models\Invitation::where('expires_at', '<', now()->subDays(7))->delete())->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
