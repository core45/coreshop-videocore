<?php

declare(strict_types=1);

use Core45\VideoCore\Embed\VideoCoreUrl;
use Core45\VideoCore\Support\Uuid;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;

const UUID_TEST_ID = '0198c7a2-0000-7000-8000-00000000000a';

it('accepts only the canonical lower-case dashed form', function (mixed $value, bool $isCanonical): void {
    expect(Uuid::isCanonical($value))->toBe($isCanonical);
})->with([
    'canonical' => [UUID_TEST_ID, true],
    'upper case' => [strtoupper(UUID_TEST_ID), false],
    'braces' => ['{'.UUID_TEST_ID.'}', false],
    'trailing newline' => [UUID_TEST_ID."\n", false],
    'leading space' => [' '.UUID_TEST_ID, false],
    'one character short' => [substr(UUID_TEST_ID, 0, -1), false],
    'one character long' => [UUID_TEST_ID.'0', false],
    'no dashes' => [str_replace('-', '', UUID_TEST_ID), false],
    'not a string' => [123, false],
    'null' => [null, false],
]);

it('recognises an embed URL only for a canonical id', function (string $id, bool $isRecognised): void {
    expect(VideoCoreUrl::tryParse(VideoCoreFixtures::URL.'/embed/'.$id, VideoCoreFixtures::URL) instanceof VideoCoreUrl)->toBe($isRecognised);
})->with([
    'canonical' => [UUID_TEST_ID, true],
    'upper case' => [strtoupper(UUID_TEST_ID), false],
    'braces' => ['{'.UUID_TEST_ID.'}', false],
    'wrong length' => [UUID_TEST_ID.'0', false],
]);
