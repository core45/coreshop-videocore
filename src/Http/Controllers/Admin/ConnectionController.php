<?php

declare(strict_types=1);

namespace Core45\VideoCore\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Support\ConnectionStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class ConnectionController extends Controller
{
    public function show(VideoCoreApi $api): View
    {
        abort_if(Gate::denies((string) config('videocore.permissions.access')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $status = ConnectionStatus::check($api);

        return view('videocore::admin.connection', [
            'checks' => [
                'url' => $this->isSet(config('videocore.url')),
                'api_key' => $this->isSet(config('videocore.api_key')),
                'embed_secret' => $this->isSet(config('videocore.embed_secret')),
                'origins' => $this->isSet(config('videocore.origins')),
            ],
            'status' => $status,
            'panelUrl' => $this->panelUrl(),
            'actionUrl' => $this->sameSiteUrl($status->actionUrl),
        ]);
    }

    /**
     * "Check again": forgets the cached account answer, then shows the page, which asks the server.
     */
    public function check(VideoCoreApi $api): RedirectResponse
    {
        abort_if(Gate::denies((string) config('videocore.permissions.manage')), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $api->forgetCache();

        return to_route('admin.videocore.connection');
    }

    private function isSet(mixed $value): bool
    {
        return is_array($value) ? $value !== [] : is_string($value) && trim($value) !== '';
    }

    /**
     * The VideoCore base URL, offered as the link to the panel. Only an http(s) URL is used.
     */
    private function panelUrl(): ?string
    {
        $url = config('videocore.url');

        if (! is_string($url) || ! preg_match('#^https?://#i', trim($url))) {
            return null;
        }

        return rtrim(trim($url), '/');
    }

    /**
     * A link the API sent with an error ("action") is shown only when it points at the configured
     * VideoCore host, so a wrong answer can never send an admin to another site.
     */
    private function sameSiteUrl(?string $candidate): ?string
    {
        $panel = $this->panelUrl();

        if ($candidate === null || $panel === null) {
            return null;
        }

        $candidateHost = parse_url($candidate, PHP_URL_HOST);
        $scheme = parse_url($candidate, PHP_URL_SCHEME);

        return is_string($candidateHost)
            && in_array(is_string($scheme) ? strtolower($scheme) : '', ['http', 'https'], true)
            && strcasecmp($candidateHost, (string) parse_url($panel, PHP_URL_HOST)) === 0
            ? $candidate
            : null;
    }
}
