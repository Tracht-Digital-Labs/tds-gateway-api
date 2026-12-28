<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * The shop's order pages were stored with their token, which opens the order.
 * New rows are written without it (`Support\Paths`); this cleans the ones
 * already there. Counts stay: totals of several orders add up under one key.
 */
final class AnalyticsRedactOrderTokens extends AbstractMigration
{
    private const COLUMNS = ['analytics_event' => ['path'], 'analytics_session' => ['entry_path', 'exit_path']];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                foreach (['/bestellung', '/en/order'] as $page) {
                    $this->execute("UPDATE {$table} SET {$column} = '{$page}/*' WHERE site = 'shop' AND {$column} LIKE '{$page}/_%'");
                }
            }
        }

        $totals = $this->fetchAll(
            "SELECT day, metric, dim, dkey, count FROM analytics_daily WHERE site = 'shop' AND (dkey LIKE '%/bestellung/_%' OR dkey LIKE '%/en/order/_%')",
        );
        $merged = [];
        foreach ($totals as $row) {
            // A key is "path", "value|path" or "path#section".
            $key = (string) preg_replace('~(/bestellung|/en/order)/[^/#|]+/?~', '$1/*', (string) $row['dkey']);
            $id = implode("\n", [$row['day'], $row['metric'], $row['dim'], $key]);
            $merged[$id] ??= ['day' => $row['day'], 'site' => 'shop', 'metric' => $row['metric'], 'dim' => $row['dim'], 'dkey' => $key, 'count' => 0];
            $merged[$id]['count'] += (int) $row['count'];
        }
        if ($merged !== []) {
            $this->execute("DELETE FROM analytics_daily WHERE site = 'shop' AND (dkey LIKE '%/bestellung/_%' OR dkey LIKE '%/en/order/_%')");
            $this->table('analytics_daily')->insert(array_values($merged))->saveData();
        }
    }

    public function down(): void
    {
        // The tokens are gone on purpose.
    }
}
