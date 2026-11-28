<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Data\Account;
use Core45\VideoCore\Enums\VideoState;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\PosterPlaceholder;
use Core45\VideoCore\Library\UsedInReference;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Library\VideoDuration;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Support\ByteFormatter;
use Core45\VideoCore\Support\ConnectionState;
use Core45\VideoCore\Support\ConnectionStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Yajra\DataTables\Facades\DataTables;

/**
 * The library list: a server-side DataTable fed from the local mirror. Rendering rows never calls the API;
 * only the page itself asks `GET /account` (cached by the client) for the quota cards and the notice.
 */
final class LibraryController extends Controller
{
    private const int MAX_PAGE_SIZE = 100;

    /** @var list<string> */
    private const array SHOWN_COLUMNS = ['poster', 'title', 'state', 'duration', 'size', 'protection', 'used_in', 'updated'];

    /** @var list<string> database columns behind the displayed columns that may be ordered */
    private const array ORDERABLE_COLUMNS = ['title', 'state', 'duration_seconds', 'source_bytes', 'require_signed_embed', 'remote_updated_at'];

    public function index(VideoCoreApi $api, UsedInScanner $scanner): View
    {
        $this->authorizeAccess();

        $status = ConnectionStatus::check($api);

        $account = $status->account;

        if ($account instanceof Account) {
            CurrentAccount::remember($account->accountId);
        }

        $accountId = $account instanceof Account ? $account->accountId : CurrentAccount::lastKnown();
        $configured = $status->state !== ConnectionState::NotConfigured;

        return view('videocore::admin.library.index', [
            'status' => $status,
            'configured' => $configured,
            'brokenReferences' => $configured && $accountId !== null ? $scanner->brokenReferences($accountId) : [],
            'stateFilters' => array_filter(VideoState::cases(), static fn (VideoState $state): bool => $state !== VideoState::Unknown),
            'syncUrl' => Route::has('admin.videocore.sync.run') && Gate::allows((string) config('videocore.permissions.manage'))
                ? route('admin.videocore.sync.run')
                : null,
        ]);
    }

    public function data(Request $request, UsedInScanner $scanner): JsonResponse
    {
        $this->authorizeAccess();

        $usedIn = $scanner->map();
        $accountId = CurrentAccount::lastKnown();
        $query = VideoCoreVideo::query()->forAccount($accountId ?? '');

        $state = $request->string('state')->toString();
        $showDeleted = $request->boolean('deleted') || $state === VideoState::Deleted->value;

        if (! $showDeleted) {
            $query->whereNull('deleted_at_remote');
        }

        if ($state !== '' && VideoState::tryFrom($state) !== null && VideoState::tryFrom($state) !== VideoState::Unknown) {
            $query->where('state', $state);
        }

        if ($request->boolean('unused')) {
            $query->whereNotIn('video_id', array_map(strval(...), array_keys($usedIn)));
        }

        if (! $request->has('order')) {
            $query->orderByDesc('remote_updated_at')->orderByDesc('id');
        }

        $length = (int) $request->input('length', 25);
        $request->merge(['length' => $length < 1 ? self::MAX_PAGE_SIZE : min($length, self::MAX_PAGE_SIZE)]);

        $request->merge($this->sanitizedTableRequest($request));

        return DataTables::eloquent($query)
            ->filter(function ($builder) use ($request): void {
                $term = trim((string) $request->input('search.value', ''));

                if ($term !== '') {
                    $builder->whereRaw("title like ? escape '!'", ['%'.preg_replace('/[!%_]/', '!$0', $term).'%']);
                }
            })
            ->addColumn('poster', fn (VideoCoreVideo $video): string => $this->cell('poster', $video, $usedIn))
            ->editColumn('title', fn (VideoCoreVideo $video): string => $this->cell('title', $video, $usedIn))
            ->editColumn('state', fn (VideoCoreVideo $video): string => $this->cell('state', $video, $usedIn))
            ->addColumn('duration', fn (VideoCoreVideo $video): string => VideoDuration::format($video->duration_seconds))
            ->addColumn('size', fn (VideoCoreVideo $video): string => $video->source_bytes === null ? '–' : ByteFormatter::format($video->source_bytes))
            ->addColumn('protection', fn (VideoCoreVideo $video): string => __($video->require_signed_embed ? 'videocore::library.protection.protected' : 'videocore::library.protection.public'))
            ->addColumn('used_in', fn (VideoCoreVideo $video): string => $this->cell('used-in', $video, $usedIn))
            ->addColumn('updated', fn (VideoCoreVideo $video): string => $video->remote_updated_at->timezone((string) config('app.timezone'))->format('d.m.Y H:i'))
            ->only(['poster', 'title', 'state', 'duration', 'size', 'protection', 'used_in', 'updated'])
            ->rawColumns(['poster', 'title', 'state', 'used_in'])
            ->toJson();
    }

