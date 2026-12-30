<?php

namespace App\Platform\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class ConsoleProps
{
    public function share(Request $request): array
    {
        $user = Auth::guard('platform')->user();

        return [
            'me' => $user ? $user->only('name', 'role') + ['pages' => collect(array_keys(Route::getRoutes()->getRoutesByName()))
                ->filter(fn ($n) => str_starts_with($n, 'platform.console.'))->map(fn ($n) => substr($n, 17))->filter(fn ($n) => $user->may($n))->values()] : null,
            'flash' => collect(['success', 'error', 'link', 'recovery_codes'])->mapWithKeys(fn ($k) => [$k => $request->session()->get($k)])->all(),
        ];
    }
}
