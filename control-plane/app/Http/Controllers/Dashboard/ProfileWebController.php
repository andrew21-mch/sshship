<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ProfileWebController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        return view('profile.show', [
            'title'  => 'My profile',
            'user'   => $user,
            'usage'  => PlanLimits::for($user)->usageSummary(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'alert_email' => ['nullable', 'email', 'max:255'],
            'infra_email_enabled' => ['sometimes', 'boolean'],
            'infra_email_digest_minutes' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'weekly_report_email_enabled' => ['sometimes', 'boolean'],
            'login_alert_email_enabled' => ['sometimes', 'boolean'],
            'ui_theme' => ['sometimes', 'in:light,dark,system'],
        ]);

        $data['alert_email'] = filled($data['alert_email'] ?? null)
            ? strtolower(trim((string) $data['alert_email']))
            : null;
        $data['infra_email_enabled'] = $request->boolean('infra_email_enabled');
        $data['weekly_report_email_enabled'] = $request->boolean('weekly_report_email_enabled');
        $data['login_alert_email_enabled'] = $request->boolean('login_alert_email_enabled');
        if (! array_key_exists('ui_theme', $data)) {
            unset($data['ui_theme']);
        }

        $user->fill($data)->save();

        return back()->with('status', 'Profile updated.');
    }

    public function updateTheme(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'ui_theme' => ['required', 'in:light,dark,system'],
        ]);

        $user->forceFill(['ui_theme' => $data['ui_theme']])->save();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'ui_theme' => $user->ui_theme]);
        }

        return back()->with('status', 'Theme updated.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update(['password' => Hash::make($data['password'])]);
        $request->user()->tokens()->delete();

        return back()->with('status', 'Password updated.');
    }
}