    /**
     * Only the displayed, sortable columns may be ordered, no column is searchable on its own, and a regex
     * search is switched off (the global title search above is the only filter).
     *
     * @return array<string, mixed>
     */
    private function sanitizedTableRequest(Request $request): array
    {
        $columns = $request->input('columns', []);
        $columns = is_array($columns) ? $columns : [];
        $clean = [];

        foreach ($columns as $index => $column) {
            $data = is_array($column) ? (string) ($column['data'] ?? '') : '';
            $name = is_array($column) ? (string) ($column['name'] ?? '') : '';
            $orderable = in_array($data, self::SHOWN_COLUMNS, true) && in_array($name, self::ORDERABLE_COLUMNS, true);
            $clean[$index] = [
                'data' => in_array($data, self::SHOWN_COLUMNS, true) ? $data : 'poster',
                'name' => $orderable ? $name : (in_array($data, self::SHOWN_COLUMNS, true) ? $data : 'poster'),
                'searchable' => 'false',
                'orderable' => $orderable ? 'true' : 'false',
                'search' => ['value' => '', 'regex' => 'false'],
            ];
        }

        $order = [];

        foreach ((array) $request->input('order', []) as $entry) {
            $index = is_array($entry) ? ($entry['column'] ?? null) : null;

            if ((is_int($index) || (is_string($index) && ctype_digit($index))) && ($clean[(int) $index]['orderable'] ?? 'false') === 'true') {
                $order[] = ['column' => (int) $index, 'dir' => ($entry['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc'];
            }
        }

        return [
            'columns' => $clean,
            'order' => $order,
            'search' => ['value' => (string) $request->input('search.value', ''), 'regex' => 'false'],
        ];
    }

    /**
     * @param  array<string, list<UsedInReference>>  $usedIn
     */
    private function cell(string $name, VideoCoreVideo $video, array $usedIn): string
    {
        $references = $usedIn[$video->video_id] ?? [];
        $items = [];

        foreach ($references as $reference) {
            $items[$reference->itemKey()] ??= $reference;
        }

        $view = match ($name) {
            'poster' => 'videocore::admin.library.partials.cell-poster',
            'title' => 'videocore::admin.library.partials.cell-title',
            'state' => 'videocore::admin.library.partials.cell-state',
            default => 'videocore::admin.library.partials.cell-used-in',
        };

        return view($view, [
            'video' => $video,
            'items' => array_values($items),
            'detailUrl' => Route::has('admin.videocore.library.show') ? route('admin.videocore.library.show', $video->video_id) : null,
            'posterUrl' => $video->has_poster && ! $video->isTombstone() ? route('admin.videocore.library.poster', $video->video_id) : PosterPlaceholder::dataUri(),
        ])->render();
    }

    private function authorizeAccess(): void
    {
        abort_if(Gate::denies((string) config('videocore.permissions.access')), Response::HTTP_FORBIDDEN, '403 Forbidden');
    }
}
