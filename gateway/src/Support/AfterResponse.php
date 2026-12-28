<?php
declare(strict_types=1);

namespace Tds\ApiGateway\Support;

use Slim\Psr7\Factory\ServerRequestFactory;
use Tds\ApiGateway\Dispatch\InProcessDispatcher;

/**
 * Lets the backend do its scheduled work after an ordinary request.
 *
 * The host starts no process of its own, so requests are the clock: at most
 * once a minute one of them, already answered, also runs the frontend API's
 * `/jobs/tick`. That goes through the dispatcher, because only there does the
 * service see its own `.env`, and as a fresh request, so nothing runs with the
 * visitor's login.
 */
final class AfterResponse
{
    private const INTERVAL = 60;
    /** Must match Tds\CoreFrontendApi\Jobs\JobRoutes::INTERNAL_TICK. */
    private const ATTRIBUTE = 'tds.internal-tick';

    /** @param ?callable(): bool $finish sends the response; false when this SAPI cannot */
    public function __construct(
        private readonly InProcessDispatcher $dispatcher,
        /** The service that owns `/jobs/tick`. */
        private readonly string $prefix,
        private readonly string $stateDir,
        private readonly mixed $finish = null,
    ) {
    }

    /** @param string $path of the request just answered */
    public function run(string $path): bool
    {
        if ($path === '/jobs/tick' || !$this->dispatcher->knows($this->prefix)) {
            return false;
        }
        try {
            if (!$this->claim()) {
                return false;
            }
            // Without this the visitor would wait for the work.
            if (!($this->finish ?? self::finish(...))()) {
                return false;
            }
            ignore_user_abort(true);
            $request = (new ServerRequestFactory())->createServerRequest('POST', '/jobs/tick')
                ->withAttribute(self::ATTRIBUTE, true);
            $this->dispatcher->dispatch($request, $this->prefix, '/jobs/tick');
            return true;
        } catch (\Throwable $e) {
            error_log('[gateway] scheduled work failed: ' . $e->getMessage());
            return false;
        }
    }

    /** One request a minute; the others leave after a look at a file's age. */
    private function claim(): bool
    {
        $marker = $this->stateDir . '/.jobs-tick';
        clearstatcache(true, $marker);
        if (is_file($marker) && time() - (int) filemtime($marker) < self::INTERVAL) {
            return false;
        }
        if (!is_dir($this->stateDir) && !@mkdir($this->stateDir, 0775, true) && !is_dir($this->stateDir)) {
            return false;
        }
        $handle = @fopen($marker, 'c');
        if ($handle === false) {
            return false;
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                return false;
            }
            clearstatcache(true, $marker);
            $fresh = fstat($handle)['size'] > 0 && time() - (int) filemtime($marker) < self::INTERVAL;
            if ($fresh) {
                return false;
            }
            ftruncate($handle, 0);
            fwrite($handle, (string) time());
            fflush($handle);
            return true;
        } finally {
            fclose($handle);
        }
    }

    private static function finish(): bool
    {
        foreach (['fastcgi_finish_request', 'litespeed_finish_request'] as $function) {
            if (function_exists($function)) {
                $function();
                return true;
            }
        }
        return false;
    }
}
