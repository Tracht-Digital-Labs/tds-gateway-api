<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Jobs;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Tds\Frontend\Contract\UserContext;

/** The panel page "Zeitpläne" and the public tick that drives everything. */
final class JobRoutes
{
    /** The gateway marks its own calls with this request attribute; it cannot come from outside. */
    public const INTERNAL_TICK = 'tds.internal-tick';

    public static function register(App $app, ContainerInterface $c): void
    {
        $runner = static fn (): JobRunner => $c->get(JobRunner::class);
        $admin = static fn (callable $handler): callable => function (Request $req, Response $res, array $args = []) use ($c, $handler): Response {
            $user = $c->get(UserContext::class);
            if (!$user->isAuthenticated() || !$user->isAdmin()) {
                return self::json($res, ['error' => 'Forbidden'], $user->isAuthenticated() ? 403 : 401);
            }
            return $handler($req, $res, $args);
        };

        // Slim binds route handlers to the container, so none of them may be static.

        // Public on purpose: a call only runs what is due anyway, at most every
        // 20 seconds, and the answer says nothing about it. So a plain "fetch
        // this URL" task can drive the backend without a secret in its address.
        $app->map(['GET', 'POST'], '/jobs/tick', function (Request $req, Response $res) use ($runner): Response {
            $source = $req->getAttribute(self::INTERNAL_TICK) === true ? 'request' : 'extern';
            try {
                ignore_user_abort(true);
                $runner()->tick($source);
                return self::json($res, ['ok' => true]);
            } catch (\Throwable $e) {
                error_log('[tds-core] tick failed: ' . $e->getMessage());
                return self::json($res, ['ok' => false], 503);
            }
        });

        $app->get('/admin/jobs', $admin(static fn (Request $req, Response $res): Response => self::json($res, [
            'jobs' => $runner()->all(),
            'heartbeat' => $runner()->heartbeat(),
            'now' => time(),
        ])));

        $save = static function (?int $id, Request $req, Response $res) use ($runner): Response {
            $row = $id === null ? null : $runner()->find($id);
            if ($id !== null && $row === null) {
                return self::json($res, ['error' => 'Diesen Zeitplan gibt es nicht mehr.'], 404);
            }
            try {
                $saved = $runner()->save($id, self::input((array) $req->getParsedBody(), ($row['job_key'] ?? null) === null));
            } catch (\InvalidArgumentException $e) {
                return self::json($res, ['error' => $e->getMessage()], 422);
            }
            return self::json($res, ['id' => $saved], $id === null ? 201 : 200);
        };
        $app->post('/admin/jobs', $admin(static fn (Request $req, Response $res): Response => $save(null, $req, $res)));
        $app->put('/admin/jobs/{id:[0-9]+}', $admin(
            static fn (Request $req, Response $res, array $args): Response => $save((int) $args['id'], $req, $res)
        ));
        $app->delete('/admin/jobs/{id:[0-9]+}', $admin(
            static fn (Request $req, Response $res, array $args): Response => $runner()->delete((int) $args['id'])
                ? self::json($res, ['ok' => true])
                : self::json($res, ['error' => 'Diese Aufgabe gehört zu einem Modul. Sie lässt sich nur ausschalten.'], 409)
        ));
        $app->post('/admin/jobs/{id:[0-9]+}/run', $admin(
            static fn (Request $req, Response $res, array $args): Response => $runner()->runNow((int) $args['id'])
                ? self::json($res, ['ok' => true])
                : self::json($res, ['error' => 'Die Aufgabe läuft gerade schon.'], 409)
        ));
    }

    /**
     * @param array<string,mixed> $body
     * @return array{title?:string,url?:string,schedule:?string,runAt?:?int,enabled:bool}
     * @throws \InvalidArgumentException with a German message
     */
    private static function input(array $body, bool $custom): array
    {
        $schedule = $body['schedule'] ?? null;
        $schedule = is_string($schedule) ? trim($schedule) : null;
        $data = ['schedule' => $schedule, 'enabled' => ($body['enabled'] ?? true) === true];
        if ($schedule !== null && $schedule !== '') {
            CronSchedule::parse($schedule);
        }
        if (!$custom) {
            return ['schedule' => $schedule === '' ? null : $schedule] + $data;
        }
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            throw new \InvalidArgumentException('Bitte einen Namen mit höchstens 150 Zeichen angeben.');
        }
        $url = trim((string) ($body['url'] ?? ''));
        UrlFetch::assertAllowed($url);
        if (strlen($url) > 1000) {
            throw new \InvalidArgumentException('Die Adresse ist zu lang.');
        }
        if ($schedule === null || $schedule === '') {
            $runAt = is_int($body['runAt'] ?? null) ? $body['runAt'] : 0;
            if ($data['enabled'] && $runAt <= time()) {
                throw new \InvalidArgumentException('Bitte einen Zeitpunkt in der Zukunft oder einen Zeitplan angeben.');
            }
            return ['title' => $title, 'url' => $url, 'schedule' => '', 'runAt' => $runAt] + $data;
        }
        return ['title' => $title, 'url' => $url] + $data;
    }

    /** @param array<string,mixed> $data */
    private static function json(Response $res, array $data, int $status = 200): Response
    {
        $res->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $res->withStatus($status)->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
    }
}
