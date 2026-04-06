<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="font-family: system-ui, sans-serif; line-height: 1.5; color: #1e293b; max-width: 560px; margin: 0 auto; padding: 24px;">
    <h1 style="font-size: 20px; margin: 0 0 16px;">Team invitation</h1>
    <p style="margin: 0 0 16px;">You have been invited to join the workspace <strong>{{ $team->name }}</strong> on StackPilot as <strong>{{ $roleLabel }}</strong>.</p>
    @php $inviteUrl = url(route('teams.invite', ['token' => $member->invite_token], false)); @endphp
    <p style="margin: 0 0 24px;">
        <a href="{{ $inviteUrl }}" style="display: inline-block; background: #10b981; color: #020617; text-decoration: none; padding: 10px 20px; border-radius: 8px; font-weight: 600;">Accept invitation</a>
    </p>
    <p style="margin: 0; font-size: 13px; color: #64748b;">If the button does not work, copy this link into your browser:<br><span style="word-break: break-all;">{{ $inviteUrl }}</span></p>
    <p style="margin: 24px 0 0; font-size: 12px; color: #94a3b8;">This link is personal. If you did not expect this email, you can ignore it.</p>
</body>
</html>
