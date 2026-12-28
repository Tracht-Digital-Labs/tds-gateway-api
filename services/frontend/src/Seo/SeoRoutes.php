<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Seo;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Tds\CoreFrontendApi\Jobs\UrlFetch;
use Tds\Frontend\Contract\UserContext;

/** The panel page "Sichtbarkeit" (SEO, GEO, AEO). Admins only. */
final class SeoRoutes
{
    public static function register(App $app, ContainerInterface $c): void
    {
        $admin = static fn (callable $handler): callable => function (Request $req, Response $res, array $args = []) use ($c, $handler): Response {
            $user = $c->get(UserContext::class);
            if (!$user->isAuthenticated() || !$user->isAdmin()) {
                return self::json($res, ['error' => 'Forbidden'], $user->isAuthenticated() ? 403 : 401);
            }
            return $handler($req, $res, $args);
        };

        $app->get('/admin/seo', $admin(static fn (Request $req, Response $res): Response => self::json($res, $c->get(SeoMonitor::class)->overview())));

        $app->post('/admin/seo/pages/{id:[0-9]+}/check', $admin(
            static fn (Request $req, Response $res, array $args): Response => $c->get(SeoMonitor::class)->recheck((int) $args['id'])
                ? self::json($res, ['ok' => true])
                : self::json($res, ['error' => 'Diese Seite steht nicht mehr in der Sitemap.'], 404)
        ));

        $app->put('/admin/seo/sites', $admin(static function (Request $req, Response $res) use ($c): Response {
            $body = $req->getParsedBody();
            // The list replaces the stored one, so a body without it must not read as "delete all".
            if (!is_array($body) || !is_array($body['sites'] ?? null)) {
                return self::json($res, ['error' => 'Die Liste der Websites fehlt.'], 422);
            }
            $sites = [];
            try {
                foreach ($body['sites'] as $site) {
                    $site = self::site((array) $site);
                    $sites[$site['origin']] = $site;
                }
            } catch (\InvalidArgumentException $e) {
                return self::json($res, ['error' => $e->getMessage()], 422);
            }
            $c->get(SeoMonitor::class)->saveSites(array_values($sites));
            return self::json($res, ['ok' => true]);
        }));
    }

    /**
     * @param array<string,mixed> $in
     * @return array{origin:string,name:string,indexnowKey:string}
     */
    private static function site(array $in): array
    {
        $origin = rtrim(strtolower(trim((string) ($in['origin'] ?? ''))), '/');
        UrlFetch::assertAllowed($origin);
        if (preg_match('~^https://[a-z0-9.-]+$~', $origin) !== 1 || strlen($origin) > 191) {
            throw new \InvalidArgumentException("{$origin}: Bitte nur die Hauptadresse angeben, zum Beispiel https://beispiel.de.");
        }
        $name = trim((string) ($in['name'] ?? ''));
        $key = trim((string) ($in['indexnowKey'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new \InvalidArgumentException("{$origin}: Bitte einen Namen mit höchstens 100 Zeichen angeben.");
        }
        if ($key !== '' && preg_match('/^[A-Za-z0-9-]{8,128}$/', $key) !== 1) {
            throw new \InvalidArgumentException("{$origin}: Der IndexNow-Schlüssel hat 8 bis 128 Buchstaben, Ziffern oder Bindestriche.");
        }
        return ['origin' => $origin, 'name' => $name, 'indexnowKey' => $key];
    }

    /** @param array<string,mixed> $data */
    private static function json(Response $res, array $data, int $status = 200): Response
    {
        $res->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $res->withStatus($status)->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
    }
}
