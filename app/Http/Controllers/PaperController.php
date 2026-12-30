<?php

namespace App\Http\Controllers;

use App\Models\DocumentSend;
use App\Services\DocumentIdentityService;
use App\Services\DocumentPaper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;

/** What a customer or supplier sees who opens the link we sent. No login: the address itself is the key. */
class PaperController extends Controller
{
    public function __construct(private readonly DocumentPaper $paper, private readonly DocumentIdentityService $identity) {}

    public function show(string $token): Response
    {
        [$send, $of] = $this->open($token);

        return $this->page($send, $of, $token);
    }

    public function pdf(string $token): Response
    {
        [$send, $of] = $this->open($token);
        if (! $of) {
            return $this->page(null, null, $token);
        }
        $pdf = $this->paper->pdf($send->kind, $of)->stream("{$send->number}.pdf");
        DocumentSend::whereKey($send->id)->increment('times_opened', 1, $send->opened_at ? [] : ['opened_at' => now()]);

        return $pdf->withHeaders($this->quiet());
    }

    /** @return array{0: ?DocumentSend, 1: ?Model} */
    private function open(string $token): array
    {
        $send = DocumentSend::where('token', $token)->first();
        $of = $send?->works() ? $this->paper->find($send->kind, $send->document_id) : null;

        return [$of ? $send : null, $of];
    }

    private function page(?DocumentSend $send, ?Model $of, string $token): Response
    {
        $who = $this->identity->for($of?->branch_id ?? $of?->jobCard?->branch_id ?? null);

        return response()->view('papers.show', [
            'company' => ($who['trading_name'] ?? null) ?: ($who['name'] ?? ''), 'phone' => $who['phone'] ?? null, 'token' => $token,
            'title' => $send ? DocumentPaper::KINDS[$send->kind][0].($send->kind === 'statement' ? '' : " {$send->number}") : null, 'until' => $send?->expires_at,
        ], $send ? 200 : 410)->withHeaders($this->quiet());
    }

    private function quiet(): array
    {
        return ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
    }
}
