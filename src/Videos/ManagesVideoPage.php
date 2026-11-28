<?php

declare(strict_types=1);

namespace Core45\VideoCore\Videos;

use Core45\VideoCore\Exceptions\VideoCoreException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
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
     * Turns a shared service's {@see ActionResult} into the page's redirect: success with a status, a refusal
     * with an error, input the package refused as a validation error of the form's bag, and input the API
     * refused as field errors with the old input.
     *
     * @throws ValidationException
     */
    protected function respond(ActionResult $result, string $videoId, string $section, string $bag, ?string $failureSection = null): RedirectResponse
    {
        if ($result->status === ActionStatus::Succeeded) {
            return $this->succeeded($videoId, $section, (string) $result->message);
        }

        if ($result->status === ActionStatus::Refused) {
            return $this->refused($videoId, $failureSection ?? $section, (string) $result->message);
        }

        if ($result->isLocalValidation) {
            throw ValidationException::withMessages($result->errors)->errorBag($bag);
        }

        $redirect = redirect()->to($this->pageUrl($videoId, $failureSection ?? $section))->withErrors($result->errors, $bag)->withInput();

        return $result->message === null ? $redirect : $redirect->with('videocore_error', $result->message);
    }

    protected function libraryUrl(): string
    {
        return Route::has('admin.videocore.library.index')
            ? route('admin.videocore.library.index')
            : route('admin.videocore.connection');
    }
}
