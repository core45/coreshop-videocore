<?php

declare(strict_types=1);

namespace Core45\VideoCore\Api;

/**
 * Reason codes of the VideoCore API v1 (contract section 13) that the `/api/v1` endpoints return.
 * Reasons stay plain strings on exceptions because the set is open: a client must treat a code it
 * does not know by its HTTP status. Player handshake codes are not listed (never returned by /api/v1).
 *
 * Meanings that section 13 changed: `already_deleted` is every write to a deleted video (checked by the
 * API itself); `too_many_open_tickets` uses the exact "open" predicate of section 9;
 * `upload_not_resumable` also answers at redemption; `upload_token_expired` also means "replaced by a
 * resume redemption"; `embed_rule_exists` means only "this origin is present".
 */
final class Reason
{
    public const string ApiKeyMissing = 'api_key_missing';

    public const string ApiKeyInvalid = 'api_key_invalid';

    public const string ApiKeyRevoked = 'api_key_revoked';

    public const string ApiKeyExpired = 'api_key_expired';

    public const string AccountSuspended = 'account_suspended';

    public const string ApiKeyOwnerSuspended = 'api_key_owner_suspended';

    public const string ApiKeyOwnerNotMember = 'api_key_owner_not_member';

    public const string AbilityMissing = 'ability_missing';

    public const string BillingInactive = 'billing_inactive';

    public const string NotFound = 'not_found';

    public const string VideoNotFound = 'video_not_found';

    public const string EmbedRuleNotFound = 'embed_rule_not_found';

    public const string PosterNotAvailable = 'poster_not_available';

    public const string DimensionNotFound = 'dimension_not_found';

    public const string MethodNotAllowed = 'method_not_allowed';

    public const string MalformedJson = 'malformed_json';

    public const string UnsupportedMediaType = 'unsupported_media_type';

    public const string VideoNotFailed = 'video_not_failed';

    public const string AlreadyArchived = 'already_archived';

    public const string AlreadyDeleted = 'already_deleted';

    public const string SigningSecretMissing = 'signing_secret_missing';

    public const string OriginNotAllowed = 'origin_not_allowed';

    public const string EmbeddingDisabled = 'embedding_disabled';

    public const string SigningUnavailable = 'signing_unavailable';

    public const string NoSource = 'no_source';

    public const string EmbedRuleExists = 'embed_rule_exists';

    public const string InvalidOrigin = 'invalid_origin';

    public const string InvalidCursor = 'invalid_cursor';

    public const string InvalidRange = 'invalid_range';

    public const string VideoFilterNotSupported = 'video_filter_not_supported';

    public const string ValidationFailed = 'validation_failed';

    public const string TooManyOpenTickets = 'too_many_open_tickets';

    public const string UploadNotResumable = 'upload_not_resumable';

    public const string NoCurrentBillingPeriod = 'no_current_billing_period';

    public const string RateLimited = 'rate_limited';

    public const string RateLimiterUnavailable = 'rate_limiter_unavailable';

    public const string AccountUsageUnavailable = 'account_usage_unavailable';

    public const string Maintenance = 'maintenance';

    public const string ServerError = 'server_error';

    /**
     * Webhook endpoint management (docs/api/v1-webhook-endpoints.md section 5). `webhook_action_rate_limited`
     * answers 429 with a `Retry-After` header on the test route and on reactivating an endpoint.
     */
    public const string WebhookEndpointNotFound = 'webhook_endpoint_not_found';

    public const string WebhookEndpointLimitReached = 'webhook_endpoint_limit_reached';

    public const string WebhookEndpointInactive = 'webhook_endpoint_inactive';

    public const string WebhookUrlInvalid = 'webhook_url_invalid';

    public const string WebhookUrlNotHttps = 'webhook_url_not_https';

    public const string WebhookUrlUserinfo = 'webhook_url_userinfo';

    public const string WebhookUrlPort = 'webhook_url_port';

    /**
     * Defined by the contract but never returned: a host that does not resolve answers `webhook_url_not_public`
     * (section 13). Kept so an older server's answer still has a name.
     */
    public const string WebhookUrlUnresolvable = 'webhook_url_unresolvable';

    public const string WebhookUrlNotPublic = 'webhook_url_not_public';

    public const string WebhookActionRateLimited = 'webhook_action_rate_limited';

