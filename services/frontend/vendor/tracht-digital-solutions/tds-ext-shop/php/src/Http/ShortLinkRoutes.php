<?php
declare(strict_types=1);

namespace Tds\Ext\Shop\Http;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Tds\Ext\Shop\Domain\ShortLinkRepository;
use Tds\Frontend\Contract\ModuleHttp;
use Tds\Frontend\Contract\UserContext;

/**
 * Affiliate short links: maintained in the panel, resolved by the shop's
 * `/go/<slug>` route.
 */
final class ShortLinkRoutes
{
    use ModuleHttp;

    public static function register(App $app, ?ContainerInterface $c, string $shopBaseUrl): void
    {
        // The shop's server calls this, so it stays behind the site key.
        $app->get('/content/shop/link/{slug:[a-z0-9-]+}/target', function (Request $req, Response $res, array $args) use ($c): Response {
            try {
                $url = $c->get(ShortLinkRepository::class)->follow((string) $args['slug']);
            } catch (\Throwable) {
                $url = null;
            }
            return $url === null
                ? self::json($res, ['error' => 'Not found'], 404)
                : self::json($res, ['url' => $url]);
        });

        $app->get('/shop/links', function (Request $req, Response $res) use ($c, $shopBaseUrl): Response {
            if (($deny = self::require($c->get(UserContext::class), 'shop:read', $res)) !== null) {
                return $deny;
            }
            return self::json($res, ['links' => array_map(static fn (array $l): array => [
                'id' => (int) $l['id'],
                'slug' => (string) $l['slug'],
                'label' => (string) $l['label'],
                'target' => (string) $l['target_url'],
                'url' => $shopBaseUrl . '/go/' . $l['slug'],
                'active' => (bool) $l['active'],
                'clicks' => (int) $l['clicks'],
            ], $c->get(ShortLinkRepository::class)->all())]);
        });

        $app->post('/shop/links', function (Request $req, Response $res) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'shop:write', $res)) !== null) {
                return $deny;
            }
            $links = $c->get(ShortLinkRepository::class);
            $body = (array) $req->getParsedBody();
            $slug = self::text($body, 'slug');
            $label = self::text($body, 'label');
            $target = self::text($body, 'target');
            if (($problem = ShortLinkRepository::problem($slug, $label, $target)) !== null) {
                return self::json($res, ['error' => $problem], 422);
            }
            if ($links->slugExists($slug)) {
                return self::json($res, ['error' => "Das Kürzel „{$slug}“ ist schon vergeben."], 409);
            }
            $links->create($slug, $label, $target);
            return self::json($res, ['ok' => true], 201);
        });

        // The slug is fixed: published articles carry it.
        $app->put('/shop/links/{id:[0-9]+}', function (Request $req, Response $res, array $args) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'shop:write', $res)) !== null) {
                return $deny;
            }
            $links = $c->get(ShortLinkRepository::class);
            $link = $links->find((int) $args['id']);
            if ($link === null) {
                return self::json($res, ['error' => 'Not found'], 404);
            }
            $body = (array) $req->getParsedBody() + ['label' => $link['label'], 'target' => $link['target_url'], 'active' => $link['active']];
            $label = self::text($body, 'label');
            $target = self::text($body, 'target');
            if (($problem = ShortLinkRepository::problem((string) $link['slug'], $label, $target)) !== null) {
                return self::json($res, ['error' => $problem], 422);
            }
            $links->update((int) $link['id'], $label, $target, (bool) $body['active']);
            return self::json($res, ['ok' => true]);
        });

        $app->delete('/shop/links/{id:[0-9]+}', function (Request $req, Response $res, array $args) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'shop:write', $res)) !== null) {
                return $deny;
            }
            $c->get(ShortLinkRepository::class)->delete((int) $args['id']);
            return self::json($res, ['ok' => true]);
        });
    }

    /** @param array<string,mixed> $body */
    private static function text(array $body, string $key): string
    {
        return is_scalar($body[$key] ?? null) ? trim((string) $body[$key]) : '';
    }
}
