<?php

declare(strict_types=1);

use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Videos\ApiMessages;

it('quotes a reason code this client has no sentence for', function (): void {
    expect(ApiMessages::forException(new VideoCoreApiException(409, 'new_reason_2', 'x')))
        ->toBe(__('videocore::videos.errors.generic', ['reason' => 'new_reason_2', 'status' => 409]));
});

it('never quotes a reason that is not a plain code', function (string $reason): void {
    expect(ApiMessages::forException(new VideoCoreApiException(409, $reason, 'x')))
        ->toBe(__('videocore::videos.errors.generic', ['reason' => 'unknown', 'status' => 409]));
})->with([
    'markup' => ['<a href="https://evil.example">click</a>'],
    'prose' => ['Call us at evil.example'],
    'upper case' => ['Video_Not_Found'],
    'too long' => [str_repeat('a', 65)],
]);
