<?php

declare(strict_types=1);

use Core45\VideoCore\Embed\EmbedOrigin;
use Core45\VideoCore\Embed\EmbedSigner;
use Core45\VideoCore\Embed\InvalidEmbedInputException;
use Core45\VideoCore\Embed\SignedEmbed;
use Illuminate\Http\Request;

const EMBED_TEST_VIDEO = '0198c7a2-0000-7000-8000-000000000001';

function embedTestSecret(): string
{
    return 'vcsk_'.'test_0123456789abcdef';
}

function embedTestSigner(string $secret = ''): EmbedSigner
{
    return new EmbedSigner($secret === '' ? embedTestSecret() : $secret, fn (): int => 1900000000 - 300);
}

it('reproduces every published test vector', function (?string $address, string $signature): void {
    $signed = embedTestSigner()->sign(EMBED_TEST_VIDEO, 'https://shop.example', $address);

    expect($signed->expires)->toBe(1900000000)
        ->and($signed->signature)->toBe($signature)
        ->and($signed->boundToAddress)->toBe($address !== null);
})->with([
    'no address' => [null, '134d402709e642a0f532724b26259b8bcc5599753aed4037b23b54b290837ee8'],
    'ipv4 address' => ['203.0.113.10', 'ef7f59eb3c25e298c473dd3da85ac00cf6bd4c31d51d31b54b0c18dbd48aa4e4'],
]);

it('builds the documented payload', function (): void {
    expect(EmbedSigner::payload(EMBED_TEST_VIDEO, 'https://shop.example:8443', 1900000000, null))
        ->toBe("v1\n".EMBED_TEST_VIDEO."\nhttps://shop.example:8443\n1900000000\n")
        ->and(EmbedSigner::payload(EMBED_TEST_VIDEO, 'https://shop.example', 1, '2001:db8::1'))
        ->toBe("v1\n".EMBED_TEST_VIDEO."\nhttps://shop.example\n1\n2001:db8::1");
});

it('emits exactly the query parameters the verifier reads', function (): void {
    $plain = embedTestSigner()->sign(EMBED_TEST_VIDEO, 'https://shop.example')->toQuery();
    $bound = embedTestSigner()->sign(EMBED_TEST_VIDEO, 'https://shop.example', '203.0.113.10')->toQuery();

    expect(array_keys($plain))->toBe(['vc_exp', 'vc_sig'])
        ->and($plain['vc_exp'])->toMatch('/^[1-9][0-9]{0,11}$/')
        ->and($plain['vc_sig'])->toMatch('/^[0-9a-f]{64}$/')
        ->and(array_keys($bound))->toBe(['vc_exp', 'vc_sig', 'vc_ip'])
        ->and($bound['vc_ip'])->toBe('1');
});

it('uses the secret exactly as given', function (): void {
    $other = embedTestSigner('x'.embedTestSecret())->sign(EMBED_TEST_VIDEO, 'https://shop.example');

    expect($other->signature)->not->toBe('134d402709e642a0f532724b26259b8bcc5599753aed4037b23b54b290837ee8');
});

it('defaults to a 300 second lifetime from the clock', function (): void {
    $signer = new EmbedSigner(embedTestSecret(), fn (): int => 1000);

    expect($signer->sign(EMBED_TEST_VIDEO, 'https://shop.example')->expires)->toBe(1300)
        ->and($signer->sign(EMBED_TEST_VIDEO, 'https://shop.example', null, 1)->expires)->toBe(1001);
});

it('refuses input it would have to repair', function (array $arguments): void {
    expect(fn () => embedTestSigner()->sign(...$arguments))->toThrow(InvalidEmbedInputException::class);
})->with([
    'upper-case video id' => [[strtoupper(EMBED_TEST_VIDEO), 'https://shop.example']],
    'short video id' => [['abc', 'https://shop.example']],
    'braced video id' => [['{'.EMBED_TEST_VIDEO.'}', 'https://shop.example']],
    'upper-case host' => [[EMBED_TEST_VIDEO, 'https://SHOP.example']],
    'trailing slash' => [[EMBED_TEST_VIDEO, 'https://shop.example/']],
    'path' => [[EMBED_TEST_VIDEO, 'https://shop.example/pl']],
    'explicit default port' => [[EMBED_TEST_VIDEO, 'https://shop.example:443']],
    'http' => [[EMBED_TEST_VIDEO, 'http://shop.example']],
    'userinfo' => [[EMBED_TEST_VIDEO, 'https://a@shop.example']],
    'empty origin' => [[EMBED_TEST_VIDEO, '']],
    'zero lifetime' => [[EMBED_TEST_VIDEO, 'https://shop.example', null, 0]],
    'negative lifetime' => [[EMBED_TEST_VIDEO, 'https://shop.example', null, -5]],
    'too long lifetime' => [[EMBED_TEST_VIDEO, 'https://shop.example', null, 301]],
    'invalid address' => [[EMBED_TEST_VIDEO, 'https://shop.example', 'not-an-ip']],
    'empty address' => [[EMBED_TEST_VIDEO, 'https://shop.example', '']],
    'zone address' => [[EMBED_TEST_VIDEO, 'https://shop.example', 'fe80::1%eth0']],
]);

it('refuses an empty secret', function (): void {
    expect(fn () => new EmbedSigner(''))->toThrow(InvalidEmbedInputException::class);
});

