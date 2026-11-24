<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function switch(Request $request, string $locale)
    {
        abort_unless(in_array($locale, SetLocale::supported(), true), 404);

        if ($user = $request->user()) {
            $user->forceFill(['locale' => $locale])->save();
        }

        $back = url()->previous();
        // Only bounce back to our own site.
        if (! is_string($back) || ! str_starts_with($back, url('/'))) {
            $back = url('/');
        }

        return redirect($back)->withCookie(cookie()->forever(SetLocale::COOKIE, $locale));
    }
}
