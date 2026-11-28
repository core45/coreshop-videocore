<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Closure;
use Core45\VideoCore\Analytics\AnalyticsFailure;
use Core45\VideoCore\Analytics\AnalyticsQuery;
use Core45\VideoCore\Contracts\VideoCoreAnalyticsApi;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Mirror\VideoMirror;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared behaviour of the analytics pages: the permission, the filters from the query string, the one
 * place where a VideoCoreException becomes an AnalyticsFailure, and the video list of the filter bar
 * (read from the local mirror, never from the API).
 */
abstract class AnalyticsPageController extends Controller
{
    protected function authorizeAccess(): void
    {
        abort_if(Gate::denies((string) config('videocore.permissions.access')), Response::HTTP_FORBIDDEN, '403 Forbidden');
    }

    /**
     * @param  view-string  $view
     * @param  Closure(VideoCoreAnalyticsApi, AnalyticsQuery): array<string, mixed>  $load  Returns the view variables.
     * @param  array{video?: string, by?: list<string>, paged?: bool}  $bar  Filter bar: video = single|multi|none, by = offered values.
     * @param  array<string, mixed>  $extra  Extra view variables.
     */
    protected function page(Request $request, string $view, string $routeName, string $section, Closure $load, array $bar = [], array $extra = [], ?string $accountId = null): View
    {
        $this->authorizeAccess();

        $bar += ['video' => 'single', 'by' => [], 'paged' => false];
        $query = AnalyticsQuery::fromInput($request->query());

        if ($query->range !== 'custom' && ($query->from !== null || $query->to !== null)) {
            $query = new AnalyticsQuery($query->range, null, null, $query->videoId, $query->videoIds, $query->by, $query->page, $query->perPage, $query->refresh);
        }

        if ($bar['video'] === 'none') {
            $query = $query->withVideoId(null)->withVideoIds([]);
        }

        $data = [];
        $failure = null;

        try {
            $data = $load(resolve(VideoCoreAnalyticsApi::class), $query);
        } catch (VideoCoreException $exception) {
            $failure = AnalyticsFailure::fromException($exception);
        }

        return view($view, $data + $extra + [
            'query' => $query,
            'failure' => $failure,
            'routeName' => $routeName,
            'section' => $section,
            'bar' => $bar,
            'videos' => $this->videoChoices($accountId),
        ]);
    }

    /**
     * @return list<array{id: string, title: string}>
     */
    private function videoChoices(?string $accountId): array
    {
        $accountId ??= CurrentAccount::lastKnown();

        if ($accountId === null) {
            return [];
        }

        $choices = [];

        foreach (VideoMirror::forAccount($accountId)->query()->whereNull('deleted_at_remote')->orderBy('title')->get(['video_id', 'title']) as $video) {
            $choices[] = ['id' => $video->video_id, 'title' => (string) ($video->title ?? $video->video_id)];
        }

        return $choices;
    }
}
