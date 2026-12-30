<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Platform\Services\TwoStep;
use App\Services\AuditLogService;
use Illuminate\Console\Command;

/** The last way back in for an owner who lost both the phone and the recovery codes. */
class TwoStepOff extends Command
{
    protected $signature = 'people:two-step-off {username}';

    protected $description = 'Let one person sign in with the password only. First make sure it is really them';

    public function handle(TwoStep $twoStep, AuditLogService $audit): int
    {
        $user = User::where('username', $this->argument('username'))->where('is_support', false)->first();
        if (! $user?->two_factor_confirmed_at) {
            $this->error($user ? 'This person does not use a code from the phone.' : 'There is nobody with that username.');

            return self::FAILURE;
        }
        $twoStep->forget($user);
        $audit->record('user.two_step_off', $user, note: 'Switched off on the server');
        $this->info("{$user->name} can sign in with the password only.");

        return self::SUCCESS;
    }
}
