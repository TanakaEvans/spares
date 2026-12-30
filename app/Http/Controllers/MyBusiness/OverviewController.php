<?php

namespace App\Http\Controllers\MyBusiness;

use App\Http\Controllers\Controller;
use App\Services\BackupService;
use App\Services\BranchContext;
use App\Services\OwnerOverviewService;
use App\Services\SetupSteps;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function show(Request $request, OwnerOverviewService $overview, SetupSteps $setup, BackupService $backups): Response
    {
        $period = array_key_exists($request->query('period'), OwnerOverviewService::PERIODS) ? $request->query('period') : 'today';
        $user = $request->user();
        if (app(BranchContext::class)->mayTogether($user)) {
            $request->query->set('branch_id', 'all'); // this page is about the whole business
        }

        return Inertia::render('MyBusiness/Overview', $overview->for($user, $period) + [
            'setup' => $user->mayUse('my-business.setup') ? $setup->progress() : null,
            'backup' => $user->mayUse('admin.health') ? $this->lastBackup($backups) : null,
        ]);
    }

    /** @return array{when:?string,ok:bool} */
    private function lastBackup(BackupService $backups): array
    {
        $at = tenant() ? tenant()->last_backup_at : $backups->latestAt();

        return ['when' => $at?->diffForHumans(), 'ok' => $at !== null && $at->gt(now()->subHours(36))];
    }
}
