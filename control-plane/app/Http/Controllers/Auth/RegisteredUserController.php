<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\NoUrlInName;
use App\Rules\ValidTurnstileToken;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisteredUserController extends Controller
{
    public function create()
    {
        return view('auth.register', [
            'title' => 'Create account',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', new NoUrlInName],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'accept_terms' => ['accepted'],
            'website' => ['prohibited'],
            'cf-turnstile-response' => [
                Rule::requiredIf(config('services.turnstile.enabled')),
                new ValidTurnstileToken,
            ],
        ]);

        $user = User::query()->create([
            'name'                  => $data['name'],
            'email'                 => $data['email'],
            'password'              => $data['password'],
            'terms_accepted_at'      => now(),
            'privacy_accepted_at'    => now(),
            'legal_accepted_ip'      => $request->ip(),
            'legal_accepted_user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        event(new Registered($user));

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
