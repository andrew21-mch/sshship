<?php

namespace App\Services\WebPush;

final class Base64Url
{
    public static function encode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        $text = strtr(trim($text), '-_', '+/');
        $pad = \strlen($text) % 4;
        if ($pad) {
            $text .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode($text, true);
    }
}