it('canonicalises visitor addresses', function (?string $input, ?string $expected): void {
    expect(EmbedSigner::canonicalAddress($input))->toBe($expected);
})->with([
    'ipv4' => ['203.0.113.10', '203.0.113.10'],
    'ipv6 compressed' => ['2001:db8::1', '2001:db8::1'],
    'ipv6 expanded' => ['2001:0db8:0000:0000:0000:0000:0000:0001', '2001:db8::1'],
    'ipv6 upper case' => ['2001:DB8::A', '2001:db8::a'],
    'ipv4 mapped' => ['::ffff:203.0.113.10', '203.0.113.10'],
    'ipv4 mapped hex' => ['::ffff:cb00:710a', '203.0.113.10'],
    'loopback v6' => ['::1', '::1'],
    'garbage' => ['203.0.113', null],
    'octet overflow' => ['256.1.1.1', null],
    'zone id' => ['fe80::1%eth0', null],
    'empty' => ['', null],
    'null' => [null, null],
]);

it('signs a mapped or expanded address the same as its canonical form', function (): void {
    $canonical = embedTestSigner()->sign(EMBED_TEST_VIDEO, 'https://shop.example', '203.0.113.10');
    $mapped = embedTestSigner()->sign(EMBED_TEST_VIDEO, 'https://shop.example', '::ffff:203.0.113.10');

    expect($mapped->signature)->toBe($canonical->signature);
});

it('never exposes the secret', function (): void {
    $secret = embedTestSecret();
    $signer = embedTestSigner();
    $signed = $signer->sign(EMBED_TEST_VIDEO, 'https://shop.example');

    ob_start();
    print_r($signer);
    var_dump($signer);
    $dump = (string) ob_get_clean();

    $outputs = [
        var_export($signer, true),
        $dump,
        (string) json_encode($signer),
        (string) json_encode($signed),
    ];

    foreach ($outputs as $output) {
        expect($output)->not->toContain($secret)->not->toContain('0123456789abcdef');
    }

    expect(fn () => serialize($signer))->toThrow(LogicException::class);

    foreach ([
        fn () => embedTestSigner()->sign('bad', 'https://shop.example'),
        fn () => embedTestSigner()->sign(EMBED_TEST_VIDEO, 'http://shop.example'),
        fn () => embedTestSigner()->sign(EMBED_TEST_VIDEO, 'https://shop.example', 'bad'),
        fn () => embedTestSigner()->sign(EMBED_TEST_VIDEO, 'https://shop.example', null, 0),
    ] as $failure) {
        try {
            $failure();
        } catch (InvalidEmbedInputException $exception) {
            expect($exception->getMessage())->not->toContain($secret)->not->toContain('0123456789abcdef');
        }
    }
});

it('canonicalises origins', function (string $input, ?string $expected): void {
    expect(EmbedOrigin::normalize($input))->toBe($expected);
})->with([
    'plain' => ['https://shop.example', 'https://shop.example'],
    'upper-case scheme and host' => ['HTTPS://SHOP.Example', 'https://shop.example'],
    'default port' => ['https://shop.example:443', 'https://shop.example'],
    'non-default port' => ['https://shop.example:8443', 'https://shop.example:8443'],
    'trailing slash' => ['https://shop.example/', 'https://shop.example'],
    'trailing dot' => ['https://shop.example.', 'https://shop.example'],
    'surrounding whitespace' => ['  https://shop.example  ', 'https://shop.example'],
    'idn host' => ['https://bücher.example', 'https://xn--bcher-kva.example'],
    'path' => ['https://shop.example/pl', null],
    'query' => ['https://shop.example?a=1', null],
    'fragment' => ['https://shop.example#a', null],
    'userinfo' => ['https://user:pass@shop.example', null],
    'userinfo trick' => ['https://shop.example@evil.test', null],
    'http' => ['http://shop.example', null],
    'wildcard' => ['https://*.shop.example', null],
    'port zero' => ['https://shop.example:0', null],
    'port too large' => ['https://shop.example:70000', null],
    'no scheme' => ['shop.example', null],
    'javascript' => ['javascript:alert(1)', null],
    'empty' => ['', null],
]);

it('takes the browser origin from the request', function (): void {
    $request = Request::create('https://Shop.Example:8443/some/page?x=1');

    expect(EmbedOrigin::fromRequest($request))->toBe('https://shop.example:8443')
        ->and(EmbedOrigin::fromRequest(Request::create('http://shop.example/')))->toBeNull();
});

it('allows only configured canonical origins', function (string $origin, bool $allowed): void {
    $configured = ['https://shop.example', 'HTTPS://www.shop.example:8443/', 42];

    expect(EmbedOrigin::isAllowed($origin, $configured))->toBe($allowed);
})->with([
    'configured' => ['https://shop.example', true],
    'configured with port, config needed normalising' => ['https://www.shop.example:8443', true],
    'other port' => ['https://www.shop.example', false],
    'other host' => ['https://evil.test', false],
    'not canonical' => ['https://SHOP.example', false],
    'trailing slash' => ['https://shop.example/', false],
]);

it('returns a readonly signed embed', function (): void {
    $signed = new SignedEmbed(1900000000, str_repeat('a', 64), false);

    expect($signed->toQuery())->toBe(['vc_exp' => '1900000000', 'vc_sig' => str_repeat('a', 64)]);
});
