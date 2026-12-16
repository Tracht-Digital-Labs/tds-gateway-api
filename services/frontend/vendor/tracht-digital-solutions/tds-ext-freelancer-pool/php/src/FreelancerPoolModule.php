<?php
declare(strict_types=1);

namespace Tds\Ext\FreelancerPool;

use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Tds\Ext\FreelancerPool\Domain\PoolEntry;
use Tds\Ext\FreelancerPool\Domain\PoolRepository;
use Tds\Frontend\Contract\AbstractModule;
use Tds\Frontend\Contract\ApiDocSource;
use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\Mailer;
use Tds\Frontend\Contract\ModuleHttp;
use Tds\Frontend\Contract\PermissionDef;
use Tds\Frontend\Contract\UserContext;

/**
 * The freelancer pool. Freelancers sign up through the public form on the
 * landing page (`POST /freelancer-pool`); the panel lists them so a larger
 * order can be staffed with more than one developer.
 *
 * The public write keeps the contact form's guards: validation, a honeypot
 * and a rate limit by salted IP hash. Admin routes are gated by
 * `freelancer-pool:read` and `freelancer-pool:write`.
 */
final class FreelancerPoolModule extends AbstractModule implements ApiDocSource
{
    use ModuleHttp;

    /** Public-form rate limit: at most N sign-ups per IP per window. */
    private const RATE_MAX = 3;
    private const RATE_WINDOW_SECONDS = 3600;

    public function id(): string
    {
        return 'freelancer-pool';
    }

    /** @return PermissionDef[] */
    public function permissions(): array
    {
        return [
            new PermissionDef('freelancer-pool:read', 'Freelancer-Pool ansehen', 'freelancer-pool'),
            new PermissionDef('freelancer-pool:write', 'Freelancer-Pool bearbeiten', 'freelancer-pool'),
        ];
    }

    /** @return string[] */
    public function migrations(): array
    {
        return [__DIR__ . '/../db/migrations'];
    }

