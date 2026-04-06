<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /** Show the "check your email" notice */
    public function notice()
    {
        if (request()->user()->hasVerifiedEmail()) {
            return redirect()->intended('/dashboard');
        }
        return view('auth.verify-email', ['title' => 'Verify your email']);
    }

    /** Handle the signed verification link */
    public function verify(EmailVerificationRequest $request)
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->fulfill();
            event(new Verified($request->user()));
        }
        return redirect()->intended('/dashboard')->with('status', 'email-verified');
    }

    /** Resend the verification email */
    public function resend(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended('/dashboard');
        }
        $request->user()->sendEmailVerificationNotification();
        return back()->with('status', 'verification-link-sent');
    }
}
