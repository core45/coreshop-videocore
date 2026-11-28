<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor;

/**
 * One line of the doctor report. The detail never contains the API key or the embed secret.
 */
final readonly class CheckResult
{
    public function __construct(
        public CheckStatus $status,
        public string $detail,
    ) {}

    public static function ok(string $detail): self
    {
        return new self(CheckStatus::Ok, $detail);
    }

    public static function warn(string $detail): self
    {
        return new self(CheckStatus::Warn, $detail);
    }

    public static function fail(string $detail): self
    {
        return new self(CheckStatus::Fail, $detail);
    }

    public static function skip(string $detail): self
    {
        return new self(CheckStatus::Skip, $detail);
    }
}
