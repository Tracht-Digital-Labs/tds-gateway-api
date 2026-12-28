<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Newsletter;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Tds\Ext\BlogCms\Domain\BlogRepository;
use Tds\Ext\BlogCms\Support\CacheOrigin;
use Tds\Frontend\Contract\Mailer;
use Tds\Frontend\Contract\ModuleHttp;
use Tds\Frontend\Contract\SiteConnections;
use Tds\Frontend\Contract\UserContext;

/**
 * The newsletter's routes: signup, confirmation and unsubscribing for the
 * public site, the subscriber list and the issues for the panel.
 *
 * The public routes are called by a visitor's browser, which has no site key.
 * They must stay outside every prefix in `BlogCmsModule::siteKeyRoutes()`.
 */
final class NewsletterRoutes
{
    use ModuleHttp;

    private const LANGS = ['de', 'en'];
    private const CONFIRM_SECONDS = 48 * 3600;
    /** One confirmation mail per address in this time, whoever asks for it. */
    private const RESEND_SECONDS = 600;
    private const RATE_MAX = 5;
    private const RATE_WINDOW_SECONDS = 600;
    private const SUBJECT_MAX = 200;
    private const INTRO_MAX = 5000;
    private const POSTS_MAX = 10;
    /** One send request stops at whichever comes first. */
    private const BATCH_SIZE = 20;
    private const BATCH_SECONDS = 20;
    /** Longer than any single send request can take. */
    private const STALE_SECONDS = 600;

    public static function register(App $app): void
    {
        $c = $app->getContainer();
        self::registerPublic($app, $c);
        self::registerSubscribers($app, $c);
        self::registerIssues($app, $c);
    }

    private static function registerPublic(App $app, ?ContainerInterface $c): void
    {
        // The answer is the same for a new, a pending and a confirmed address,
        // so the form cannot be used to find out who subscribed.
        $app->post('/newsletter/subscribe', function (Request $req, Response $res) use ($c): Response {
            $body = (array) $req->getParsedBody();
            // Honeypot: a filled hidden "website" field means a bot. Accept silently.
            if (self::text($body['website'] ?? null) !== '') {
                return self::json($res, ['ok' => true], 202);
            }
            $email = self::emailAddress($body['email'] ?? null);
            if ($email === null) {
                return self::json($res, ['error' => 'A valid email is required'], 422);
            }
            $lang = self::lang($body['lang'] ?? null);

            $blogs = $c->get(BlogRepository::class);
            $default = $blogs->defaultBlog();
            $blog = $default === null ? null : $blogs->findBlogById((int) $default['id']);
            $mail = $blog === null ? null : self::mail($c, $blog);
            $mailer = $c->get(Mailer::class);
            if ($blog === null || $mail === null || !$mailer->isConfigured()) {
                error_log('[blog-cms] newsletter signup refused: no blog, no blog origin or no mailer configured');
                return self::json($res, ['error' => 'Newsletter is not available'], 503);
            }

            $subscribers = $c->get(SubscriberRepository::class);
            $subscribers->purgeExpired(self::at());
            $ipHash = self::clientIpHash($req);
            if ($ipHash !== null && $subscribers->mailsFromIp($ipHash, self::at(-self::RATE_WINDOW_SECONDS)) >= self::RATE_MAX) {
                return self::json($res, ['error' => 'Too many requests'], 429);
            }
            $known = $subscribers->findByEmail((int) $blog['id'], $email);
            $recentlyMailed = $known !== null && $known['mail_sent_at'] !== null
                && $known['mail_sent_at'] > self::at(-self::RESEND_SECONDS);
            if ($known !== null && ($known['status'] === 'confirmed' || $recentlyMailed)) {
                return self::json($res, ['ok' => true], 202);
            }

            $token = bin2hex(random_bytes(24));
            $hash = self::hashToken($token);
            $unsubscribe = $subscribers->savePending(
                (int) $blog['id'],
                $email,
                $lang,
                $hash,
                self::at(self::CONFIRM_SECONDS),
                $ipHash,
                self::at(),
            );
            try {
                $mailer->send($mail->confirmation($email, $lang, $token, $unsubscribe));
            } catch (\Throwable $e) {
                error_log('[blog-cms] newsletter confirmation mail failed: ' . get_class($e));
                $subscribers->clearMailSent($hash);
                return self::json($res, ['error' => 'The confirmation mail could not be sent'], 503);
            }
            return self::json($res, ['ok' => true], 202);
        });

        $app->post('/newsletter/confirm', function (Request $req, Response $res) use ($c): Response {
            $token = self::token($req);
            if ($token === null || !$c->get(SubscriberRepository::class)->confirm(self::hashToken($token), self::at())) {
                return self::json($res, ['error' => 'The link is invalid or has expired'], 404);
            }
            return self::json($res, ['ok' => true]);
        });

        // An unknown token answers like a known one: the address is not on the
        // list either way, and a second click is no error.
        $app->post('/newsletter/unsubscribe', function (Request $req, Response $res) use ($c): Response {
            $token = self::token($req);
            if ($token === null) {
                return self::json($res, ['error' => 'token is required'], 422);
            }
            $c->get(SubscriberRepository::class)->unsubscribe($token);
            return self::json($res, ['ok' => true]);
        });
    }

