<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;
use Tds\Ext\Shop\Support\FirstPersonRewrite;

/**
 * No German shop sentence opens with "Ich" (2026-12-08): rewrites the seeded
 * sentences in product translations and category texts, published products
 * and drafts alike. The pairs live in `php/db/seed/first-person-de.php`.
 *
 * Runs after every catalogue seed, so a fresh database ends in the same state.
 * Not reverted on rollback: the old sentences are not worth restoring, and two
 * of them share one rewrite.
 */
final class ShopRewriteFirstPersonDe extends AbstractMigration
{
    public function up(): void
    {
        FirstPersonRewrite::apply($this->getAdapter()->getConnection());
    }

    public function down(): void
    {
    }
}
