<?php
declare(strict_types=1);

namespace Tds\Ext\SupportTickets\Domain;

use PDO;

/**
 * The people and companies that may open a ticket by email.
 *
 * A person is one address, optionally tied to a company. A company is
 * recognised by its address in the company directory and, if given, by a mail
 * domain. The directory belongs to another module, so a missing `company` table
 * is a normal state: the grants then work without company names.
 */
final class SenderRepository
{
    /**
     * Providers where anybody can get an address. As a company's domain, one of
     * these would put strangers' tickets into that company's portal.
     */
    private const FREEMAIL = [
        'aol.com', 'arcor.de', 'freenet.de', 'gmail.com', 'gmx.at', 'gmx.ch', 'gmx.de', 'gmx.net',
        'googlemail.com', 'hotmail.com', 'hotmail.de', 'icloud.com', 'live.com', 'live.de', 'mail.de',
        'mailbox.org', 'me.com', 'msn.com', 'online.de', 'outlook.com', 'outlook.de', 'posteo.de',
        'proton.me', 'protonmail.com', 't-online.de', 'web.de', 'yahoo.com', 'yahoo.de',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array{id:int,kind:string,address:string,name:?string,company_id:?int,company_name:?string,company_email:?string}> */
    public function all(): array
    {
        $rows = $this->pdo->query(
            'SELECT id, kind, address, name, company_id FROM ticket_email_sender ORDER BY kind, address, id'
        )->fetchAll(PDO::FETCH_ASSOC);
        $companies = $this->companies();
        return array_map(static function (array $row) use ($companies): array {
            $companyId = $row['company_id'] === null ? null : (int) $row['company_id'];
            $company = $companyId === null ? null : ($companies[$companyId] ?? null);
            return [
                'id' => (int) $row['id'],
                'kind' => (string) $row['kind'],
                'address' => (string) $row['address'],
                'name' => $row['name'] === null ? null : (string) $row['name'],
                'company_id' => $companyId,
                'company_name' => $company['name'] ?? null,
                'company_email' => $company['email'] ?? null,
            ];
        }, $rows);
    }

    /** @param array{kind:string,address:string,name:?string,company_id:?int} $sender */
    public function create(array $sender): int
    {
        $this->pdo->prepare(
            'INSERT INTO ticket_email_sender (kind, address, name, company_id) VALUES (:kind, :address, :name, :company)'
        )->execute([
            ':kind' => $sender['kind'],
            ':address' => $sender['address'],
            ':name' => $sender['name'],
            ':company' => $sender['company_id'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM ticket_email_sender WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<int,array{name:string,email:string}> */
    private function companies(): array
    {
        try {
            $rows = $this->pdo->query('SELECT id, name, email FROM company')->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = [
                'name' => (string) $row['name'],
                'email' => strtolower(trim((string) ($row['email'] ?? ''))),
            ];
        }
        return $out;
    }

    // --- pure helpers (unit-tested) -------------------------------------------

    /**
     * The grant that covers this address. A person's own entry wins over the
     * company's, so one employee can be tied to a different company.
     *
     * @param list<array<string,mixed>> $senders
     * @return array<string,mixed>|null
     */
    public static function match(string $email, array $senders): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }
        foreach ($senders as $sender) {
            if ($sender['kind'] === 'person' && $sender['address'] === $email) {
                return $sender;
            }
        }
        $domain = (string) substr((string) strrchr($email, '@'), 1);
        foreach ($senders as $sender) {
            if ($sender['kind'] !== 'company') {
                continue;
            }
            $own = (string) $sender['address'];
            if (($sender['company_email'] ?? '') === $email
                || ($own !== '' && ($own === $domain || str_ends_with($domain, '.' . $own)))
            ) {
                return $sender;
            }
        }
        return null;
    }

    /**
     * A new grant from a request body, or the reason it is refused.
     *
     * @param array<string,mixed> $body
     * @param list<array<string,mixed>> $existing
     * @return array{kind:string,address:string,name:?string,company_id:?int}|string
     */
    public static function validate(array $body, array $existing): array|string
    {
        $kind = $body['kind'] ?? '';
        $address = strtolower(trim(self::text($body['address'] ?? '')));
        $name = mb_substr(trim(self::text($body['name'] ?? '')), 0, 200);
        $companyId = is_numeric($body['company_id'] ?? null) ? (int) $body['company_id'] : 0;

        if ($kind === 'person') {
            if (strlen($address) > 190 || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                return 'Bitte eine gültige E-Mail-Adresse angeben.';
            }
        } elseif ($kind === 'company') {
            if ($companyId < 1) {
                return 'Bitte eine Firma auswählen.';
            }
            $address = ltrim($address, '@');
            if ($address !== '' && preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $address) !== 1) {
                return 'Bitte eine Domain wie firma.de angeben.';
            }
            if (in_array($address, self::FREEMAIL, true)) {
                return 'Bei ' . $address . ' kann jeder eine Adresse anlegen. Bitte die Personen einzeln eintragen.';
            }
        } else {
            return 'kind must be person or company';
        }

        foreach ($existing as $sender) {
            $same = $sender['kind'] === $kind && $sender['address'] === $address;
            if ($same && ($address !== '' || $sender['company_id'] === $companyId)) {
                return 'Dieser Absender ist bereits eingetragen.';
            }
        }

        return [
            'kind' => $kind,
            'address' => $address,
            'name' => $name === '' ? null : $name,
            'company_id' => $companyId > 0 ? $companyId : null,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
