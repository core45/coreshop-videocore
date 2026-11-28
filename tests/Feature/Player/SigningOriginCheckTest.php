<?php

declare(strict_types=1);

use Core45\VideoCore\Doctor\Checks\SigningOriginCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;

/**
 * @param  array<string, mixed>  $config
 */
function playerRunSigningCheck(array $config): array
{
    config(collect($config)->mapWithKeys(fn (mixed $value, string $key): array => ['videocore.'.$key => $value])->all());
    $result = resolve(SigningOriginCheck::class)->run(resolve(DoctorContext::class));

    return [$result->status, $result->detail];
}

it('reports protection level 1 as OK, not a warning, when no secret is set', function (?string $secret): void {
    [$status, $detail] = playerRunSigningCheck(['embed_secret' => $secret, 'origins' => ['https://shop.example']]);

    expect($status)->toBe(CheckStatus::Ok)->and($detail)->toContain('signed lesson embeds are off: level 1');
})->with(['null' => [null], 'blank' => ['  ']]);

it('fails with a secret but no origin', function (): void {
    [$status, $detail] = playerRunSigningCheck(['embed_secret' => 'vcsk_secret_value', 'origins' => []]);

    expect($status)->toBe(CheckStatus::Fail)->and($detail)->toContain('VIDEOCORE_ORIGINS')->not->toContain('vcsk_secret_value');
});

it('fails with a secret and a non-canonical origin', function (string $origin): void {
    [$status, $detail] = playerRunSigningCheck(['embed_secret' => 'vcsk_secret_value', 'origins' => ['https://shop.example', $origin]]);

    expect($status)->toBe(CheckStatus::Fail)->and($detail)->toContain($origin);
})->with(['https://Shop.example', 'https://shop.example/', 'http://shop.example', 'https://shop.example:443']);

it('passes with canonical origins and explains the trusted proxy requirement without the secret', function (): void {
    [$status, $detail] = playerRunSigningCheck(['embed_secret' => 'vcsk_secret_value', 'origins' => ['https://shop.example', 'https://www.shop.example']]);

    expect($status)->toBe(CheckStatus::Ok)
        ->and($detail)->toContain('https://shop.example, https://www.shop.example')->toContain('trusted proxies')
        ->not->toContain('vcsk_secret_value');
});
