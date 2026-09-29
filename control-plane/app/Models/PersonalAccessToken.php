<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum stores abilities as a nullable JSON column. The upstream can() assumes an array
 * and TypeErrors when abilities is null, which 500s /api/v1/me and ability middleware.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    /**
     * @param  string  $ability
     */
    public function can($ability): bool
    {
        $abilities = $this->abilities;
        if (! is_array($abilities)) {
            return false;
        }

        return in_array('*', $abilities, true)
            || in_array($ability, $abilities, true);
    }
}
