<?php
declare(strict_types=1);

namespace Tds\Ext\Shop\Support;

use PDO;

/**
 * German shop copy where no sentence opens with "Ich" (2026-12-08).
 *
 * The sentence pairs live in `php/db/seed/first-person-de.php`. Only whole
 * seeded sentences are replaced, so text an editor rewrote in the panel keeps
 * its wording.
 */
final class FirstPersonRewrite
{
    /** German text columns of a product translation. */
    private const PRODUCT_COLUMNS = ['teaser', 'meta_description', 'summary', 'facts', 'faq', 'body'];

    /** German text columns of a category. */
    private const CATEGORY_COLUMNS = ['intro_de', 'faq_de'];

    /** @return array<string,string> seeded sentence => rewrite */
    public static function pairs(): array
    {
        /** @var array<string,string>|null $pairs */
        static $pairs = null;
        return $pairs ??= require CatalogueSeed::dir() . '/first-person-de.php';
    }

    /** `strtr` tries the longest sentence first, so a short one never cuts into a long one. */
    public static function rewrite(string $text): string
    {
        return strtr($text, self::pairs());
    }

    /** Rewrite every German product and category text in place. Returns the rows changed. */
    public static function apply(PDO $pdo): int
    {
        return self::applyTo($pdo, 'shop_product_translation', 'id', self::PRODUCT_COLUMNS, "lang = 'de'")
            + self::applyTo($pdo, 'shop_category', 'slug', self::CATEGORY_COLUMNS, '1 = 1');
    }

    /** @param list<string> $columns */
    private static function applyTo(PDO $pdo, string $table, string $key, array $columns, string $where): int
    {
        $list = implode(', ', $columns);
        $rows = $pdo->query("SELECT {$key} AS row_key, {$list} FROM {$table} WHERE {$where}")->fetchAll(PDO::FETCH_ASSOC);
        $changed = 0;
        foreach ($rows as $row) {
            $set = [];
            foreach ($columns as $column) {
                $value = $row[$column];
                if (is_string($value) && self::rewrite($value) !== $value) {
                    $set[$column] = self::rewrite($value);
                }
            }
            if ($set === []) {
                continue;
            }
            $assign = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($set)));
            $pdo->prepare("UPDATE {$table} SET {$assign} WHERE {$key} = :row_key")->execute($set + ['row_key' => $row['row_key']]);
            $changed++;
        }
        return $changed;
    }
}
