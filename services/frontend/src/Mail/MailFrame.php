<?php
declare(strict_types=1);

namespace Tds\CoreFrontendApi\Mail;

use Tds\Frontend\Contract\MailTemplateRenderer;

/**
 * The brand frame around every outgoing mail: logo on top, footer below.
 *
 * Tables and inline styles, because Outlook renders with Word and webmail drops
 * style sheets. The logo is a PNG on its own navy ground, so it stays readable
 * when a mail client inverts the colours for its dark mode.
 */
final class MailFrame
{
    /** The attachment the frame's `cid:` reference points at; {@see \Tds\CoreFrontendApi\Service\SmtpMailer} adds it. */
    public const LOGO_CID = 'cid:tds-logo.png';
    public const LOGO_FILE = __DIR__ . '/../../assets/mail/logo.png';

    public const DEFAULT_FOOTER = "Tracht Digital Solutions, Elbinger Straße 19, 21493 Schwarzenbek\n"
        . '[tracht-digital.de](https://tracht-digital.de) · [Impressum](https://tracht-digital.de/legal/impressum)';

    /** The imprint exists in German only, and says so. */
    public const DEFAULT_FOOTER_EN = "Tracht Digital Solutions, Elbinger Straße 19, 21493 Schwarzenbek, Germany\n"
        . '[tracht-digital.de](https://tracht-digital.de/en) · [Legal notice (in German)](https://tracht-digital.de/legal/impressum)';

    private const LOGO_ALT = 'Tracht Digital Solutions';
    private const LOGO_HEIGHT = 50;
    private const LOGO_WIDTH = 148;

    /** tds-shared's surface-navy, soft, line, ink and muted; a mail cannot read CSS variables. */
    private const NAVY = '#050f68';
    private const GROUND = '#f1efe8';
    private const LINE = '#e3e0d8';
    private const INK = '#1a1a17';
    private const MUTED = '#6b6b66';
    private const FONT = "'Plus Jakarta Sans',Arial,Helvetica,sans-serif";

    /**
     * @param string $logoUrl https address of another logo, '' for the built-in one
     * @param string $footer  same light markup as a template's body
     */
    public function __construct(
        private readonly string $logoUrl = '',
        private readonly string $footer = self::DEFAULT_FOOTER,
    ) {
    }

    /** A finished document (with a doctype) comes back unchanged. */
    public function wrap(string $subject, string $html, string $lang = 'de'): string
    {
        if (preg_match('/^\s*(<!doctype|<html)/i', $html) === 1) {
            return $html;
        }
        $title = htmlspecialchars($subject, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . '</title></head>'
            . '<body style="margin:0;padding:0;background-color:' . self::GROUND . '">'
            . self::table('100%', 'background-color:' . self::GROUND, self::GROUND)
            . '<tr><td align="center" style="padding:24px 12px">'
            // Outlook knows no max-width; this table around it holds the 600px there.
            . '<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->'
            . self::table('600', 'width:100%;max-width:600px;background-color:#ffffff;border:1px solid ' . self::LINE, '#ffffff')
            . '<tr><td bgcolor="' . self::NAVY . '" style="padding:22px 32px;background-color:' . self::NAVY . '">' . $this->logo() . '</td></tr>'
            . '<tr><td style="padding:32px;font-family:' . self::FONT . ';font-size:16px;line-height:1.6;color:' . self::INK
            . ';word-break:break-word">' . "\n" . $html . "\n" . '</td></tr>'
            . $this->footerRow()
            . '</table><!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';
    }

    /** Readable without HTML: the text plus the footer. */
    public function wrapText(string $text): string
    {
        $footer = $this->renderedFooter()['text'];
        return rtrim($text) . "\n" . ($footer === '' ? '' : "\n-- \n{$footer}\n");
    }

    /** The preview runs in a browser, which cannot resolve `cid:`. */
    public static function forBrowser(string $html): string
    {
        $png = 'data:image/png;base64,' . base64_encode((string) file_get_contents(self::LOGO_FILE));
        return str_replace('src="' . self::LOGO_CID . '"', 'src="' . $png . '"', $html);
    }

    private function logo(): string
    {
        $own = $this->logoUrl !== '';
        $src = $own ? htmlspecialchars($this->logoUrl, ENT_QUOTES, 'UTF-8') : self::LOGO_CID;
        return '<img src="' . $src . '" alt="' . self::LOGO_ALT . '"' . ($own ? '' : ' width="' . self::LOGO_WIDTH . '"')
            . ' height="' . self::LOGO_HEIGHT . '" style="display:block;height:' . self::LOGO_HEIGHT . 'px;'
            . 'width:' . ($own ? 'auto' : self::LOGO_WIDTH . 'px') . ';border:0;color:#ffffff;font-family:' . self::FONT . ';font-size:18px;font-weight:bold">';
    }

    private function footerRow(): string
    {
        $footer = $this->renderedFooter()['html'];
        return $footer === '' ? '' : '<tr><td style="padding:20px 32px;border-top:1px solid ' . self::LINE . ';font-family:' . self::FONT
            . ';font-size:13px;line-height:1.6;color:' . self::MUTED . '">' . $footer . '</td></tr>';
    }

    /** @return array{html:string,text:string} */
    private function renderedFooter(): array
    {
        return MailTemplateRenderer::markup($this->footer);
    }

    private static function table(string $width, string $style, string $ground): string
    {
        return '<table role="presentation" width="' . $width . '" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $ground
            . '" style="' . $style . '">';
    }
}
