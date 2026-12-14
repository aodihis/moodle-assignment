<?php

declare(strict_types=1);

namespace App\Helpers;

/** Reads the arguments of `bin/sync`. */
final class CommandLine
{
    /**
     * @param list<string> $arguments without the script name
     *
     * @return array{file: string|null, format: string, dryRun: bool}|null a null file means
     *                                     create-schema, and null means bad arguments
     */
    public static function parse(array $arguments): ?array
    {
        if ($arguments === ['create-schema']) {
            return ['file' => null, 'format' => 'text', 'dryRun' => false];
        }

        if (array_shift($arguments) !== 'import') {
            return null;
        }

        $file = '';
        $dryRun = false;
        $format = 'text';

        while (($argument = array_shift($arguments)) !== null) {
            if ($argument === '--file') {
                $file = array_shift($arguments) ?? '';

                if (str_starts_with($file, '--')) {
                    return null;
                }

                continue;
            }

            if ($argument === '--dry-run') {
                $dryRun = true;

                continue;
            }

            if ($argument !== '--format=json' && $argument !== '--format=text') {
                return null;
            }

            $format = substr($argument, offset: 9);
        }

        return $file !== '' ? ['file' => $file, 'format' => $format, 'dryRun' => $dryRun] : null;
    }
}
