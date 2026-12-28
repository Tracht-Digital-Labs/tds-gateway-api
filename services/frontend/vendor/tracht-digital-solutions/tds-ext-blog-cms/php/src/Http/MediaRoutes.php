<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Http;

use Closure;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\App;
use Tds\Ext\BlogCms\Domain\BlogRepository;
use Tds\Ext\BlogCms\Domain\MediaRepository;
use Tds\Ext\BlogCms\Support\MediaFile;
use Tds\Frontend\Contract\ModuleHttp;
use Tds\Frontend\Contract\UserContext;

/**
 * Article images: upload, list, describe and delete in the panel, and the
 * public read.
 *
 * The public read is requested by visitors' browsers and by the crawlers that
 * draw link previews. Neither has a site key, so it must stay outside
 * `siteKeyRoutes()`: hence `/content/blog-media`, not `/content/blog/media`.
 */
final class MediaRoutes
{
    use ModuleHttp;

    private const MEDIA = '/blogs/{blog:[a-z0-9-]+}/media';
    private const KEY = '/{key:[a-f0-9]{24}}';

    public static function register(App $app, ?ContainerInterface $c): void
    {
        $app->get('/content/blog-media' . self::KEY, function (Request $req, Response $res, array $args) use ($c): Response {
            try {
                $file = $c->get(MediaRepository::class)->file((string) $args['key']);
            } catch (\Throwable) {
                $file = null;
            }
            if ($file === null) {
                return self::json($res, ['error' => 'Not found'], 404);
            }
            $res->getBody()->write($file['content']);
            $res = $res
                ->withHeader('Content-Type', $file['mime_type'])
                ->withHeader('Content-Length', (string) strlen($file['content']));
            foreach (MediaFile::HEADERS as $name => $value) {
                $res = $res->withHeader($name, $value);
            }
            return $res;
        });

        $app->get(self::MEDIA, self::guarded($c, 'blog:read', static fn (Request $req, Response $res, int $blogId): Response =>
            self::json($res, ['media' => array_map(self::shape(...), $c->get(MediaRepository::class)->all($blogId))])));

        // Multipart: the image under "file", its description under "alt".
        $app->post(self::MEDIA, self::guarded($c, 'blog:write', static function (Request $req, Response $res, int $blogId) use ($c): Response {
            $file = $req->getUploadedFiles()['file'] ?? null;
            if (!$file instanceof UploadedFileInterface) {
                return self::json($res, ['error' => 'Es wurde keine Datei übertragen.'], 400);
            }
            $tooLarge = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                || (int) $file->getSize() > MediaFile::MAX_BYTES;
            if ($tooLarge) {
                return self::json($res, ['error' => 'Das Bild ist größer als 3 MB.'], 413);
            }
            if ($file->getError() !== UPLOAD_ERR_OK) {
                return self::json($res, ['error' => 'Die Datei kam unvollständig an.'], 400);
            }
            $bytes = (string) $file->getStream();
            $image = MediaFile::inspect($bytes);
            if ($image === null) {
                return self::json($res, ['error' => 'Angenommen werden JPEG, PNG und WebP.'], 415);
            }
            $key = MediaFile::newKey();
            $filename = MediaFile::sanitizeFilename((string) $file->getClientFilename());
            $alt = self::alt((array) $req->getParsedBody());
            $c->get(MediaRepository::class)->create($blogId, $key, $filename, $alt, $image, $bytes);
            return self::json($res, ['media' => [
                'key' => $key,
                'filename' => $filename,
                'alt' => $alt,
                'aiGenerated' => false,
                'width' => $image['width'],
                'height' => $image['height'],
                'sizeBytes' => strlen($bytes),
                'usedIn' => [],
            ]], 201);
        }));

        $app->put(self::MEDIA . self::KEY, self::guarded($c, 'blog:write', static function (Request $req, Response $res, int $blogId, array $args) use ($c): Response {
            $media = $c->get(MediaRepository::class);
            if (!$media->exists($blogId, (string) $args['key'])) {
                return self::json($res, ['error' => 'Not found'], 404);
            }
            $body = (array) $req->getParsedBody();
            $media->describe(
                $blogId,
                (string) $args['key'],
                array_key_exists('alt', $body) ? self::alt($body) : null,
                is_bool($body['aiGenerated'] ?? null) ? $body['aiGenerated'] : null,
            );
            return self::json($res, ['ok' => true]);
        }));

        // An image an article shows is not deleted: the article would keep a
        // broken picture, in its cached pages too.
        $app->delete(self::MEDIA . self::KEY, self::guarded($c, 'blog:write', static function (Request $req, Response $res, int $blogId, array $args) use ($c): Response {
            $media = $c->get(MediaRepository::class);
            $key = (string) $args['key'];
            $usedIn = $media->usedIn($blogId, $key);
            if ($usedIn !== []) {
                return self::json($res, ['error' => 'Das Bild wird noch verwendet: ' . implode(', ', $usedIn), 'usedIn' => $usedIn], 409);
            }
            return $media->delete($blogId, $key)
                ? self::json($res, ['ok' => true])
                : self::json($res, ['error' => 'Not found'], 404);
        }));
    }

    /**
     * Check the permission and resolve the blog, then run the handler with its id.
     *
     * @param Closure(Request, Response, int, array<string,string>): Response $handle
     */
    private static function guarded(?ContainerInterface $c, string $permission, Closure $handle): Closure
    {
        // Not static: Slim binds a route closure to the container.
        return function (Request $req, Response $res, array $args) use ($c, $permission, $handle): Response {
            if (($deny = MediaRoutes::require($c->get(UserContext::class), $permission, $res)) !== null) {
                return $deny;
            }
            $blog = $c->get(BlogRepository::class)->findBlog((string) $args['blog']);
            return $blog === null
                ? MediaRoutes::json($res, ['error' => 'Blog not found'], 404)
                : $handle($req, $res, (int) $blog['id'], $args);
        };
    }

    /** @param array<string,mixed> $body */
    private static function alt(array $body): string
    {
        $alt = is_scalar($body['alt'] ?? null) ? (string) $body['alt'] : '';
        // It goes into a markdown image, where these would end the description.
        return mb_substr(trim((string) preg_replace('/[\[\]\s]+/u', ' ', $alt)), 0, 300);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function shape(array $row): array
    {
        return [
            'key' => (string) $row['media_key'],
            'filename' => (string) $row['filename'],
            'alt' => (string) $row['alt'],
            'aiGenerated' => (bool) $row['ai_generated'],
            'width' => (int) $row['width'],
            'height' => (int) $row['height'],
            'sizeBytes' => (int) $row['size_bytes'],
            'usedIn' => $row['used_in'],
        ];
    }
}