    private static function registerSubscribers(App $app, ?ContainerInterface $c): void
    {
        // Its own list, because `GET /blogs` needs blog:read.
        $app->get('/newsletter/blogs', function (Request $req, Response $res) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'newsletter:read', $res)) !== null) {
                return $deny;
            }
            return self::json($res, ['blogs' => array_map(
                static fn (array $b): array => ['blog_key' => $b['blog_key'], 'name' => $b['name']],
                $c->get(BlogRepository::class)->blogs(),
            )]);
        });

        $app->get('/blogs/{blog:[a-z0-9-]+}/newsletter/subscribers', self::forBlog($c, 'newsletter:read',
            static function (Request $req, Response $res, array $blog) use ($c): Response {
                $q = $req->getQueryParams();
                $status = in_array($q['status'] ?? null, SubscriberRepository::STATUSES, true) ? $q['status'] : null;
                $subscribers = $c->get(SubscriberRepository::class);
                $subscribers->purgeExpired(self::at());
                return self::json($res, [
                    ...$subscribers->list((int) $blog['id'], $status, mb_substr(self::text($q['q'] ?? null), 0, 120)),
                    'counts' => $subscribers->counts((int) $blog['id']),
                ]);
            }));

        $app->delete('/blogs/{blog:[a-z0-9-]+}/newsletter/subscribers/{id:[0-9]+}', self::forBlog($c, 'newsletter:write',
            static fn (Request $req, Response $res, array $blog, array $args): Response =>
                $c->get(SubscriberRepository::class)->remove((int) $blog['id'], (int) $args['id'])
                    ? self::json($res, ['ok' => true])
                    : self::json($res, ['error' => 'Subscriber not found'], 404)));
    }

    private static function registerIssues(App $app, ?ContainerInterface $c): void
    {
        $issues = '/blogs/{blog:[a-z0-9-]+}/newsletter/issues';

        // The published posts an issue can link to.
        $app->get('/blogs/{blog:[a-z0-9-]+}/newsletter/posts', self::forBlog($c, 'newsletter:read',
            static fn (Request $req, Response $res, array $blog): Response => self::json($res, ['posts' => array_map(
                static fn (array $p): array => ['slug' => $p['slug'], 'lang' => $p['lang'], 'title' => $p['title']],
                array_slice($c->get(BlogRepository::class)->publicPosts((int) $blog['id'], null, 100, null), 0, 100),
            )])));

        $app->get($issues, self::forBlog($c, 'newsletter:read',
            static fn (Request $req, Response $res, array $blog): Response =>
                self::json($res, ['issues' => $c->get(IssueRepository::class)->list((int) $blog['id'])])));

        $app->post($issues, self::forBlog($c, 'newsletter:write',
            static function (Request $req, Response $res, array $blog) use ($c): Response {
                $data = self::issueInput($req);
                return is_string($data)
                    ? self::json($res, ['error' => $data], 422)
                    : self::json($res, ['id' => $c->get(IssueRepository::class)->create((int) $blog['id'], $data, self::at())], 201);
            }));

        $app->put($issues . '/{id:[0-9]+}', self::forIssue($c,
            static function (Request $req, Response $res, array $blog, array $issue) use ($c): Response {
                if ($issue['status'] !== 'draft') {
                    return self::json($res, ['error' => 'Only a draft can be changed'], 409);
                }
                $data = self::issueInput($req);
                if (is_string($data)) {
                    return self::json($res, ['error' => $data], 422);
                }
                $c->get(IssueRepository::class)->update($issue['id'], $data);
                return self::json($res, ['ok' => true]);
            }));

        $app->delete($issues . '/{id:[0-9]+}', self::forIssue($c,
            static fn (Request $req, Response $res, array $blog, array $issue): Response =>
                $c->get(IssueRepository::class)->deleteDraft($issue['id'])
                    ? self::json($res, ['ok' => true])
                    : self::json($res, ['error' => 'Only a draft can be deleted'], 409)));

        $app->post($issues . '/{id:[0-9]+}/test', self::forIssue($c,
            static function (Request $req, Response $res, array $blog, array $issue) use ($c): Response {
                $email = self::emailAddress(((array) $req->getParsedBody())['email'] ?? null);
                if ($email === null) {
                    return self::json($res, ['error' => 'A valid email is required'], 422);
                }
                return self::withMail($c, $res, $blog, static function (NewsletterMail $mail, Mailer $mailer, string $origin) use ($c, $res, $blog, $issue, $email): Response {
                    $posts = $issue['posts'] ?? self::resolvePosts($c, $blog, $issue, $origin);
                    if ($posts === null) {
                        return self::json($res, ['error' => 'A selected post is not published'], 409);
                    }
                    try {
                        // No subscription belongs to a test, so its link unsubscribes nobody.
                        $mailer->send($mail->issue($email, $issue['lang'], '[Test] ' . $issue['subject'], $issue['intro'], $posts, 'test'));
                    } catch (\Throwable $e) {
                        error_log('[blog-cms] newsletter test mail failed: ' . get_class($e));
                        return self::json($res, ['error' => 'The mail server refused the mail'], 502);
                    }
                    return self::json($res, ['ok' => true]);
                });
            }));

        $app->post($issues . '/{id:[0-9]+}/start', self::forIssue($c,
            static fn (Request $req, Response $res, array $blog, array $issue): Response =>
                self::withMail($c, $res, $blog, static function (NewsletterMail $mail, Mailer $mailer, string $origin) use ($c, $res, $blog, $issue): Response {
                    $posts = self::resolvePosts($c, $blog, $issue, $origin);
                    if ($posts === null) {
                        return self::json($res, ['error' => 'A selected post is not published'], 409);
                    }
                    $queued = $c->get(IssueRepository::class)->start($issue['id'], $posts, self::at());
                    return match ($queued) {
                        null => self::json($res, ['error' => 'The issue was already started'], 409),
                        0 => self::json($res, ['error' => 'No confirmed subscribers in this language'], 422),
                        default => self::json($res, ['remaining' => $queued]),
                    };
                })));

        // No cron runs on the API host, so the panel calls this until nothing
        // remains. A closed tab only pauses the issue.
        $app->post($issues . '/{id:[0-9]+}/batch', self::forIssue($c,
            static fn (Request $req, Response $res, array $blog, array $issue): Response =>
                $issue['status'] === 'draft'
                    ? self::json($res, ['error' => 'The issue was not started'], 409)
                    : self::withMail($c, $res, $blog, static fn (NewsletterMail $mail, Mailer $mailer): Response =>
                        self::json($res, self::sendBatch($c->get(IssueRepository::class), $mail, $mailer, $issue)))));

        $app->post($issues . '/{id:[0-9]+}/retry', self::forIssue($c,
            static fn (Request $req, Response $res, array $blog, array $issue): Response =>
                self::json($res, ['remaining' => $c->get(IssueRepository::class)->requeueFailed($issue['id'])])));
    }

    /**
     * @param array<string,mixed> $issue
     * @return array{sent:int,failed:int,remaining:int}
     */
    private static function sendBatch(IssueRepository $issues, NewsletterMail $mail, Mailer $mailer, array $issue): array
    {
        $issues->releaseStale($issue['id'], self::at(-self::STALE_SECONDS));
        $result = ['sent' => 0, 'failed' => 0];
        $deadline = microtime(true) + self::BATCH_SECONDS;
        for ($i = 0; $i < self::BATCH_SIZE && microtime(true) < $deadline; $i++) {
            $delivery = $issues->claimNext($issue['id'], self::at());
            if ($delivery === null) {
                break;
            }
            try {
                $mailer->send($mail->issue(
                    $delivery['email'],
                    $issue['lang'],
                    $issue['subject'],
                    $issue['intro'],
                    $issue['posts'] ?? [],
                    $delivery['unsubscribe_token'],
                ));
                $sent = true;
            } catch (\Throwable $e) {
                // The class only: a transport message can carry the address or the DSN.
                error_log("[blog-cms] newsletter delivery {$delivery['id']} failed: " . get_class($e));
                $sent = false;
            }
            $issues->record($delivery['id'], $sent);
            $result[$sent ? 'sent' : 'failed']++;
        }
        return $result + ['remaining' => $issues->finishIfDone($issue['id'], self::at())];
    }

    // --- request helpers -------------------------------------------------------

    /** @param callable(Request,Response,array<string,mixed>,array<string,string>):Response $handle */
    private static function forBlog(?ContainerInterface $c, string $permission, callable $handle): \Closure
    {
        // Not `static`: Slim binds a route closure to the container.
        return function (Request $req, Response $res, array $args) use ($c, $permission, $handle): Response {
            if (($deny = self::require($c->get(UserContext::class), $permission, $res)) !== null) {
                return $deny;
            }
            $blog = $c->get(BlogRepository::class)->findBlog((string) $args['blog']);
            return $blog === null
                ? self::json($res, ['error' => 'Blog not found'], 404)
                : $handle($req, $res, $blog, $args);
        };
    }

    /** @param callable(Request,Response,array<string,mixed>,array<string,mixed>):Response $handle */
    private static function forIssue(?ContainerInterface $c, callable $handle): \Closure
    {
        return self::forBlog($c, 'newsletter:write',
            static function (Request $req, Response $res, array $blog, array $args) use ($c, $handle): Response {
                $issue = $c->get(IssueRepository::class)->find((int) $blog['id'], (int) $args['id']);
                return $issue === null
                    ? self::json($res, ['error' => 'Issue not found'], 404)
                    : $handle($req, $res, $blog, $issue);
            });
    }

    /**
     * Run a sending action, or answer 503 when mails or their links cannot work.
     *
     * @param array<string,mixed> $blog
     * @param callable(NewsletterMail,Mailer,string):Response $send
     */
    private static function withMail(ContainerInterface $c, Response $res, array $blog, callable $send): Response
    {
        $mailer = $c->get(Mailer::class);
        if (!$mailer->isConfigured()) {
            return self::json($res, ['error' => 'Mailer not configured', 'code' => 'mailer'], 503);
        }
        $origin = self::origin($c, $blog);
        if ($origin === null) {
            return self::json($res, ['error' => 'This blog is not connected', 'code' => 'origin'], 503);
        }
        return $send(new NewsletterMail($origin), $mailer, $origin);
    }

    /** @param array<string,mixed> $blog */
    private static function mail(ContainerInterface $c, array $blog): ?NewsletterMail
    {
        $origin = self::origin($c, $blog);
        return $origin === null ? null : new NewsletterMail($origin);
    }

    /**
     * The public blog's origin, from the panel's own configuration. Never from
     * the request: a forged Host would put a foreign link into the mail.
     *
     * @param array<string,mixed> $blog
     */
    private static function origin(ContainerInterface $c, array $blog): ?string
    {
        $connected = null;
        if ($c->has(SiteConnections::class)) {
            try {
                $connected = $c->get(SiteConnections::class)->get('blog', (string) $blog['blog_key'])?->origin;
            } catch (\Throwable $e) {
                error_log('[blog-cms] newsletter could not read the site connection: ' . $e->getMessage());
            }
        }
        return CacheOrigin::normalize((string) $connected) ?? CacheOrigin::normalize((string) ($blog['cache_url'] ?? ''));
    }

    /**
     * Titles, excerpts and links of the issue's posts, or null when one of
     * them is not public.
     *
     * @param array<string,mixed> $blog
     * @param array<string,mixed> $issue
     * @return list<array{title:string,excerpt:string,url:string}>|null
     */
    private static function resolvePosts(ContainerInterface $c, array $blog, array $issue, string $origin): ?array
    {
        $posts = [];
        foreach ($issue['post_slugs'] as $slug) {
            $post = $c->get(BlogRepository::class)->publicPost((int) $blog['id'], $slug, $issue['lang']);
            if ($post === null) {
                return null;
            }
            $posts[] = [
                'title' => (string) $post['title'],
                'excerpt' => trim((string) $post['excerpt']),
                'url' => NewsletterMail::postUrl($origin, $issue['lang'], $slug),
            ];
        }
        return $posts;
    }

    /** @return array{lang:string,subject:string,intro:string,post_slugs:list<string>}|string the data, or what is wrong with it */
    private static function issueInput(Request $req): array|string
    {
        $body = (array) $req->getParsedBody();
        $subject = (string) preg_replace('/\s+/u', ' ', self::text($body['subject'] ?? null));
        $intro = self::text($body['intro'] ?? null);
        $slugs = is_array($body['post_slugs'] ?? null) ? array_values(array_unique($body['post_slugs'], SORT_REGULAR)) : [];
        foreach ($slugs as $slug) {
            if (!is_string($slug) || preg_match('/^[a-z0-9-]{1,120}$/', $slug) !== 1) {
                return 'post_slugs contains an invalid slug';
            }
        }
        return match (true) {
            $subject === '' || mb_strlen($subject) > self::SUBJECT_MAX => 'subject is required, up to ' . self::SUBJECT_MAX . ' characters',
            mb_strlen($intro) > self::INTRO_MAX => 'intro is longer than ' . self::INTRO_MAX . ' characters',
            count($slugs) > self::POSTS_MAX => 'no more than ' . self::POSTS_MAX . ' posts',
            $intro === '' && $slugs === [] => 'intro or post_slugs is required',
            default => ['lang' => self::lang($body['lang'] ?? null), 'subject' => $subject, 'intro' => $intro, 'post_slugs' => $slugs],
        };
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function lang(mixed $value): string
    {
        return in_array($value, self::LANGS, true) ? $value : 'de';
    }

    private static function emailAddress(mixed $value): ?string
    {
        $email = strtolower(self::text($value));
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    private static function token(Request $req): ?string
    {
        $token = self::text(((array) $req->getParsedBody())['token'] ?? null);
        return $token !== '' && strlen($token) <= 100 ? $token : null;
    }

    /** The table stores only the hash, so reading it does not allow confirming. */
    private static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Now, or `$offset` seconds from now, in the zone the core pins. */
    private static function at(int $offset = 0): string
    {
        return date('Y-m-d H:i:s', time() + $offset);
    }

    /** A salted hash of the client address, never the address itself. */
    private static function clientIpHash(Request $req): ?string
    {
        $server = $req->getServerParams();
        // The LAST entry is the one our own proxy appended; the client writes the others.
        $forwarded = array_map('trim', explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')));
        $ip = filter_var(end($forwarded), FILTER_VALIDATE_IP) ?: (string) ($server['REMOTE_ADDR'] ?? '');
        $salt = getenv('CONTACT_RATE_SALT') ?: getenv('SETTINGS_ENCRYPTION_KEY') ?: 'tds-newsletter';
        return $ip === '' ? null : hash('sha256', $salt . '|' . $ip);
    }
}
