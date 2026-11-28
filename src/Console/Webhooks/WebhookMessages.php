<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console\Webhooks;

use Core45\VideoCore\Api\Reason;
use Core45\VideoCore\Data\WebhookEndpoint;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Throwable;

/**
 * Plain English sentences of the webhook commands. The text is built from reason codes and statuses only:
 * the server's own message is never repeated. API-supplied values inside a sentence (a reason code, a disabled
 * reason) must be escaped with OutputFormatter::escape by the command that prints it.
 */
final class WebhookMessages
{
    public const string ABILITY_FIX = 'The key in VIDEOCORE_API_KEY needs webhooks:manage in addition to the abilities the shop already uses, and a key\'s abilities cannot be changed after it is created. In VideoCore (owner panel, API keys) create a new key with every ability the shop uses (account:read, videos:read, videos:write, uploads:create, analytics:read; embed:sign when sign.mode=server) plus webhooks:manage, put it in VIDEOCORE_API_KEY, check it with php artisan videocore:doctor, revoke the old key, and run the command again.';

    /**
     * One sentence for any failure of an API call.
     */
    public static function failure(Throwable $exception): string
    {
        if ($exception instanceof VideoCoreNotConfigured) {
            return 'VideoCore is not configured: set VIDEOCORE_URL and VIDEOCORE_API_KEY in .env.';
        }

        if ($exception instanceof VideoCoreUnavailable) {
            return 'VideoCore could not be reached. Check VIDEOCORE_URL and the network, then try again.';
        }

        if (! $exception instanceof VideoCoreApiException) {
            return 'VideoCore answered in a way this package does not understand.';
        }

        $wait = $exception->retryAfterSeconds === null ? 'a little while' : $exception->retryAfterSeconds.' seconds';

        return match (true) {
            $exception->isKeyRejected() => 'VideoCore did not accept the API key (missing, wrong, revoked or expired). Create a new key in VideoCore and set VIDEOCORE_API_KEY in .env.',
            $exception->is(Reason::AbilityMissing) => 'The API key lacks an ability these commands need. '.self::ABILITY_FIX,
            $exception->is(Reason::AccountSuspended), $exception->is(Reason::ApiKeyOwnerSuspended), $exception->is(Reason::ApiKeyOwnerNotMember) => 'VideoCore refuses this account or key (suspended or no longer a member). Ask the VideoCore account owner.',
            $exception->is(Reason::WebhookActionRateLimited) => 'VideoCore limits how often this action may be repeated. Try again in '.$wait.'.',
            $exception->is(Reason::RateLimited) => 'VideoCore received too many requests. Try again in '.$wait.'.',
            $exception->is(Reason::WebhookEndpointLimitReached) => 'The account already has the maximum number of webhook endpoints. Delete one in VideoCore first.',
            $exception->is(Reason::WebhookEndpointNotFound) => 'VideoCore has no such webhook endpoint any more. Run videocore:webhooks:status to see the current ones.',
            $exception->is(Reason::WebhookEndpointInactive) => 'The webhook endpoint is disabled in VideoCore, so it cannot be tested. Reactivate it in VideoCore first.',
            $exception->is(Reason::WebhookUrlNotHttps) => 'VideoCore refused the receiver address: it is not https. Set APP_URL in .env to the https address of the shop.',
            $exception->is(Reason::WebhookUrlPort) => 'VideoCore refused the receiver address: only port 443 is allowed. Remove the port from APP_URL.',
            $exception->is(Reason::WebhookUrlUserinfo) => 'VideoCore refused the receiver address: it contains a user name or password.',
            $exception->is(Reason::WebhookUrlUnresolvable) => 'VideoCore refused the receiver address: its host name does not resolve from the internet.',
            $exception->is(Reason::WebhookUrlNotPublic) => 'VideoCore refused the receiver address: the host is not a public address (it does not resolve from the internet, or it is localhost, VideoCore itself, a private network or a reserved range). Check that APP_URL is the public https address of the shop.',
            $exception->is(Reason::WebhookUrlInvalid) => 'VideoCore refused the receiver address: it is not a valid absolute URL.',
            $exception->is(Reason::ValidationFailed) => 'VideoCore refused the request as invalid.',
            $exception->status >= 500 => 'VideoCore is temporarily unavailable (HTTP '.$exception->status.'). Try again later.',
            default => 'VideoCore refused the request (reason '.$exception->reason.', HTTP '.$exception->status.').',
        };
    }

    /**
     * Why VideoCore disabled an endpoint, and what to do about it.
     */
    public static function disabledReason(?string $reason): string
    {
        return match ($reason) {
            WebhookEndpoint::DISABLED_CONSECUTIVE_FAILURES => 'too many failed deliveries in a row',
            WebhookEndpoint::DISABLED_URL_REFUSED => 'its URL no longer passes the URL rules',
            WebhookEndpoint::DISABLED_SECRET_UNREADABLE => 'VideoCore could not read its signing secret; rotate it with videocore:webhooks:register --rotate, update VIDEOCORE_WEBHOOK_SECRET in .env, then reactivate the endpoint in VideoCore',
            null => 'no reason given',
            default => 'reason '.$reason,
        };
    }

    /**
     * What a delivery's last attempt says about why the receiver did not accept it.
     */
    public static function deliveryProblem(?int $statusCode, ?string $errorClass): string
    {
        if ($statusCode === 401) {
            return 'The receiver answered 401: the signature did not verify. VIDEOCORE_WEBHOOK_SECRET is probably not the current secret; run videocore:webhooks:register --rotate and update .env.';
        }

        if ($statusCode === 404) {
            return 'The receiver answered 404: it is switched off or has no secret. Set VIDEOCORE_WEBHOOKS_ENABLED=true and VIDEOCORE_WEBHOOK_SECRET in .env (and rebuild a cached config).';
        }

        if ($statusCode === 413 || $statusCode === 429) {
            return 'The receiver answered '.$statusCode.': it refused the request as too large or too frequent. Check the web server and the receiver limits.';
        }

        if ($statusCode !== null) {
            return 'The receiver answered HTTP '.$statusCode.'. Check the shop error log.';
        }

        return match ($errorClass) {
            'connect_timeout', 'timeout' => 'VideoCore timed out reaching the receiver. Check that the shop is reachable from the internet and answers quickly.',
            'tls_error' => 'VideoCore could not complete the TLS handshake with the shop. Check the shop certificate.',
            'connection_error' => 'VideoCore could not connect to the shop. Check DNS, the firewall and that port 443 is open.',
            'dns_error' => 'VideoCore could not resolve the shop host name. Check the DNS records of the shop domain.',
            'internal_error' => 'The attempt failed inside VideoCore. VideoCore retries it by itself; look again in a few minutes.',
            'worker_lost' => 'VideoCore\'s worker stopped during the attempt, so the receiver may or may not have got the request. VideoCore retries it by itself; look again in a few minutes.',
            'secret_unreadable' => 'VideoCore could not read the signing secret, so nothing was sent and the endpoint was disabled. Rotate the secret with videocore:webhooks:register --rotate, update .env, then reactivate the endpoint in VideoCore.',
            'address_refused' => 'VideoCore refused to send because the receiver address no longer passes its URL rules.',
            'response_too_large' => 'The receiver sent a response that is too large; it should answer with an empty body.',
            default => 'VideoCore has not managed a delivery attempt yet.',
        };
    }
}
