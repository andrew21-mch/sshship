<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Mail\TeamInvitationMail;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\TeamMember;
use App\Services\PlanLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeamWebController extends Controller
{
    public function index(Request $request)
    {
        $teams = $request->user()->teams();

        return view('teams.index', [
            'title' => 'Teams',
            'teams' => $teams,
        ]);
    }

    public function create()
    {
        return view('teams.create', ['title' => 'Create team']);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $team = Team::create([
            'owner_id' => $request->user()->id,
            'name'     => $data['name'],
            'slug'     => Str::slug($data['name'].'-'.Str::random(4)),
        ]);

        // Add owner as a member
        TeamMember::create([
            'team_id'     => $team->id,
            'user_id'     => $request->user()->id,
            'role'        => TeamMember::ROLE_OWNER,
            'accepted_at' => now(),
        ]);

        // Switch to new team
        $request->user()->update(['current_team_id' => $team->id]);

        return redirect()->route('teams.show', $team)->with('status', 'Team created.');
    }

    public function show(Request $request, Team $team)
    {
        $this->authorizeTeam($request, $team);

        $team->load('members.user', 'owner');

        return view('teams.show', [
            'title'  => $team->name,
            'team'   => $team,
            'myRole' => $request->user()->roleInTeam($team),
            'teamLimits' => PlanLimits::forTeam($team),
        ]);
    }

    public function update(Request $request, Team $team)
    {
        $this->authorizeTeam($request, $team, manage: true);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('teams', 'slug')->ignore($team->id),
            ],
        ]);

        $team->update($data);

        return redirect()->route('teams.show', $team)->with('status', 'Workspace updated.');
    }

    public function invite(Request $request, Team $team): JsonResponse
    {
        $this->authorizeTeam($request, $team, manage: true);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'role'  => ['required', 'in:'.implode(',', [TeamMember::ROLE_ADMIN, TeamMember::ROLE_DEVELOPER, TeamMember::ROLE_VIEWER])],
        ]);

        $token = Str::random(32);

        $member = TeamMember::updateOrCreate(
            ['team_id' => $team->id, 'invite_email' => $data['email']],
            [
                'user_id' => null,
                'role' => $data['role'],
                'invite_token' => $token,
                'invite_expires_at' => now()->addDays(7),
                'accepted_at' => null,
            ],
        );

        $roleLabel = match ($data['role']) {
            TeamMember::ROLE_ADMIN      => 'Admin',
            TeamMember::ROLE_DEVELOPER => 'Developer',
            TeamMember::ROLE_VIEWER    => 'Viewer',
            default                    => $data['role'],
        };

        $inviteUrl = url(route('teams.invite', ['token' => $member->invite_token], false));

        try {
            Mail::to($data['email'])->send(new TeamInvitationMail($team, $member, $roleLabel));
        } catch (\Throwable $e) {
            Log::warning('team.invite.mail_failed', [
                'team_id' => $team->id,
                'email'   => $data['email'],
                'error'   => $e->getMessage(),
            ]);

            AuditLog::record('team.invited', $member, [
                'email'      => $data['email'],
                'role'       => $data['role'],
                'mail_error' => true,
            ], $request->user());

            return response()->json([
                'ok'         => true,
                'mail_sent'  => false,
                'message'    => 'Invite saved, but email could not be sent. Share the link manually.',
                'invite_url' => $inviteUrl,
            ]);
        }

        AuditLog::record('team.invited', $member, [
            'email' => $data['email'],
            'role'  => $data['role'],
        ], $request->user());

        return response()->json([
            'ok'        => true,
            'mail_sent' => true,
            'message'   => "Invitation email sent to {$data['email']}.",
        ]);
    }

    public function inviteLanding(Request $request, string $token)
    {
        $member = $this->pendingInviteForUser($request, $token);
        $member->loadMissing('team');

        return view('teams.invite', [
            'title' => 'Join workspace',
            'team' => $member->team,
            'member' => $member,
        ]);
    }

    public function acceptInvite(Request $request, string $token)
    {
        $member = $this->pendingInviteForUser($request, $token);

        $already = TeamMember::query()
            ->where('team_id', $member->team_id)
            ->where('user_id', $request->user()->id)
            ->whereNotNull('accepted_at')
            ->exists();

        if ($already) {
            // User is already a member; just consume the invite.
            $member->delete();
        } else {
            $member->update([
                'user_id'      => $request->user()->id,
                'invite_token' => null,
                'accepted_at'  => now(),
            ]);
        }

        $request->user()->update(['current_team_id' => $member->team_id]);

        return redirect()->route('teams.show', $member->team_id)->with('status', 'You joined the team.');
    }

    public function removeMember(Request $request, Team $team, TeamMember $member): JsonResponse
    {
        $this->authorizeTeam($request, $team, manage: true);
        abort_if((int) $member->team_id !== (int) $team->id, 404);
        abort_if($member->role === TeamMember::ROLE_OWNER, 403, 'Cannot remove the owner.');

        $member->loadMissing('user');
        if ($member->user && (int) $member->user->current_team_id === (int) $team->id) {
            $member->user->forceFill(['current_team_id' => null])->save();
        }

        $member->delete();

        return response()->json(['ok' => true]);
    }

    private function pendingInviteForUser(Request $request, string $token): TeamMember
    {
        $member = TeamMember::query()
            ->where('invite_token', $token)
            ->whereNull('accepted_at')
            ->firstOrFail();

        abort_if(
            $member->invite_expires_at && $member->invite_expires_at->isPast(),
            410,
            'This invite has expired. Ask for a new invitation.'
        );

        abort_if(
            is_string($member->invite_email)
                && trim($member->invite_email) !== ''
                && strcasecmp($member->invite_email, (string) $request->user()->email) !== 0,
            403,
            'This invite was issued for a different email address.'
        );

        return $member;
    }

    public function switchTeam(Request $request, Team $team)
    {
        $this->authorizeTeam($request, $team);
        $request->user()->update(['current_team_id' => $team->id]);

        AuditLog::record('team.switched', $team, ['name' => $team->name], $request->user());

        return back()->with('status', "Switched to {$team->name}.");
    }

    private function authorizeTeam(Request $request, Team $team, bool $manage = false): void
    {
        $role = $request->user()->roleInTeam($team);
        abort_if($role === null, 404);
        if ($manage) {
            abort_if(! in_array($role, [TeamMember::ROLE_OWNER, TeamMember::ROLE_ADMIN]), 403);
        }
    }
}
