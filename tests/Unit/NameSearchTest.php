<?php

use App\Support\NameSearch;

test('names are found however they are typed', function (string $name, string $typed, ?string $found) {
    $rank = NameSearch::rank($name, $typed);

    expect(match (true) {
        $rank === null => null,
        $rank < NameSearch::CLOSE => 'match',
        $rank < NameSearch::RELATED => 'close',
        default => 'related',
    })->toBe($found);
})->with(fn () => array_map(array_values(...), json_decode(file_get_contents(__DIR__.'/../Fixtures/name-search.json'), true, flags: JSON_THROW_ON_ERROR)));

test('a phone is found with or without its prefix', function (string $typed, ?string $digits) {
    expect(NameSearch::phoneDigits($typed))->toBe($digits);
})->with([
    ['0599 123 456', '599123456'],
    ['+970599123456', '599123456'],
    ['00972 0599123456', '599123456'],
    ['٠٥٩٩', '599'],
    ['05', null],
    ['أحمد 123', null],
]);
