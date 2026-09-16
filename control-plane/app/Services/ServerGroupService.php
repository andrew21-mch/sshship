<?php

namespace App\Services;

use App\Models\ServerGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServerGroupService
{
    /**
     * @return Builder<ServerGroup>
     */
    public function queryForUser(User $user, ?int $teamId = null): Builder
    {
        $teamId ??= $user->current_team_id;

        return ServerGroup::query()
            ->where('user_id', $user->id)
            ->where(function (Builder $q) use ($teamId) {
                if ($teamId) {
                    $q->where('team_id', $teamId);
                } else {
                    $q->whereNull('team_id');
                }
            })
            ->orderBy('name');
    }

    public function create(User $user, string $name): ServerGroup
    {
        $name = $this->normalizeName($name);
        $this->assertUnique($user, $name);

        return ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => $user->current_team_id,
            'name' => $name,
        ]);
    }

    public function rename(ServerGroup $group, string $name): ServerGroup
    {
        $name = $this->normalizeName($name);
        $owner = $group->user;
        if ($owner) {
            $this->assertUnique($owner, $name, $group->id, $group->team_id);
        }
        $group->name = $name;
        $group->save();

        return $group;
    }

    public function delete(ServerGroup $group): void
    {
        DB::transaction(function () use ($group) {
            $group->servers()->update(['server_group_id' => null]);
            $group->delete();
        });
    }

    /**
     * Resolve a group id from form input, optionally creating a new named group.
     *
     * @param  array{server_group_id?: mixed, server_group_name?: mixed}  $data
     */
    public function resolveGroupId(User $user, array $data, ?int $teamId = null): ?int
    {
        $teamId ??= $user->current_team_id;
        $newName = isset($data['server_group_name']) && is_string($data['server_group_name'])
            ? trim($data['server_group_name'])
            : '';

        if ($newName !== '') {
            return $this->findOrCreate($user, $newName, $teamId)->id;
        }

        if (! array_key_exists('server_group_id', $data)) {
            return null;
        }

        $raw = $data['server_group_id'];
        if ($raw === null || $raw === '' || $raw === '0' || $raw === 0) {
            return null;
        }

        $id = (int) $raw;
        $group = $this->queryForUser($user, $teamId)->whereKey($id)->first();
        if (! $group) {
            throw ValidationException::withMessages([
                'server_group_id' => 'That group was not found.',
            ]);
        }

        return $group->id;
    }

    public function findOrCreate(User $user, string $name, ?int $teamId = null): ServerGroup
    {
        $teamId ??= $user->current_team_id;
        $name = $this->normalizeName($name, 'server_group_name');
        $existing = $this->queryForUser($user, $teamId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            return $existing;
        }

        $this->assertUnique($user, $name, null, $teamId, 'server_group_name');

        return ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => $teamId,
            'name' => $name,
        ]);
    }

    private function normalizeName(string $name, string $field = 'name'): string
    {
        $name = trim($name);
        if ($name === '') {
            throw ValidationException::withMessages([
                $field => 'Group name is required.',
            ]);
        }
        if (mb_strlen($name) > 80) {
            throw ValidationException::withMessages([
                $field => 'Group name must be 80 characters or fewer.',
            ]);
        }

        return $name;
    }

    private function assertUnique(User $user, string $name, ?int $ignoreId = null, ?int $teamId = null, string $field = 'name'): void
    {
        $teamId = $teamId ?? $user->current_team_id;
        $q = ServerGroup::query()
            ->where('user_id', $user->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);

        if ($teamId) {
            $q->where('team_id', $teamId);
        } else {
            $q->whereNull('team_id');
        }

        if ($ignoreId) {
            $q->where('id', '!=', $ignoreId);
        }

        if ($q->exists()) {
            throw ValidationException::withMessages([
                $field => 'A group with that name already exists.',
            ]);
        }
    }
}
