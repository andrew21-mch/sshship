<?php

namespace App\Support;

use Throwable;

final class UserFacingException
{
    public static function message(Throwable $e): string
    {
        $current = $e;

        while ($current instanceof Throwable) {
            $message = trim($current->getMessage());
            if ($message !== '') {
                return $message;
            }

            $current = $current->getPrevious();
        }

        return 'An unexpected error occurred.';
    }
}
