<?php
declare(strict_types=1);

namespace Tds\Ext\BlogCms\Domain;

/**
 * The answer blocks an article can carry beside its body (2026-12-15):
 * a short answer to the title's question, the shop service that fits it and
 * a short FAQ. Each language has its own, like title and body.
 *
 * `relatedProduct` is stored as a slug and checked only for its form here.
 * Whether the service exists and is published is the shop module's data,
 * read by the blog when it renders (`/content/shop/{slug}`, fail-soft), so a
 * service taken offline later drops out of the page instead of linking dead.
 */
final class PostAnswer
{
    public const SHORT_ANSWER_MAX = 400;
    public const FAQ_MAX = 6;
    public const QUESTION_MAX = 200;
    public const ANSWER_MAX = 1000;
    private const PRODUCT_SLUG = '/^[a-z0-9](?:[a-z0-9-]{0,98}[a-z0-9])?$/';

    /**
     * Normalise the fields of a panel save.
     *
     * @param array<string,mixed> $body
     * @return array{short_answer:?string,related_product:?string,faq:list<array{question:string,answer:string}>}
     * @throws \InvalidArgumentException with the message the panel shows
     */
    public static function fromInput(array $body): array
    {
        $short = trim((string) ($body['short_answer'] ?? ''));
        if (mb_strlen($short) > self::SHORT_ANSWER_MAX) {
            throw new \InvalidArgumentException('short_answer is longer than ' . self::SHORT_ANSWER_MAX . ' characters');
        }
        $product = trim((string) ($body['related_product'] ?? ''));
        if ($product !== '' && preg_match(self::PRODUCT_SLUG, $product) !== 1) {
            throw new \InvalidArgumentException('related_product must be the slug of a shop service');
        }
        return [
            'short_answer' => $short === '' ? null : $short,
            'related_product' => $product === '' ? null : $product,
            'faq' => self::faq($body['faq'] ?? []),
        ];
    }

    /**
     * FAQ entries: both halves filled, blank pairs dropped, at most six.
     *
     * @return list<array{question:string,answer:string}>
     */
    private static function faq(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new \InvalidArgumentException('faq must be a list of {question, answer}');
        }
        $out = [];
        foreach ($raw as $item) {
            $q = trim((string) (is_array($item) ? ($item['question'] ?? '') : ''));
            $a = trim((string) (is_array($item) ? ($item['answer'] ?? '') : ''));
            if ($q === '' && $a === '') {
                continue;
            }
            if ($q === '' || $a === '') {
                throw new \InvalidArgumentException('every faq entry needs a question and an answer');
            }
            if (mb_strlen($q) > self::QUESTION_MAX || mb_strlen($a) > self::ANSWER_MAX) {
                throw new \InvalidArgumentException('a faq question may have ' . self::QUESTION_MAX . ' characters, an answer ' . self::ANSWER_MAX);
            }
            $out[] = ['question' => $q, 'answer' => $a];
        }
        if (count($out) > self::FAQ_MAX) {
            throw new \InvalidArgumentException('faq has more than ' . self::FAQ_MAX . ' entries');
        }
        return $out;
    }

    /** The stored column value: JSON, or null for no entries. */
    public static function encodeFaq(array $faq): ?string
    {
        return $faq === [] ? null : json_encode(array_values($faq), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * The stored column read back; anything unreadable is no FAQ.
     *
     * @return list<array{question:string,answer:string}>
     */
    public static function decodeFaq(mixed $stored): array
    {
        if (!is_string($stored) || $stored === '') {
            return [];
        }
        $list = json_decode($stored, true);
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        foreach ($list as $item) {
            if (is_array($item) && is_string($item['question'] ?? null) && is_string($item['answer'] ?? null)) {
                $out[] = ['question' => $item['question'], 'answer' => $item['answer']];
            }
        }
        return array_slice($out, 0, self::FAQ_MAX);
    }
}
