<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * The newsletter of a blog: subscribers, issues and one delivery per issue
 * and subscriber.
 *
 * - A subscriber row exists only while the subscription (or its pending
 *   confirmation) does. Unsubscribing and removal in the panel delete it, so
 *   no address outlives the consent it was stored for.
 * - `blog_newsletter_delivery` holds no address. Its subscriber reference
 *   becomes null when the subscriber leaves, which keeps an issue's counts.
 * - The unique key on (issue, subscriber) is what makes a second start of the
 *   same issue unable to queue anybody twice.
 *
 * The statements are a constant so the repository test can create the same
 * tables without Phinx.
 */
final class CreateBlogCmsNewsletter extends AbstractMigration
{
    public const STATEMENTS = [
        'CREATE TABLE blog_newsletter_subscriber (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NOT NULL,
            email VARCHAR(254) NOT NULL,
            lang VARCHAR(2) NOT NULL DEFAULT \'de\',
            status VARCHAR(16) NOT NULL DEFAULT \'pending\',
            confirm_hash CHAR(64) NOT NULL,
            confirm_expires_at DATETIME NOT NULL,
            unsubscribe_token CHAR(48) NOT NULL,
            mail_sent_at DATETIME NULL,
            ip_hash CHAR(64) NULL,
            created_at DATETIME NOT NULL,
            confirmed_at DATETIME NULL,
            UNIQUE KEY uniq_blog_newsletter_email (blog_id, email),
            UNIQUE KEY uniq_blog_newsletter_confirm (confirm_hash),
            UNIQUE KEY uniq_blog_newsletter_unsubscribe (unsubscribe_token),
            KEY idx_blog_newsletter_ip (ip_hash, mail_sent_at),
            CONSTRAINT fk_blog_newsletter_subscriber_blog FOREIGN KEY (blog_id) REFERENCES blog (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE blog_newsletter_issue (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            blog_id INT UNSIGNED NOT NULL,
            lang VARCHAR(2) NOT NULL DEFAULT \'de\',
            subject VARCHAR(200) NOT NULL,
            intro TEXT NOT NULL,
            post_slugs TEXT NOT NULL,
            posts MEDIUMTEXT NULL COMMENT \'Titles, excerpts and links frozen when sending starts.\',
            status VARCHAR(16) NOT NULL DEFAULT \'draft\',
            created_at DATETIME NOT NULL,
            started_at DATETIME NULL,
            sent_at DATETIME NULL,
            KEY idx_blog_newsletter_issue_blog (blog_id, id),
            CONSTRAINT fk_blog_newsletter_issue_blog FOREIGN KEY (blog_id) REFERENCES blog (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE blog_newsletter_delivery (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            issue_id INT UNSIGNED NOT NULL,
            subscriber_id INT UNSIGNED NULL,
            status VARCHAR(16) NOT NULL DEFAULT \'queued\',
            claim CHAR(32) NULL,
            claimed_at DATETIME NULL,
            UNIQUE KEY uniq_blog_newsletter_delivery (issue_id, subscriber_id),
            UNIQUE KEY uniq_blog_newsletter_claim (claim),
            KEY idx_blog_newsletter_delivery_status (issue_id, status),
            CONSTRAINT fk_blog_newsletter_delivery_issue FOREIGN KEY (issue_id) REFERENCES blog_newsletter_issue (id) ON DELETE CASCADE,
            CONSTRAINT fk_blog_newsletter_delivery_subscriber FOREIGN KEY (subscriber_id) REFERENCES blog_newsletter_subscriber (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ];

    public function up(): void
    {
        foreach (self::STATEMENTS as $sql) {
            $this->execute($sql);
        }
    }

    public function down(): void
    {
        $this->table('blog_newsletter_delivery')->drop()->save();
        $this->table('blog_newsletter_issue')->drop()->save();
        $this->table('blog_newsletter_subscriber')->drop()->save();
    }
}
