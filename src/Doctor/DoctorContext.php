<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor;

use Core45\VideoCore\Api\Transport;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

/**
 * What the checks share during one doctor run: config access and the one live probe request. The
 * probe goes through the Transport directly (never the cache, never a bound fake), because the doctor
 * must test the real server and needs the response headers.
 */
final class DoctorContext
{
    private ?Probe $probe = null;

    public function __construct(
        private readonly Transport $transport,
        private readonly ConfigRepository $config,
    ) {}

    public function config(string $key): mixed
    {
        return $this->config->get('videocore.'.$key);
    }

    public function isConfigured(): bool
    {
        return $this->transport->isConfigured();
    }

    /**
     * Makes the probe request once per run.
     */
    public function probe(): Probe
    {
        if ($this->probe instanceof Probe) {
            return $this->probe;
        }

        try {
            $this->probe = new Probe(response: $this->transport->get('/account'));
        } catch (VideoCoreNotConfigured $exception) {
            $this->probe = new Probe(notConfigured: $exception);
        } catch (VideoCoreUnavailable $exception) {
            $this->probe = new Probe(unavailable: $exception);
        } catch (VideoCoreApiException $exception) {
            $this->probe = new Probe(apiError: $exception);
        }

        return $this->probe;
    }
}
