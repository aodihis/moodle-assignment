<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Helpers\NameCase;

/** Puts the text of a CSV record into its stored form. */
final readonly class Normaliser
{
    /**
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     */
    public function fields(array $fields): array
    {
        $fields = array_map(mb_trim(...), $fields);

        foreach (['email', 'role', 'status'] as $name) {
            $fields[$name] = mb_strtolower($fields[$name]);
        }

        $fields['course_code'] = mb_strtoupper($fields['course_code']);
        $fields['first_name'] = NameCase::recase($fields['first_name']);
        $fields['last_name'] = NameCase::recase($fields['last_name']);

        return $fields;
    }
}
