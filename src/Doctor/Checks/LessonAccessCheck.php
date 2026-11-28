<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Contracts\LessonAccess;
use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Host\ContentCatalogue;
use Core45\VideoCore\Host\DefaultLessonAccess;
use Core45\VideoCore\Host\LessonAccessSettings;
use Core45\VideoCore\Host\ReleaseServiceResolver;
use Core45\VideoCore\Library\ContentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The lesson access rule and the lesson part of the content catalogue. OK names the effective settings
 * (defaults included). FAIL when:
 *
 * - the lesson catalogue is invalid ({@see ContentCatalogue::lessonProblems()}): every lesson is refused;
 * - a setting is unusable ({@see LessonAccessSettings::problems()}): every lesson is refused;
 * - the enrolment table or one of its key columns is missing: every lesson is refused;
 * - a configured denied column or active column is missing from its table: every enrolment, or every
 *   subject of that type, is refused;
 * - a check is switched off (explicit null) while the shop has the column it would read
 *   (`access_denied`, `active`, `webinar_release_step_id`): customers would get lessons the shop's own data
 *   says they must not.
 *
 * When the shop binds its own {@see LessonAccess}, only the catalogue is checked.
 */
#[CheckOrder(93)]
final readonly class LessonAccessCheck implements Check
{
    public function __construct(private ReleaseServiceResolver $releases) {}

    public function label(): string
    {
        return 'Lesson access';
    }

    public function run(DoctorContext $context): CheckResult
    {
        try {
            $problems = ContentCatalogue::lessonProblems();
            $rule = resolve(LessonAccess::class);
            $settings = LessonAccessSettings::current();

            if ($rule instanceof DefaultLessonAccess) {
                $problems = [...$problems, ...$settings->problems()];
                $problems = $problems === [] ? $this->schemaProblems($settings) : $problems;
            }
        } catch (Throwable) {
            return CheckResult::fail('the lesson tables cannot be read');
        }

        if ($problems !== []) {
            return CheckResult::fail(implode('; ', $problems));
        }

        if (! $rule instanceof DefaultLessonAccess) {
            return CheckResult::ok('the shop binds its own lesson access rule ('.$rule::class.')');
        }

        return CheckResult::ok($settings->describe());
    }

    /**
     * @return list<string>
     */
    private function schemaProblems(LessonAccessSettings $settings): array
    {
        $problems = [];
        $table = (string) $settings->enrolmentTable();

        if (! Schema::hasTable($table)) {
            return ['the enrolment table '.$table.' (videocore.lesson_access.enrolment.table) does not exist, so every lesson is refused'];
        }

        foreach ([(string) $settings->enrolmentUserKey(), (string) $settings->enrolmentWebinarKey()] as $column) {
            if (! Schema::hasColumn($table, $column)) {
                $problems[] = 'the enrolment table '.$table.' has no column '.$column.', so every lesson is refused';
            }
        }

        $deniedColumn = $settings->deniedColumn();
        $defaultDenied = (string) LessonAccessSettings::DEFAULTS['enrolment.denied_column'];

        if ($deniedColumn !== null && ! Schema::hasColumn($table, $deniedColumn)) {
            $problems[] = 'the denied column '.$deniedColumn.' (videocore.lesson_access.enrolment.denied_column) is missing from '.$table.', so every enrolment is refused; set it to null if the shop has no such column';
        } elseif ($deniedColumn === null && Schema::hasColumn($table, $defaultDenied)) {
            $problems[] = 'videocore.lesson_access.enrolment.denied_column is null but '.$table.' has the column '.$defaultDenied.', so denied customers would get their lessons';
        }

        foreach (LessonAccessSettings::LESSON_TYPES as $type) {
            $problems = [...$problems, ...$this->activeColumnProblems($settings, $type)];
        }

        $defaultRelease = (string) LessonAccessSettings::DEFAULTS['release_column'];

        if ($settings->isSwitchedOff('release_column') && $this->releases->partTableHasColumn($defaultRelease)) {
            $problems[] = 'videocore.lesson_access.release_column is null but the part table has the drip column '.$defaultRelease.', so locked parts would be shown';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function activeColumnProblems(LessonAccessSettings $settings, string $type): array
    {
        $class = ContentType::from($type)->modelClass();

        if ($class === null) {
            return [];
        }

        /** @var Model $model */
        $model = new $class;
        $schema = $model->getConnection()->getSchemaBuilder();
        $column = $settings->activeColumn($type);
        $default = (string) LessonAccessSettings::DEFAULTS['active_columns.'.$type];

        if ($column !== null && ! $schema->hasColumn($model->getTable(), $column)) {
            return ['the active column '.$column.' (videocore.lesson_access.active_columns.'.$type.') is missing from '.$model->getTable().', so every '.$type.' is refused'];
        }

        if ($column === null && $schema->hasColumn($model->getTable(), $default)) {
            return ['videocore.lesson_access.active_columns.'.$type.' is null but '.$model->getTable().' has the column '.$default.', so inactive content would be shown'];
        }

        return [];
    }
}
