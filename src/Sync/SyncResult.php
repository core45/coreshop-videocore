<?php

declare(strict_types=1);

namespace Core45\VideoCore\Sync;

final readonly class SyncResult
{
    public function __construct(
        public string $label,
        public SyncOutcome $outcome,
        public SyncCounts $counts,
        public ?SyncFailure $failure = null,
        public ?string $detail = null,
        public ?int $retryAfterSeconds = null,
        public bool $accountChanged = false,
    ) {}

    public static function skipped(string $label): self
    {
        return new self($label, SyncOutcome::Skipped, new SyncCounts);
    }

    /**
     * Translation key (under `videocore::sync.failure.`) for this result's failure.
     */
    public function failureKey(string $default = 'api_error'): string
    {
        return $this->failure instanceof SyncFailure ? $this->failure->value : $default;
    }

    public function isCompleted(): bool
    {
        return $this->outcome === SyncOutcome::Completed;
    }

    /**
     * 0 completed or skipped, 1 failed, 2 stopped early and will resume.
     */
    public function exitCode(): int
    {
        return match ($this->outcome) {
            SyncOutcome::Completed, SyncOutcome::Skipped => 0,
            SyncOutcome::Failed => 1,
            SyncOutcome::Partial => 2,
        };
    }

    /**
     * Text stored as the last error: English, never a secret.
     */
    public function errorText(): ?string
    {
        if (! $this->failure instanceof SyncFailure) {
            return null;
        }

        return $this->failure->value.($this->detail === null || $this->detail === '' ? '' : ' ('.$this->detail.')');
    }
}
