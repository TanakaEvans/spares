<?php

namespace App\Http\Controllers\MyBusiness;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogService;
use App\Services\MyDataExport;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The business's own records, to take away at any time. Works for a closed shop too. */
class MyDataController extends Controller
{
    public function show(MyDataExport $export): Response
    {
        return Inertia::render('MyBusiness/Data', [
            'lists' => count($export->tables()),
            'before' => AuditLog::where('action', 'data.downloaded')->with('user:id,name')->latest('id')->limit(5)->get()
                ->map(fn ($l) => ['id' => $l->id, 'when' => $l->created_at->toIso8601String(), 'by' => $l->user?->name]),
        ]);
    }

    public function download(MyDataExport $export, AuditLogService $audit): BinaryFileResponse
    {
        set_time_limit(300);
        $file = $export->build();
        $audit->record('data.downloaded', note: 'Everything was downloaded');

        return response()->download($file, 'my-business-'.now()->format('Y-m-d').'.zip')->deleteFileAfterSend();
    }
}
