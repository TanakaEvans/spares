<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Models\DocumentSend;
use App\Models\User;
use App\Services\BranchContext;
use App\Services\DocumentPaper;
use App\Services\DocumentSender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Send window of every paper. Answers in JSON: the window opens on top of any screen. */
class DocumentSendController extends Controller
{
    public function __construct(private readonly DocumentPaper $paper, private readonly DocumentSender $sender, private readonly BranchContext $branches) {}

    public function prepare(Request $request, string $kind, int $id): JsonResponse
    {
        $of = $this->find($request->user(), $kind, $id);
        $to = $this->sender->to($kind, $of);
        $known = $to && ! ($to->is_walk_in ?? false);

        return response()->json([
            'text' => $this->sender->text($kind, $of), 'name' => $known ? $to->name : null, 'phone' => $known ? $to->phone : null, 'email' => $known ? $to->email : null, 'links' => $this->sender->linksWork(),
            'before' => DocumentSend::where('kind', $kind)->where('document_id', $id)->with('user:id,name')->latest('id')->limit(5)->get()->map->row(),
        ]);
    }

    public function store(Request $request, string $kind, int $id): JsonResponse
    {
        $of = $this->find($request->user(), $kind, $id);
        $data = $request->validate(['channel' => ['required', 'in:whatsapp,email,copy'], 'to' => ['nullable', 'required_unless:channel,copy', 'string', 'max:150'], 'text' => ['required', 'string', 'max:3000']],
            ['to.required_unless' => 'Type the number or address first.']);
        try {
            $sent = $this->sender->send($kind, $of, $data['channel'], $data['to'] ?? null, $data['text'], $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->userMessage()], 422);
        }

        return response()->json(['whatsapp' => $sent['whatsapp'], 'text' => $sent['text']]);
    }

    public function stop(Request $request, DocumentSend $send): JsonResponse
    {
        $this->find($request->user(), $send->kind, $send->document_id);
        $this->sender->stop($send);

        return response()->json(['ok' => true]);
    }

    /** The paper, when this person may print it, in a branch where they work. */
    private function find(User $user, string $kind, int $id): Model
    {
        abort_unless(isset(DocumentPaper::KINDS[$kind]), 404);
        abort_unless($user->mayUse(DocumentPaper::KINDS[$kind][1]), 403);
        $of = $this->paper->find($kind, $id) ?? abort(404);
        $branch = $kind === 'estimate' ? $of->jobCard->branch_id : ($of->branch_id ?? null);
        $mine = $this->branches->reachable();
        abort_if($branch && $mine !== null && ! in_array((int) $branch, $mine, true), 403);

        return $of;
    }
}