    public function register(App $app): void
    {
        $c = $app->getContainer();
        $c?->set(PoolRepository::class, static fn ($c) => new PoolRepository($c->get(PDO::class)));

        // PUBLIC: the landing page's form submits here.
        $app->post('/freelancer-pool', function (Request $req, Response $res) use ($c): Response {
            $body = (array) $req->getParsedBody();
            // Honeypot: a filled hidden "website" field means a bot. Accept silently.
            if (trim((string) ($body['website'] ?? '')) !== '') {
                return self::json($res, ['ok' => true], 202);
            }
            $entry = PoolEntry::fromInput($body);
            if (is_string($entry)) {
                return self::json($res, ['error' => 'Invalid sign-up', 'field' => $entry], 422);
            }
            $repo = $c->get(PoolRepository::class);
            $ipHash = self::clientIpHash($req);
            if ($ipHash !== null && $repo->recentFromIp($ipHash, self::RATE_WINDOW_SECONDS) >= self::RATE_MAX) {
                return self::json($res, ['error' => 'Too many requests'], 429);
            }
            $id = $repo->create($entry, $ipHash);
            self::notifyAdmin($c->get(Mailer::class), $id, $entry);
            return self::json($res, ['ok' => true], 201);
        });

        $app->get('/freelancer-pool/summary', function (Request $req, Response $res) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'freelancer-pool:read', $res)) !== null) {
                return $deny;
            }
            return self::json($res, ['new' => $c->get(PoolRepository::class)->countNew()]);
        });

        $app->get('/freelancer-pool/entries', function (Request $req, Response $res) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'freelancer-pool:read', $res)) !== null) {
                return $deny;
            }
            $params = $req->getQueryParams();
            $status = (string) ($params['status'] ?? '');
            if ($status !== '' && !in_array($status, PoolRepository::STATUSES, true)) {
                return self::json($res, ['error' => 'Unknown status'], 422);
            }
            $query = mb_substr(trim((string) ($params['q'] ?? '')), 0, 100);
            $entries = $c->get(PoolRepository::class)->list($status === '' ? null : $status, $query);
            return self::json($res, ['entries' => $entries]);
        });

        $app->patch('/freelancer-pool/entries/{id:[0-9]+}', function (Request $req, Response $res, array $args) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'freelancer-pool:write', $res)) !== null) {
                return $deny;
            }
            $body = (array) $req->getParsedBody();
            $status = isset($body['status']) ? (string) $body['status'] : null;
            if ($status !== null && !in_array($status, PoolRepository::STATUSES, true)) {
                return self::json($res, ['error' => 'Unknown status'], 422);
            }
            $setNote = array_key_exists('note', $body);
            $note = $setNote ? trim((string) $body['note']) : null;
            if ($note !== null && mb_strlen($note) > 2000) {
                return self::json($res, ['error' => 'Note too long'], 422);
            }
            $repo = $c->get(PoolRepository::class);
            $id = (int) $args['id'];
            if (!$repo->exists($id)) {
                return self::json($res, ['error' => 'Entry not found'], 404);
            }
            $repo->update($id, $status, $note === '' ? null : $note, $setNote);
            return self::json($res, ['ok' => true]);
        });

        $app->delete('/freelancer-pool/entries/{id:[0-9]+}', function (Request $req, Response $res, array $args) use ($c): Response {
            if (($deny = self::require($c->get(UserContext::class), 'freelancer-pool:write', $res)) !== null) {
                return $deny;
            }
            $c->get(PoolRepository::class)->delete((int) $args['id']);
            return self::json($res, ['ok' => true]);
        });
    }

    /** Best effort: a sign-up is stored even when no mail goes out. */
    private static function notifyAdmin(Mailer $mailer, int $id, PoolEntry $entry): void
    {
        $to = (string) (getenv('CONTACT_ADMIN_EMAIL') ?: getenv('TICKET_ADMIN_EMAIL') ?: '');
        if ($to === '' || !$mailer->isConfigured()) {
            return;
        }
        $links = implode('<br>', array_map(
            static fn (string $url): string => htmlspecialchars($url),
            $entry->links,
        ));
        $mailer->send(new Email(
            $to,
            '',
            "Neuer Eintrag im Freelancer-Pool #{$id}: {$entry->name}",
            '<p>Neuer Eintrag im Freelancer-Pool.</p>'
                . '<p><strong>' . htmlspecialchars($entry->name) . '</strong> &lt;' . htmlspecialchars($entry->email) . '&gt;</p>'
                . '<p>' . nl2br(htmlspecialchars($entry->skills)) . '</p>'
                . ($links === '' ? '' : '<p>' . $links . '</p>'),
            null,
            $entry->email,
        ));
    }

    /**
     * A salted hash of the client IP for the rate limit, never the raw IP.
     * The last forwarded entry is the one our own proxy appended.
     */
    private static function clientIpHash(Request $req): ?string
    {
        $server = $req->getServerParams();
        $ip = '';
        $forwarded = (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($forwarded !== '') {
            $parts = array_map('trim', explode(',', $forwarded));
            $last = (string) end($parts);
            $ip = filter_var($last, FILTER_VALIDATE_IP) !== false ? $last : '';
        }
        if ($ip === '') {
            $ip = (string) ($server['REMOTE_ADDR'] ?? '');
        }
        if ($ip === '') {
            return null;
        }
        $salt = (string) (getenv('CONTACT_RATE_SALT') ?: getenv('SETTINGS_ENCRYPTION_KEY') ?: 'tds-freelancer-pool');
        return hash('sha256', 'freelancer-pool|' . $salt . '|' . $ip);
    }

    /** @return list<array<string, mixed>> */
    public function apiDocs(): array
    {
        return require __DIR__ . '/../docs/api.php';
    }
}
