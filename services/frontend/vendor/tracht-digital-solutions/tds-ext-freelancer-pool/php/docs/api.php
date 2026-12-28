<?php
/**
 * API documentation for this module's routes, rendered in the admin frontend's
 * API reference. `FreelancerPoolApiDocsTest` asserts that the documented and
 * the mounted routes are the same set. `pattern` matches the Slim pattern
 * verbatim, inline regex included.
 */

declare(strict_types=1);

$noSession = ['status' => 401, 'description' => 'Keine Sitzung.'];

return [
    [
        'method' => 'POST',
        'pattern' => '/freelancer-pool',
        'tag' => 'Eintragung',
        'summary' => 'Freelancer trägt sich in den Pool ein (öffentlich)',
        'description' => 'Das Formular der Landingpage sendet hierher. Ein ausgefülltes Feld `website` gilt als Bot '
            . 'und wird stillschweigend mit 202 angenommen. Höchstens drei Eintragungen je IP und Stunde; '
            . 'die IP wird nur als gesalzener Hash gespeichert.',
        'auth' => 'public',
        'params' => [
            ['in' => 'body', 'name' => 'name', 'type' => 'string', 'required' => true, 'description' => '2 bis 200 Zeichen.'],
            ['in' => 'body', 'name' => 'email', 'type' => 'string', 'required' => true, 'description' => 'Gültige E-Mail-Adresse.'],
            ['in' => 'body', 'name' => 'skills', 'type' => 'string', 'required' => true, 'description' => 'Schwerpunkte und Technik, 2 bis 1000 Zeichen.'],
            ['in' => 'body', 'name' => 'links', 'type' => 'string[]', 'description' => 'Bis zu fünf Profil-Links (http/https), z. B. LinkedIn, Xing, GitHub.'],
            ['in' => 'body', 'name' => 'location', 'type' => 'string', 'description' => 'Ort, bis 200 Zeichen.'],
            ['in' => 'body', 'name' => 'work_mode', 'type' => 'string', 'description' => '`remote`, `onsite` oder `both`.'],
            ['in' => 'body', 'name' => 'phone', 'type' => 'string', 'description' => 'Optional: Ziffern, Leerzeichen und + ( ) / . -'],
            ['in' => 'body', 'name' => 'message', 'type' => 'string', 'description' => 'Optional, bis 3000 Zeichen.'],
            ['in' => 'body', 'name' => 'lang', 'type' => 'string', 'description' => '`de` oder `en`.'],
            ['in' => 'body', 'name' => 'consent', 'type' => 'bool', 'required' => true, 'description' => 'Muss `true` sein: Einwilligung in die Speicherung.'],
        ],
        'responses' => [
            ['status' => 201, 'description' => '`{ok: true}`'],
            ['status' => 202, 'description' => 'Honeypot ausgefüllt, nichts gespeichert.'],
            ['status' => 422, 'description' => '`{error, field}` mit dem ersten ungültigen Feld.'],
            ['status' => 429, 'description' => 'Zu viele Eintragungen von dieser IP.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/freelancer-pool/summary',
        'tag' => 'Pool',
        'summary' => 'Anzahl neuer Einträge für das Dashboard-Widget',
        'permission' => 'freelancer-pool:read',
        'responses' => [
            ['status' => 200, 'description' => '`{new}`'],
            $noSession,
            ['status' => 403, 'description' => 'Kein `freelancer-pool:read`.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/freelancer-pool/entries',
        'tag' => 'Pool',
        'summary' => 'Einträge, neueste zuerst',
        'permission' => 'freelancer-pool:read',
        'params' => [
            ['in' => 'query', 'name' => 'status', 'type' => 'string', 'description' => '`new`, `contacted` oder `archived`; leer für alle.'],
            ['in' => 'query', 'name' => 'q', 'type' => 'string', 'description' => 'Suche in Name, E-Mail, Schwerpunkten und Ort.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{entries: [{id, name, email, phone, location, work_mode, skills, message, links, lang, status, note, consent_at, consent_version, created_at, updated_at}]}`'],
            $noSession,
            ['status' => 403, 'description' => 'Kein `freelancer-pool:read`.'],
            ['status' => 422, 'description' => 'Unbekannter Status.'],
        ],
    ],
    [
        'method' => 'PATCH',
        'pattern' => '/freelancer-pool/entries/{id:[0-9]+}',
        'tag' => 'Pool',
        'summary' => 'Status oder Notiz eines Eintrags ändern',
        'permission' => 'freelancer-pool:write',
        'params' => [
            ['in' => 'path', 'name' => 'id', 'type' => 'int', 'required' => true, 'description' => 'Id des Eintrags.'],
            ['in' => 'body', 'name' => 'status', 'type' => 'string', 'description' => '`new`, `contacted` oder `archived`.'],
            ['in' => 'body', 'name' => 'note', 'type' => 'string', 'description' => 'Interne Notiz, bis 2000 Zeichen; leer entfernt sie.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            $noSession,
            ['status' => 403, 'description' => 'Kein `freelancer-pool:write`.'],
            ['status' => 404, 'description' => 'Unbekannte Id.'],
            ['status' => 422, 'description' => 'Unbekannter Status oder zu lange Notiz.'],
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => '/freelancer-pool/entries/{id:[0-9]+}',
        'tag' => 'Pool',
        'summary' => 'Eintrag endgültig löschen',
        'description' => 'Für Löschanfragen: Die Zeile wird entfernt, nicht nur markiert.',
        'permission' => 'freelancer-pool:write',
        'params' => [
            ['in' => 'path', 'name' => 'id', 'type' => 'int', 'required' => true, 'description' => 'Id des Eintrags.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            $noSession,
            ['status' => 403, 'description' => 'Kein `freelancer-pool:write`.'],
        ],
    ],
];
