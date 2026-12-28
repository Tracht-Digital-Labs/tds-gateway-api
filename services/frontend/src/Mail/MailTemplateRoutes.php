<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Mail;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Tds\CoreFrontendApi\Service\MailConfig;
use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\Mailer;
use Tds\Frontend\Contract\MailPlaceholder;
use Tds\Frontend\Contract\MailTemplate;
use Tds\Frontend\Contract\MailTemplateRenderer;
use Tds\Frontend\Contract\UserContext;

/** Einstellungen → E-Mail-Vorlagen: read, change, preview and try out the automatic mails. */
final class MailTemplateRoutes
{
    private const ONE = '/admin/mail/templates/{id:[a-z0-9-]+:[a-z0-9-]+}';

    public static function register(App $app, ContainerInterface $c): void
    {
        $templates = static fn (): MailTemplates => $c->get(MailTemplates::class);
        $admin = static fn (callable $handler): callable => function (Request $req, Response $res, array $args = []) use ($c, $handler): Response {
            $user = $c->get(UserContext::class);
            if (!$user->isAuthenticated() || !$user->isAdmin()) {
                return self::json($res, ['error' => 'Forbidden'], $user->isAuthenticated() ? 403 : 401);
            }
            try {
                return $handler($req, $res, $args);
            } catch (\InvalidArgumentException $e) {
                return self::json($res, ['error' => $e->getMessage()], 422);
            }
        };
        /** Hands the handler the template the address names. */
        $one = static fn (callable $handler): callable => $admin(
            static function (Request $req, Response $res, array $args) use ($templates, $handler): Response {
                $template = $templates()->find((string) $args['id']);
                return $template === null
                    ? self::json($res, ['error' => 'Diese Vorlage gibt es nicht.'], 404)
                    : $handler($template, (array) $req->getParsedBody(), $res);
            }
        );

        $app->get('/admin/mail/templates', $admin(static fn (Request $req, Response $res): Response => self::json($res, [
            'templates' => array_map(
                static fn (MailTemplate $t): array => self::describe($t, $templates()),
                array_values($templates()->all()),
            ),
            'frame' => $templates()->frameTexts(),
            'frame_defaults' => ['logo_url' => '', 'footer' => MailFrame::DEFAULT_FOOTER, 'footer_en' => MailFrame::DEFAULT_FOOTER_EN],
        ])));

        $app->put(self::ONE, $one(static function (MailTemplate $template, array $body, Response $res) use ($templates): Response {
            $templates()->save($template, $body);
            return self::json($res, self::describe($template, $templates()));
        }));

        $app->post(self::ONE . '/preview', $one(static function (MailTemplate $template, array $body, Response $res) use ($templates): Response {
            $mail = MailTemplateRenderer::render($template, $template->samples(), $templates()->validated($template, $body));
            $frame = $templates()->frame($template->lang);
            return self::json($res, [
                'subject' => $mail['subject'],
                'html' => MailFrame::forBrowser($frame->wrap($mail['subject'], $mail['html'], $template->lang)),
                'text' => $frame->wrapText($mail['text']),
            ]);
        }));

        $app->post(self::ONE . '/test', $one(static function (MailTemplate $template, array $body, Response $res) use ($templates, $c): Response {
            $to = (string) $c->get(UserContext::class)->email();
            if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
                return self::json($res, ['error' => 'Ihr Konto hat keine gültige E-Mail-Adresse.'], 422);
            }
            $mail = MailTemplateRenderer::render($template, $template->samples(), $templates()->validated($template, $body));
            $mailer = $c->get(Mailer::class);
            if (!$mailer->isConfigured()) {
                return self::json($res, ['error' => 'Der E-Mail-Versand ist nicht eingerichtet.'], 422);
            }
            try {
                // Without the template id: the draft goes out, not the stored text.
                $mailer->send(new Email($to, '', '[Test] ' . $mail['subject'], $mail['html'], $mail['text'], lang: $template->lang));
            } catch (\Throwable $e) {
                return self::json($res, ['error' => MailConfig::redact($e->getMessage())], 502);
            }
            return self::json($res, ['ok' => true, 'to' => $to]);
        }));

        $app->put('/admin/mail/frame', $admin(static function (Request $req, Response $res) use ($templates): Response {
            $templates()->saveFrame((array) $req->getParsedBody());
            return self::json($res, $templates()->frameTexts());
        }));
    }

    /** @return array<string,mixed> */
    private static function describe(MailTemplate $template, MailTemplates $templates): array
    {
        return [
            'id' => $template->id,
            'title' => $template->title,
            'description' => $template->description,
            'texts' => $templates->texts($template),
            'defaults' => $template->defaults(),
            'changed' => $templates->changes($template) !== [],
            'placeholders' => array_map(static fn (MailPlaceholder $p): array => [
                'name' => $p->name,
                'label' => $p->label,
                'sample' => $p->sample,
                'required_in' => $p->requiredIn,
            ], $template->placeholders),
        ];
    }

    /** @param array<string,mixed> $data */
    private static function json(Response $res, array $data, int $status = 200): Response
    {
        $res->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $res->withStatus($status)->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
    }
}
