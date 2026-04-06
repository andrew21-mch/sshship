<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

final class AuditMeta
{
    /** @var list<string> */
    private const SECRET_KEYS = [
        'password',
        'ssh_private_key',
        'git_deploy_key',
        'webhook_secret',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
        'db_password',
        's3_key',
        's3_secret',
    ];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function scrub(array $data): array
    {
        return Arr::except($data, self::SECRET_KEYS);
    }

    /**
     * @param  list<string>  $alsoIgnore
     * @return array<string, mixed>
     */
    public static function modelChanges(Model $model, array $alsoIgnore = []): array
    {
        return self::scrub(
            Arr::except($model->getChanges(), array_merge(self::SECRET_KEYS, $alsoIgnore))
        );
    }
}
