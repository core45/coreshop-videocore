<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor;

use Core45\VideoCore\Api\ApiResponse;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Throwable;

/**
 * The single `GET /account` request the doctor makes, kept as data so several checks can read it:
 * exactly one of response, apiError, unavailable and notConfigured is set.
 */
final readonly class Probe
{
    public function __construct(
        public ?ApiResponse $response = null,
        public ?VideoCoreApiException $apiError = null,
        public ?VideoCoreUnavailable $unavailable = null,
        public ?VideoCoreNotConfigured $notConfigured = null,
    ) {}

    /**
     * An HTTP answer arrived, whatever its status.
     */
    public function reachedServer(): bool
    {
        return $this->response instanceof ApiResponse || $this->apiError instanceof VideoCoreApiException;
    }

    public function serverDate(): ?string
    {
        return $this->response?->header('date') ?? $this->apiError?->header('date');
    }

    public function account(): ?Account
    {
        if (! $this->response instanceof ApiResponse || $this->response->json === null) {
            return null;
        }

        try {
            /** @var array{account: array{id: string, name: string}, api_key: array{id: string, name: string, abilities: list<string>}, entitlement: array{state: string}, uploads_allowed: bool} $json */
            $json = $this->response->json;

            return Account::fromArray($json);
        } catch (Throwable) {
            return null;
        }
    }
}
