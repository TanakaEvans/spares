<?php

namespace App\Platform\Services;

use App\Models\Branch;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\User;
use App\Platform\Models\Business;
use App\Platform\Models\UsageSnapshot;
use App\Services\Health\HealthRunService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Counts for limits and health. Never figures, names or prices. */
class UsageService
{
    /** Branches and people only: quick enough for a page. */
    public function people(Business $business): void
    {
        $counts = $business->within(fn () => ['branches' => Branch::where('status', 'active')->count(), 'users' => User::where('status', 'active')->where('is_support', false)->count()]);
        $latest = UsageSnapshot::where('business_id', $business->id)->latest('taken_on')->first();
        $latest ? $latest->update($counts) : UsageSnapshot::create($counts + ['business_id' => $business->id, 'taken_on' => now()->startOfDay()]);
    }

    public function snapshot(Business $business): UsageSnapshot
    {
        $counts = $business->within(fn () => [
            'branches' => Branch::where('status', 'active')->count(),
            'users' => User::where('status', 'active')->where('is_support', false)->count(),
            'parts' => Part::count(),
            'documents_month' => SalesDocument::where('created_at', '>=', now()->startOfMonth())->count(),
            'storage_mb' => (int) ceil(collect(File::allFiles(storage_path()))->sum(fn ($f) => $f->getSize()) / 1048576),
            'last_activity_at' => collect([SalesDocument::max('created_at'), DB::table('audit_logs')->max('created_at')])->filter()->max(),
            'health' => app(HealthRunService::class)->runAndPersist('scheduled')->overall,
        ]);
        $business->update(['last_health' => $counts['health']]);

        return UsageSnapshot::updateOrCreate(['business_id' => $business->id, 'taken_on' => now()->startOfDay()], $counts);
    }
}
