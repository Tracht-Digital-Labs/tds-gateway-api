<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Mail;

use Tds\Frontend\Contract\Email;
use Tds\Frontend\Contract\MailTemplate;
use Tds\Frontend\Contract\MailTemplateRenderer;
use Tds\Frontend\Contract\SettingsStore;

/**
 * Every editable mail and its text in use: the stored one, else the default.
 *
 * Only what differs from the default is stored, so an unchanged text follows a
 * better default. Reading never throws: without a database, or with a stored
 * value nobody can read, a mail goes out with its default text.
 */
final class MailTemplates
{
    private const NAMESPACE = 'mail-templates';
    /** No template id and, with its colon, not writable through the generic settings route. */
    private const FRAME_KEY = 'frame:layout';

    private const PARTS = ['subject' => 'Der Betreff', 'heading' => 'Die Überschrift', 'body' => 'Der Text', 'button' => 'Der Knopf'];
    private const MAX = ['subject' => 200, 'heading' => 200, 'body' => 10000, 'button' => 60];
    private const FOOTER_MAX = 1000;

    /**
     * @param array<string,MailTemplate>    $templates by id
     * @param \Closure(): SettingsStore $store lazy: listing the templates needs no database
     */
    public function __construct(
        private readonly array $templates,
        private readonly \Closure $store,
    ) {
    }

    /** @return array<string,MailTemplate> */
    public function all(): array
    {
        return $this->templates;
    }

    public function find(string $id): ?MailTemplate
    {
        return $this->templates[$id] ?? null;
    }

    /** @return array{subject:string,heading:string,body:string,button:string} */
    public function texts(MailTemplate $template): array
    {
        return [...$template->defaults(), ...$this->changes($template)];
    }

    /** @return array<string,string> the parts that differ from the default */
    public function changes(MailTemplate $template): array
    {
        $stored = array_intersect_key($this->read($template->id), self::PARTS);
        return array_filter($stored, is_string(...));
    }

    /** The mail with the text in use. A mail without a template, or with an unchanged one, stays as it is. */
    public function apply(Email $email): Email
    {
        $template = $email->templateId === null ? null : $this->find($email->templateId);
        $changes = $template === null ? [] : $this->changes($template);
        if ($template === null || $changes === []) {
            return $email;
        }
        $mail = MailTemplateRenderer::render($template, $email->templateValues, $changes);
        return new Email($email->toEmail, $email->toName, $mail['subject'], $mail['html'], $mail['text'], $email->replyTo, $email->templateId, $email->templateValues, $email->lang);
    }

    /**
     * @param array<string,mixed> $input
     * @throws \InvalidArgumentException with a German message
     */
    public function save(MailTemplate $template, array $input): void
    {
        $changes = array_diff_assoc($this->validated($template, $input), $template->defaults());
        if ($changes === []) {
            ($this->store)()->delete(self::NAMESPACE, $template->id);
            return;
        }
        ($this->store)()->set(self::NAMESPACE, $template->id, json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), false);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{subject:string,heading:string,body:string,button:string}
     * @throws \InvalidArgumentException with a German message
     */
    public function validated(MailTemplate $template, array $input): array
    {
        $texts = [];
        foreach (self::PARTS as $part => $label) {
            $value = $input[$part] ?? '';
            if (!is_string($value)) {
                throw new \InvalidArgumentException("{$label} fehlt.");
            }
            $texts[$part] = trim(str_replace("\r\n", "\n", $value));
            if (mb_strlen($texts[$part]) > self::MAX[$part]) {
                throw new \InvalidArgumentException("{$label} darf höchstens " . self::MAX[$part] . ' Zeichen haben.');
            }
        }
        foreach (['subject', 'body'] as $part) {
            if ($texts[$part] === '') {
                throw new \InvalidArgumentException(self::PARTS[$part] . ' darf nicht leer sein.');
            }
        }
        if ($template->button === '') {
            $texts['button'] = '';
        } elseif ($texts['button'] === '') {
            throw new \InvalidArgumentException('Der Knopf braucht eine Beschriftung.');
        }
        $this->checkPlaceholders($template, $texts);
        return $texts;
    }

    /** @return array{logo_url:string,footer:string,footer_en:string} */
    public function frameTexts(): array
    {
        $stored = $this->read(self::FRAME_KEY);
        $footer = is_string($stored['footer'] ?? null) ? $stored['footer'] : null;
        return [
            'logo_url' => is_string($stored['logo_url'] ?? null) ? $stored['logo_url'] : '',
            'footer' => $footer ?? MailFrame::DEFAULT_FOOTER,
            // An own footer from before the English one existed stood under both languages.
            'footer_en' => is_string($stored['footer_en'] ?? null) ? $stored['footer_en'] : ($footer ?? MailFrame::DEFAULT_FOOTER_EN),
        ];
    }

