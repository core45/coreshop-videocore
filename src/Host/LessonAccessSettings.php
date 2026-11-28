<?php

declare(strict_types=1);

namespace Core45\VideoCore\Host;

use Illuminate\Support\Arr;

/**
 * The effective settings of the default lesson access rule (`videocore.lesson_access`). Every key has its
 * default here, in code: Laravel merges a published config file only one level deep, so a shop that
 * publishes `lesson_access` with a single key would otherwise lose every other key, and a lost key must
 * never switch a check off. Hence:
 *
 * - a key that is missing means its default;
 * - a key that is present and null switches its check off (where a check can be switched off: the active
 *   columns, the denied column, the release service and the release column);
 * - any other value that is not a non-empty string (an empty string, a number) is invalid, and an invalid
 *   setting makes the rule refuse every subject (fail closed) and videocore:doctor fail.
 *
 * Read on every call, so a config change (or a test) takes effect at once.
 */
final readonly class LessonAccessSettings
{
    /** The defaults of every key, as dot paths below `videocore.lesson_access`. */
    public const array DEFAULTS = [
        'enrolment.table' => 'user_webinar',
        'enrolment.user_key' => 'user_id',
        'enrolment.webinar_key' => 'webinar_id',
        'enrolment.denied_column' => 'access_denied',
        'active_columns.webinar' => 'active',
        'active_columns.webinar_part' => 'active',
        'active_columns.webinar_part_element' => 'active',
        'release_service' => 'auto',
        'release_service_candidates' => ['App\\Services\\Webinar\\WebinarReleaseService'],
        'release_column' => 'webinar_release_step_id',
    ];

    /** Keys whose check cannot be switched off: null is invalid for them. */
    private const array REQUIRED = ['enrolment.table', 'enrolment.user_key', 'enrolment.webinar_key'];

    /** The three lesson types, in chain order. */
    public const array LESSON_TYPES = ['webinar', 'webinar_part', 'webinar_part_element'];

    /**
     * @param  array<array-key, mixed>  $raw  the raw `videocore.lesson_access` array
     */
    private function __construct(private array $raw) {}

    public static function current(): self
    {
        $raw = config('videocore.lesson_access');

        return new self(is_array($raw) ? $raw : []);
    }

    public function enrolmentTable(): ?string
    {
        return $this->column('enrolment.table');
    }

    public function enrolmentUserKey(): ?string
    {
        return $this->column('enrolment.user_key');
    }

    public function enrolmentWebinarKey(): ?string
    {
        return $this->column('enrolment.webinar_key');
    }

    /**
     * The denied column, or null when the shop switched the check off.
     */
    public function deniedColumn(): ?string
    {
        return $this->column('enrolment.denied_column');
    }

    /**
     * The active column of a lesson type, or null when the shop switched that check off.
     */
    public function activeColumn(string $type): ?string
    {
        return $this->column('active_columns.'.$type);
    }

    /**
     * `auto`, a class name, or null (drip switched off).
     */
    public function releaseService(): ?string
    {
        return $this->column('release_service');
    }

    /**
     * @return list<string>
     */
    public function releaseServiceCandidates(): array
    {
        $candidates = $this->value('release_service_candidates');

        return is_array($candidates) ? array_values(array_filter($candidates, static fn (mixed $class): bool => is_string($class) && $class !== '')) : [];
    }

    /**
     * The drip column of the part table, or null when the shop switched the drip check off.
     */
    public function releaseColumn(): ?string
    {
        return $this->column('release_column');
    }

    /**
     * Whether a key is present and null, so its check is switched off on purpose.
     */
    public function isSwitchedOff(string $key): bool
    {
        return Arr::has($this->raw, $key) && Arr::get($this->raw, $key) === null;
    }

    /**
     * Settings that cannot be used. Any problem makes the default rule refuse every subject.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        foreach (array_keys(self::DEFAULTS) as $key) {
            if ($key === 'release_service_candidates') {
                if (! is_array($this->value($key))) {
                    $problems[] = 'videocore.lesson_access.'.$key.' must be a list of class names';
                }

                continue;
            }

            $value = $this->value($key);
            $isOff = $value === null && ! in_array($key, self::REQUIRED, true);

            if (! $isOff && (! is_string($value) || trim($value) === '')) {
                $problems[] = 'videocore.lesson_access.'.$key.' must be a non-empty string'.(in_array($key, self::REQUIRED, true) ? '' : ' or null');
            }
        }

        return $problems;
    }

    /**
     * The effective settings in one line, for videocore:doctor.
     */
    public function describe(): string
    {
        $active = [];

        foreach (self::LESSON_TYPES as $type) {
            $active[] = $type.'='.($this->activeColumn($type) ?? 'off');
        }

        return sprintf(
            'enrolment %s(%s, %s), denied column %s; active columns %s; drip column %s, release service %s',
            $this->enrolmentTable() ?? '?',
            $this->enrolmentUserKey() ?? '?',
            $this->enrolmentWebinarKey() ?? '?',
            $this->deniedColumn() ?? 'off',
            implode(', ', $active),
            $this->releaseColumn() ?? 'off',
            $this->releaseService() ?? 'off',
        );
    }

    private function value(string $key): mixed
    {
        return Arr::has($this->raw, $key) ? Arr::get($this->raw, $key) : self::DEFAULTS[$key];
    }

    private function column(string $key): ?string
    {
        $value = $this->value($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
