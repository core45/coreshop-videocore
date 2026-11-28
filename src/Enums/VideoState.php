<?php

declare(strict_types=1);

namespace Core45\VideoCore\Enums;

/**
 * Video lifecycle state (API contract section 5). The contract calls the set open: a newer server
 * may send a state this client does not know. fromApi() maps it to Unknown, which is treated as
 * "not playable"; the raw code stays available on the Video value object.
 */
enum VideoState: string
{
    case Uploading = 'uploading';
    case Validating = 'validating';
    case Queued = 'queued';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
    case Archived = 'archived';
    case Deleted = 'deleted';
    case Unknown = 'unknown';

    public static function fromApi(string $code): self
    {
        return self::tryFrom($code) ?? self::Unknown;
    }

    public function isPlayable(): bool
    {
        return $this === self::Ready;
    }

    /**
     * States the sync polls every minute (contract section 14): the server is still working on them.
     */
    public function isInProgress(): bool
    {
        return in_array($this, [self::Validating, self::Queued, self::Processing], true);
    }

    /**
     * The one Bootstrap badge class for this state, shared by the library cell, the video page header and the picker.
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Ready => 'badge-success',
            self::Failed => 'badge-danger',
            self::Deleted => 'badge-dark',
            self::Archived, self::Unknown => 'badge-secondary',
            self::Processing => 'badge-warning',
            default => 'badge-info',
        };
    }
}
