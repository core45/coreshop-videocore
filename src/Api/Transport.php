<?php

declare(strict_types=1);

namespace Core45\VideoCore\Api;

use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use SensitiveParameter;
use Throwable;

/**
 * The HTTP layer of the VideoCore client: base URL and bearer key from config, JSON in and out,
 * timeouts, and the mapping of every failure to one of three exception types.
 *
 * Retry rule: a GET gets exactly one more attempt after a connection failure, after a 503 without
 * `Retry-After` (one second later), or after a 429 or 503 that carries a `Retry-After` of at most `videocore.retry.max_wait_seconds`. Anything longer is
 * surfaced at once (a web request must not sleep for 30 s); the exception carries retryAfterSeconds.
 * POST, PATCH and DELETE are never retried here: the contract says what a retry means per endpoint.
 *
 * The API key is read from config per request, only ever placed in the Authorization header, and
 * scrubbed from every message this class builds.
 */
final readonly class Transport
{
    /** Pause before the one retry of a GET answered `503` without `Retry-After`. */
    public const int FALLBACK_WAIT_SECONDS = 1;

    public function __construct(
        private HttpFactory $http,
        private ConfigRepository $config,
    ) {}

    public function isConfigured(): bool
    {
        return $this->missingSettings() === [];
    }

    /**
     * @throws VideoCoreNotConfigured
     */
    public function assertConfigured(): void
    {
        $missing = $this->missingSettings();

        throw_if($missing !== [], VideoCoreNotConfigured::class, $missing);
    }

    /**
     * `{url}/api/v1`, without a trailing slash.
     *
     * @throws VideoCoreNotConfigured
     */
    public function baseUrl(): string
    {
        $this->assertConfigured();

        return rtrim(trim($this->configString('url')), '/').'/api/v1';
    }

    /**
     * A stable, non-reversible fingerprint of the URL and the key, for cache keys: a credential
     * change never reads another account's cached data. Does not reveal the key.
     *
     * @throws VideoCoreNotConfigured
     */
    public function credentialFingerprint(): string
    {
        $this->assertConfigured();

        return substr(hash('sha256', $this->baseUrl()."\n".$this->configString('api_key')), 0, 32);
    }

    /**
     * @param  array<string, scalar|null>  $query
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function get(string $path, array $query = []): ApiResponse
    {
        return $this->send('GET', $path, $query);
    }

    /**
     * @param  array<array-key, mixed>|null  $json  Null sends no body at all (archive, reprocess).
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function post(string $path, ?array $json = null): ApiResponse
    {
        return $this->send('POST', $path, [], $json);
    }

    /**
     * @param  array<array-key, mixed>  $json
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function patch(string $path, array $json): ApiResponse
    {
        return $this->send('PATCH', $path, [], $json);
    }

    /**
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function delete(string $path): ApiResponse
    {
        return $this->send('DELETE', $path);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @param  array<array-key, mixed>|null  $json
     *
     * @throws VideoCoreNotConfigured|VideoCoreUnavailable|VideoCoreApiException
     */
    public function send(string $method, string $path, array $query = [], ?array $json = null): ApiResponse
    {
        $this->assertConfigured();

        $key = $this->configString('api_key');
        $url = $this->baseUrl().$path;
        $options = [];

        if ($query !== []) {
            $options['query'] = array_filter($query, static fn (mixed $value): bool => $value !== null);
        }

        if ($json !== null) {
            $options['json'] = $json;
        }

        $maxAttempts = $method === 'GET' ? 2 : 1;

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->pendingRequest($key)->send($method, $url, $options);
            } catch (HttpClientException $exception) {
                if ($attempt < $maxAttempts) {
                    continue;
                }

                throw $this->unavailable($exception, $key);
            }

            if ($response->successful()) {
                return $this->success($response);
            }

            $failure = $this->failure($response, $key);

            if ($attempt < $maxAttempts && $this->shouldWaitAndRetry($failure)) {
                Sleep::for($this->retryDelaySeconds($failure))->seconds();

                continue;
            }

            throw $failure;
        }
    }

    private function pendingRequest(#[SensitiveParameter] string $key): PendingRequest
    {
        return $this->http
            ->withToken($key)
            ->acceptJson()
            ->withUserAgent($this->userAgent())
            ->timeout(max(1, (int) $this->config->get('videocore.timeout', 10)))
            ->connectTimeout(max(1, (int) $this->config->get('videocore.connect_timeout', 3)))
            ->withoutRedirecting();
    }

    private function success(Response $response): ApiResponse
    {
        $headers = $this->headersOf($response);

        if ($response->status() === 204) {
            return new ApiResponse(204, $headers, null);
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new VideoCoreApiException(
                status: $response->status(),
                reason: Reason::UnrecognisedResponse,
                message: 'VideoCore answered HTTP '.$response->status().' with a body that is not JSON.',
                requestId: $headers['x-request-id'] ?? null,
                headers: $headers,
            );
        }

        return new ApiResponse($response->status(), $headers, $json);
    }

    private function failure(Response $response, #[SensitiveParameter] string $key): VideoCoreApiException
    {
        $headers = $this->headersOf($response);
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        $reason = isset($body['reason']) && is_string($body['reason']) && $body['reason'] !== ''
            ? $body['reason']
            : Reason::UnrecognisedResponse;

        $message = isset($body['message']) && is_string($body['message']) && $body['message'] !== ''
            ? $body['message']
            : 'VideoCore answered HTTP '.$response->status().'.';

        $action = is_array($body['action'] ?? null) ? $body['action'] : [];

        return new VideoCoreApiException(
            status: $response->status(),
            reason: $reason,
            message: mb_substr($this->scrub($message, $key), 0, 500),
            requestId: $headers['x-request-id'] ?? null,
            errors: $this->normaliseErrors($body['errors'] ?? null),
            retryAfterSeconds: $this->retryAfterSeconds($headers['retry-after'] ?? null),
            actionLabel: is_string($action['label'] ?? null) ? $this->scrub($action['label'], $key) : null,
            actionUrl: is_string($action['url'] ?? null) ? $this->scrub($action['url'], $key) : null,
            headers: $headers,
        );
    }

    /**
     * Contract section 14: retry `429` and `503` honouring `Retry-After`. A `503` that carries no
     * header is retried once after `FALLBACK_WAIT_SECONDS`. A header longer than the configured
     * maximum wait is surfaced at once. A `429` without a header is not retried.
     */
    private function shouldWaitAndRetry(VideoCoreApiException $failure): bool
    {
        if (! in_array($failure->status, [429, 503], true)) {
            return false;
        }

        if ($failure->retryAfterSeconds === null) {
            return $failure->status === 503;
        }

        $limit = (int) $this->config->get('videocore.retry.max_wait_seconds', 2);

        return $failure->retryAfterSeconds <= $limit;
    }

    private function retryDelaySeconds(VideoCoreApiException $failure): int
    {
        return $failure->retryAfterSeconds ?? self::FALLBACK_WAIT_SECONDS;
    }

    private function unavailable(Throwable $exception, #[SensitiveParameter] string $key): VideoCoreUnavailable
    {
        $cause = mb_substr($this->scrub($exception->getMessage(), $key), 0, 300);

        return new VideoCoreUnavailable(
            'VideoCore could not be reached'.($cause !== '' ? ': '.$cause : '.'),
            $exception::class,
        );
    }

    /**
     * @return array<string, string>
     */
    private function headersOf(Response $response): array
    {
        $headers = [];

        foreach ($response->headers() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) (is_array($values) ? ($values[0] ?? '') : $values);
        }

        return $headers;
    }

    /**
     * @return array<string, list<string>>
     */
    private function normaliseErrors(mixed $errors): array
    {
        if (! is_array($errors)) {
            return [];
        }

        $normalised = [];

        foreach ($errors as $field => $messages) {
            $normalised[(string) $field] = array_values(array_map(
                static fn (mixed $message): string => (string) $message,
                is_array($messages) ? $messages : [$messages],
            ));
        }

        return $normalised;
    }

    /**
     * Retry-After is either whole seconds or an HTTP date.
     */
    private function retryAfterSeconds(?string $value): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        if (ctype_digit(trim($value))) {
            return (int) trim($value);
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : max(0, $timestamp - CarbonImmutable::now()->getTimestamp());
    }

    /**
     * Removes the API key and anything shaped like a webhook signing secret from text that ends up in an
     * exception message.
     */
    private function scrub(string $text, #[SensitiveParameter] string $key): string
    {
        $text = $key === '' ? $text : str_replace($key, '[redacted]', $text);

        return preg_replace('/vcwh_[0-9a-f]{48}/', '[redacted]', $text) ?? '[redacted]';
    }

    private function userAgent(): string
    {
        $version = 'dev';

        try {
            $version = InstalledVersions::getPrettyVersion('core45/coreshop-videocore') ?? 'dev';
        } catch (Throwable) {
            // Not installed through Composer metadata: keep the placeholder.
        }

        return 'core45-coreshop-videocore/'.preg_replace('/[^A-Za-z0-9._+-]/', '-', $version);
    }

    /**
     * @return list<string>
     */
    private function missingSettings(): array
    {
        $missing = [];

        foreach (['url', 'api_key'] as $setting) {
            if (trim($this->configString($setting)) === '') {
                $missing[] = $setting;
            }
        }

        if ($missing === [] && ! $this->urlIsAllowed()) {
            $missing[] = 'url (https required)';
        }

        return $missing;
    }

    /**
     * The bearer key must never travel in cleartext: a non-https base URL is refused outside the
     * `local` and `testing` environments.
     */
    private function urlIsAllowed(): bool
    {
        if (str_starts_with(strtolower(trim($this->configString('url'))), 'https://')) {
            return true;
        }

        return app()->environment(['local', 'testing']);
    }

    private function configString(string $setting): string
    {
        $value = $this->config->get('videocore.'.$setting);

        return is_string($value) ? $value : '';
    }
}
