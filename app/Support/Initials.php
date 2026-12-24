<?php

namespace App\Support;

/** Up to two capital letters for a round name picture (Part 11): "Nimal Jayawardena" gives "NJ", "Dr. Anoma Wickramasinghe" gives "DA". */
final class Initials
{
    public static function of(string $name, int $letters = 2): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^\pL\s]/u', '', $name)), -1, PREG_SPLIT_NO_EMPTY);

        return collect($words)->take($letters)->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->join('');
    }
}
