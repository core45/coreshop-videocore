<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared plumbing of the video page controllers: permission checks and redirects back to the page
 * with a status or an error (contract section 13 refusals are translated by ApiMessages).
 */
trait ManagesVideoPage
{
    protected function authorizeView(): void
    {
        abort_if(Gate::denies((string) config('videocore.permissions.access')), Response::HTTP_FORBIDDEN, '403 Forbidden');
    }

    protected function authorizeManage(): void
    {
        abort_if(Gate::denies((string) config('videocore.permissions.manage')), Response::HTTP_FORBIDDEN, '403 Forbidden');
    }

    protected function pageUrl(string $videoId, string $section = ''): string
    {
        return route('admin.videocore.library.show', ['video' => $videoId]).($section !== '' ? '#'.$section : '');
    }

    protected function succeeded(string $videoId, string $section, string $message): RedirectResponse
    {
        return redirect()->to($this->pageUrl($videoId, $section))->with('videocore_status', $message);
    }

    protected function failed(string $videoId, string $section, VideoCoreException $exception): RedirectResponse
    {
        return redirect()->to($this->pageUrl($videoId, $section))->with('videocore_error', ApiMessages::forException($exception));
    }

    protected function refused(string $videoId, string $section, string $message): RedirectResponse
    {
        return redirect()->to($this->pageUrl($videoId, $section))->with('videocore_error', $message);
    }

    /**
     * A 422 `validation_failed` answer mapped onto the form's fields (the `embed.` prefix dropped);
     * any other refusal becomes the page-level error message.
     *
     * @param  list<string>  $fields
     */
    protected function failedOnForm(string $videoId, string $section, string $bag, VideoCoreException $exception, array $fields): RedirectResponse
    {
        if (! $exception instanceof VideoCoreApiException || ! $exception->is('validation_failed') || $exception->errors === []) {
            return $this->failed($videoId, $section, $exception);
        }

        $messages = [];

        foreach ($exception->errors as $path => $texts) {
            $field = str_starts_with($path, 'embed.') ? substr($path, 6) : $path;
            $messages[in_array($field, $fields, true) ? $field : 'general'][] = $texts[0] ?? ApiMessages::forException($exception);
        }

        return redirect()->to($this->pageUrl($videoId, $section))
            ->withErrors($messages, $bag)
            ->withInput()
            ->with('videocore_error', __('videocore::videos.errors.validation_failed'));
    }

    protected function libraryUrl(): string
    {
        return Route::has('admin.videocore.library.index')
            ? route('admin.videocore.library.index')
            : route('admin.videocore.connection');
    }
}
