<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrintTemplateController extends Controller
{
    private array $keys = ['documents.invoice_footer_text', 'documents.quote_terms_text', 'documents.receipt_copies'];

    public function index(SettingsService $s): Response
    {
        return Inertia::render('Admin/PrintTemplates/Index', ['settings' => $s->forScreen($this->keys)]);
    }

    public function update(Request $request, SettingsService $s): RedirectResponse
    {
        $s->save($request->validate(['values' => ['required', 'array']])['values'], null, $request->user()->id, $this->keys);

        return back()->with('success', 'Document texts saved.');
    }
}