    public function frame(string $lang = 'de'): MailFrame
    {
        $texts = $this->frameTexts();
        return new MailFrame($texts['logo_url'], $texts[$lang === 'en' ? 'footer_en' : 'footer']);
    }

    /**
     * @param array<string,mixed> $input
     * @throws \InvalidArgumentException with a German message
     */
    public function saveFrame(array $input): void
    {
        $logo = trim(is_string($input['logo_url'] ?? null) ? $input['logo_url'] : '');
        $footer = self::footer($input['footer'] ?? '');
        // A panel from before the English footer does not send it; what is stored stays then.
        $footerEn = array_key_exists('footer_en', $input)
            ? (self::footer($input['footer_en']) ?: MailFrame::DEFAULT_FOOTER_EN)
            : self::footer($this->read(self::FRAME_KEY)['footer_en'] ?? '');
        if ($logo !== '' && (!str_starts_with($logo, 'https://') || !MailTemplateRenderer::isSafeUrl($logo) || strlen($logo) > 1000)) {
            throw new \InvalidArgumentException('Das Logo braucht eine vollständige Adresse mit https://.');
        }
        if (max(mb_strlen($footer), mb_strlen($footerEn)) > self::FOOTER_MAX) {
            throw new \InvalidArgumentException('Die Fußzeile darf höchstens ' . self::FOOTER_MAX . ' Zeichen haben.');
        }
        $footer = $footer === MailFrame::DEFAULT_FOOTER ? '' : $footer;
        // Beside an own German footer the English default is stored too: missing, it means "the same as German".
        $changes = array_filter([
            'logo_url' => $logo,
            'footer' => $footer,
            'footer_en' => $footer === '' && $footerEn === MailFrame::DEFAULT_FOOTER_EN ? '' : $footerEn,
        ]);
        if ($changes === []) {
            ($this->store)()->delete(self::NAMESPACE, self::FRAME_KEY);
            return;
        }
        ($this->store)()->set(self::NAMESPACE, self::FRAME_KEY, json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), false);
    }

    /**
     * @param array<string,string> $texts
     * @throws \InvalidArgumentException with a German message
     */
    private function checkPlaceholders(MailTemplate $template, array $texts): void
    {
        $known = array_map(static fn ($placeholder): string => $placeholder->name, $template->placeholders);
        $allowed = $template->button === '' ? $known : [...$known, MailTemplateRenderer::BUTTON];
        foreach ($texts as $part => $text) {
            // Read as loosely as possible: `{{Name}}` would go out as it stands.
            preg_match_all('/\{\{(.*?)\}\}/su', $text, $found);
            foreach ($found[1] as $name) {
                if (!in_array(trim($name), $part === 'body' ? $allowed : $known, true)) {
                    throw new \InvalidArgumentException('Den Platzhalter {{' . trim($name) . '}} gibt es hier nicht.');
                }
            }
        }
        foreach ($template->placeholders as $placeholder) {
            $part = $placeholder->requiredIn;
            if ($part !== null && !in_array($placeholder->name, MailTemplateRenderer::placeholdersIn($texts[$part]), true)) {
                throw new \InvalidArgumentException(self::PARTS[$part] . " muss {{{$placeholder->name}}} enthalten.");
            }
            // The mailbox reads the first `#<digits>` of a subject as the ticket number.
            if ($part === 'subject' && (MailTemplateRenderer::placeholdersIn($texts['subject'])[0] !== $placeholder->name
                || preg_match('/#\d/', $texts['subject']) === 1)) {
                throw new \InvalidArgumentException("Im Betreff muss {{{$placeholder->name}}} vor allen anderen Platzhaltern stehen.");
            }
        }
    }

    private static function footer(mixed $value): string
    {
        return trim(str_replace("\r\n", "\n", is_string($value) ? $value : ''));
    }

    /** @return array<string,mixed> */
    private function read(string $key): array
    {
        try {
            $stored = json_decode((string) ($this->store)()->get(self::NAMESPACE, $key, ''), true);
            return is_array($stored) ? $stored : [];
        } catch (\Throwable $e) {
            error_log('[tds-core] mail text unreadable, using the default: ' . $e->getMessage());
            return [];
        }
    }
}
