<?php

declare(strict_types=1);

namespace Core45\VideoCore\Attachment;

/**
 * The outcome for a whole `[locale => value]` array (a lesson form has one field per locale).
 */
final readonly class AttachmentBatch
{
    /**
     * @param  array<string, AttachmentResult>  $results  by locale
     */
    public function __construct(public array $results) {}

    /**
     * The values to save, by locale: canonical for VideoCore, unchanged otherwise. A refused locale keeps
     * its input, so check {@see self::hasErrors()} before saving.
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        return array_map(static fn (AttachmentResult $result): string => $result->value, $this->results);
    }

    public function hasErrors(): bool
    {
        return $this->errors() !== [];
    }

    /**
     * @return array<string, string> message by locale
     */
    public function errors(): array
    {
        return $this->messages(static fn (AttachmentResult $result): bool => $result->isRefused());
    }

    /**
     * @return array<string, string> message by locale
     */
    public function warnings(): array
    {
        return $this->messages(static fn (AttachmentResult $result): bool => $result->hasWarning());
    }

    /**
     * @return list<string> the distinct VideoCore video ids that will be stored
     */
    public function videoIds(): array
    {
        $ids = [];

        foreach ($this->results as $result) {
            if ($result->isAllowed() && $result->videoId !== null) {
                $ids[$result->videoId] = true;
            }
        }

        return array_map(strval(...), array_keys($ids));
    }

    /**
     * @param  callable(AttachmentResult): bool  $filter
     * @return array<string, string>
     */
    private function messages(callable $filter): array
    {
        $messages = [];

        foreach ($this->results as $locale => $result) {
            if ($filter($result)) {
                $messages[$locale] = (string) $result->message;
            }
        }

        return $messages;
    }
}
