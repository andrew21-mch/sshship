Hi {{ $user->name ?: 'there' }},

Your {{ config('app.name', 'StackPilot') }} account was just used to sign in.

When: {{ $loggedInAt }}
Method: {{ $via }}
IP address: {{ $ip }}
Device: {{ $userAgent }}

If this was you, you can ignore this email. If you did not sign in, change your password and enable two-factor authentication in your profile right away.

Account settings: {{ route('profile.show') }}
