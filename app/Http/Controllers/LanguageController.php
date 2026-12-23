<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLanguage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|JsonResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(array_keys(SetLanguage::LANGUAGES))]])['locale'];
        $request->user()?->update(['locale' => $locale]);

        return ($request->expectsJson() ? response()->json(['locale' => $locale]) : back())->withCookie(cookie()->forever(SetLanguage::COOKIE, $locale));
    }
}
