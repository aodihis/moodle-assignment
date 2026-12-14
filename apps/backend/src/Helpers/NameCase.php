<?php

declare(strict_types=1);

namespace App\Helpers;

/** Letter case for people's names. */
final class NameCase
{
    /** Recases a name only if it is all upper or all lower case. */
    public static function recase(string $name): string
    {
        if ($name !== mb_strtoupper($name) && $name !== mb_strtolower($name)) {
            return $name;
        }

        return (string) preg_replace_callback(
            '/(?<![\p{L}\p{M}])\p{L}/u',
            static fn(array $match): string => mb_ucfirst($match[0]),
            mb_strtolower($name)
        );
    }
}