    /**
     * Codes the upload widget posts as `error.reason` (contract sections 9, 12 and 13). The shop never
     * receives them from `/api/v1`; they are listed so the upload modal can map them to messages.
     * `server_error` (500) is also what a widget `create` answers when the multipart upload cannot start.
     */
    public const string TicketInvalid = 'ticket_invalid';

    public const string TicketExpired = 'ticket_expired';

    public const string TicketAlreadyRedeemed = 'ticket_already_redeemed';

    public const string UploadTokenInvalid = 'upload_token_invalid';

    public const string UploadTokenExpired = 'upload_token_expired';

    public const string TicketUploadForbidden = 'ticket_upload_forbidden';

    public const string TicketUploadMismatch = 'ticket_upload_mismatch';

    public const string UploadTooLarge = 'upload_too_large';

    public const string UploadPartOutOfRange = 'upload_part_out_of_range';

    public const string UploadTooManyInFlight = 'upload_too_many_in_flight';

    public const string UploadStagedExceedsDeclared = 'upload_staged_exceeds_declared';

    public const string UploadPartSizeMismatch = 'upload_part_size_mismatch';

    public const string StorageLimitExceeded = 'storage_limit_exceeded';

    public const string UploadSessionClosed = 'upload_session_closed';

    /**
     * Client-side code, NOT part of the contract: the answer was not a contract error body or a
     * contract success body (an HTML page from a proxy, malformed JSON, a missing field).
     */
    public const string UnrecognisedResponse = 'unrecognised_response';

    /**
     * HTTP status of each code, from contract section 13. Used by the fake to build faithful errors.
     *
     * @var array<string, int>
     */
    public const array STATUS = [
        self::ApiKeyMissing => 401,
        self::ApiKeyInvalid => 401,
        self::ApiKeyRevoked => 401,
        self::ApiKeyExpired => 401,
        self::AccountSuspended => 403,
        self::ApiKeyOwnerSuspended => 403,
        self::ApiKeyOwnerNotMember => 403,
        self::AbilityMissing => 403,
        self::BillingInactive => 403,
        self::NotFound => 404,
        self::VideoNotFound => 404,
        self::EmbedRuleNotFound => 404,
        self::PosterNotAvailable => 404,
        self::DimensionNotFound => 404,
        self::MethodNotAllowed => 405,
        self::MalformedJson => 400,
        self::UnsupportedMediaType => 415,
        self::VideoNotFailed => 409,
        self::AlreadyArchived => 409,
        self::AlreadyDeleted => 409,
        self::SigningSecretMissing => 409,
        self::OriginNotAllowed => 422,
        self::EmbeddingDisabled => 409,
        self::SigningUnavailable => 503,
        self::NoSource => 409,
        self::EmbedRuleExists => 409,
        self::InvalidOrigin => 422,
        self::InvalidCursor => 422,
        self::InvalidRange => 422,
        self::VideoFilterNotSupported => 422,
        self::ValidationFailed => 422,
        self::TooManyOpenTickets => 409,
        self::UploadNotResumable => 409,
        self::NoCurrentBillingPeriod => 422,
        self::RateLimited => 429,
        self::RateLimiterUnavailable => 503,
        self::AccountUsageUnavailable => 503,
        self::Maintenance => 503,
        self::ServerError => 500,
        self::WebhookEndpointNotFound => 404,
        self::WebhookEndpointLimitReached => 409,
        self::WebhookEndpointInactive => 409,
        self::WebhookUrlInvalid => 422,
        self::WebhookUrlNotHttps => 422,
        self::WebhookUrlUserinfo => 422,
        self::WebhookUrlPort => 422,
        self::WebhookUrlUnresolvable => 422,
        self::WebhookUrlNotPublic => 422,
        self::WebhookActionRateLimited => 429,
        self::TicketInvalid => 401,
        self::TicketExpired => 401,
        self::TicketAlreadyRedeemed => 409,
        self::UploadTokenInvalid => 401,
        self::UploadTokenExpired => 401,
        self::TicketUploadForbidden => 403,
        self::TicketUploadMismatch => 409,
        self::UploadTooLarge => 422,
        self::UploadPartOutOfRange => 422,
        self::UploadTooManyInFlight => 422,
        self::UploadStagedExceedsDeclared => 422,
        self::UploadPartSizeMismatch => 422,
        self::StorageLimitExceeded => 422,
        self::UploadSessionClosed => 409,
    ];
}
