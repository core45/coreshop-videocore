<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

use Illuminate\Database\Eloquent\Model;

/**
 * A lesson subject named by type and id (what the sign endpoint receives), optionally with its model
 * already loaded (what a page renders). The model is looked up once, through the catalogue model of the
 * type; a subject whose model cannot be found is "unresolvable" and every access check refuses it.
 */
final class LessonSubject
{
    private bool $looked;

    public function __construct(
        public readonly LessonSubjectType $type,
        public readonly int $id,
        private ?Model $model = null,
    ) {
        $this->looked = $model !== null;
    }

    public static function fromModel(Model $model): ?self
    {
        $type = LessonSubjectType::fromModel($model);
        $key = $model->getKey();

        if ($type === null || ! is_numeric($key)) {
            return null;
        }

        return new self($type, (int) $key, $model);
    }

    public function model(): ?Model
    {
        if (! $this->looked) {
            $this->looked = true;
            $class = $this->type->modelClass();
            $this->model = $class === null || $this->id < 1 ? null : $class::query()->find($this->id);
        }

        return $this->model;
    }
}
