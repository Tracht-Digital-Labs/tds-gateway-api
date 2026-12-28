<?php
/**
 * API documentation of the newsletter routes, merged into `api.php`. The same
 * rule applies: `pattern` is the Slim pattern verbatim.
 */

declare(strict_types=1);

$blog = ['in' => 'path', 'name' => 'blog', 'type' => 'slug', 'required' => true, 'description' => 'Blog-Schlüssel (Kebab).'];
$issue = ['in' => 'path', 'name' => 'id', 'type' => 'int', 'required' => true, 'description' => 'ID der Ausgabe.'];
$token = ['in' => 'body', 'name' => 'token', 'type' => 'string', 'required' => true, 'description' => 'Token aus dem Link der E-Mail.'];
$fields = [
    ['in' => 'body', 'name' => 'subject', 'type' => 'string', 'required' => true, 'description' => 'Betreff, bis 200 Zeichen.'],
    ['in' => 'body', 'name' => 'intro', 'type' => 'string', 'description' => 'Einleitung als reiner Text, bis 5000 Zeichen. Eine Leerzeile trennt Absätze.'],
    ['in' => 'body', 'name' => 'post_slugs', 'type' => 'string[]', 'description' => 'Bis zu 10 veröffentlichte Beiträge. Einleitung oder Beiträge müssen vorhanden sein.'],
    ['in' => 'body', 'name' => 'lang', 'type' => 'de|en', 'description' => 'Sprache; bestimmt auch, welche Abonnenten die Ausgabe bekommen.'],
];
$denied = static fn (string $permission): array => [
    ['status' => 401, 'description' => 'Keine Sitzung.'],
    ['status' => 403, 'description' => "Kein `{$permission}`."],
];
$noBlog = ['status' => 404, 'description' => 'Unbekannter Blog.'];
$noIssue = ['status' => 404, 'description' => 'Unbekannter Blog oder unbekannte Ausgabe.'];
$noMail = ['status' => 503, 'description' => 'Kein SMTP eingerichtet (`code: "mailer"`) oder der Blog hat keine Adresse (`code: "origin"`).'];

$issues = '/blogs/{blog:[a-z0-9-]+}/newsletter/issues';

return [
    [
        'method' => 'POST',
        'pattern' => '/newsletter/subscribe',
        'tag' => 'Newsletter',
        'summary' => 'Newsletter-Anmeldung aus dem öffentlichen Formular',
        'description' => 'Speichert die Adresse als unbestätigt und verschickt den Bestätigungslink (48 Stunden gültig). '
            . 'Die Antwort ist für neue, wartende und bestätigte Adressen gleich, damit sich nicht abfragen lässt, wer '
            . 'abonniert hat. Eine Adresse bekommt höchstens alle 10 Minuten eine Bestätigungsmail. Gilt für den Standard-Blog.',
        'auth' => 'public',
        'params' => [
            ['in' => 'body', 'name' => 'email', 'type' => 'string', 'required' => true, 'description' => 'E-Mail-Adresse.'],
            ['in' => 'body', 'name' => 'lang', 'type' => 'de|en', 'description' => 'Sprache des Newsletters; Vorgabe `de`.'],
            ['in' => 'body', 'name' => 'website', 'type' => 'string', 'description' => 'Honeypot. Ausgefüllt wird die Anfrage still verworfen.'],
        ],
        'responses' => [
            ['status' => 202, 'description' => '`{ok: true}`'],
            ['status' => 422, 'description' => 'Keine gültige E-Mail-Adresse.'],
            ['status' => 429, 'description' => 'Mehr als 5 Bestätigungsmails in 10 Minuten von derselben IP.'],
            ['status' => 503, 'description' => 'Kein Blog, keine Blog-Adresse, kein SMTP, oder die Mail ging nicht raus.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/newsletter/confirm',
        'tag' => 'Newsletter',
        'summary' => 'Newsletter-Anmeldung bestätigen',
        'auth' => 'public',
        'params' => [$token],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`, auch beim zweiten Klick.'],
            ['status' => 404, 'description' => 'Link ungültig oder abgelaufen.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/newsletter/unsubscribe',
        'tag' => 'Newsletter',
        'summary' => 'Newsletter abbestellen',
        'description' => 'Löscht die Adresse. Ein unbekanntes Token antwortet genauso, ein zweiter Klick ist kein Fehler.',
        'auth' => 'public',
        'params' => [$token],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ['status' => 422, 'description' => 'Kein Token.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/newsletter/blogs',
        'tag' => 'Newsletter',
        'summary' => 'Blogs für die Newsletter-Seite',
        'permission' => 'newsletter:read',
        'responses' => [
            ['status' => 200, 'description' => '`{blogs: [{blog_key, name}]}`'],
            ...$denied('newsletter:read'),
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/newsletter/subscribers',
        'tag' => 'Newsletter',
        'summary' => 'Abonnenten auflisten und suchen',
        'description' => 'Neueste zuerst, höchstens 200. `matching` nennt die Trefferzahl ohne diese Grenze.',
        'permission' => 'newsletter:read',
        'params' => [
            $blog,
            ['in' => 'query', 'name' => 'q', 'type' => 'string', 'description' => 'Teil der E-Mail-Adresse.'],
            ['in' => 'query', 'name' => 'status', 'type' => 'pending|confirmed', 'description' => 'Nur dieser Status.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{subscribers: [{id, email, lang, status, created_at, confirmed_at}], matching, counts: {pending, confirmed, confirmed_de, confirmed_en}}`'],
            ...$denied('newsletter:read'),
            $noBlog,
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/newsletter/subscribers/{id:[0-9]+}',
        'tag' => 'Newsletter',
        'summary' => 'Abonnenten austragen',
        'description' => 'Löscht die Adresse. Zahlen bereits versendeter Ausgaben bleiben erhalten.',
        'permission' => 'newsletter:write',
        'params' => [$blog, ['in' => 'path', 'name' => 'id', 'type' => 'int', 'required' => true, 'description' => 'ID des Abonnenten.']],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ...$denied('newsletter:write'),
            ['status' => 404, 'description' => 'Unbekannter Blog oder Abonnent.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/newsletter/posts',
        'tag' => 'Newsletter',
        'summary' => 'Beiträge, die eine Ausgabe verlinken kann',
        'permission' => 'newsletter:read',
        'params' => [$blog],
        'responses' => [
            ['status' => 200, 'description' => '`{posts: [{slug, lang, title}]}`, die 100 neuesten veröffentlichten.'],
            ...$denied('newsletter:read'),
            $noBlog,
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => $issues,
        'tag' => 'Newsletter',
        'summary' => 'Ausgaben mit Versandzahlen',
        'permission' => 'newsletter:read',
        'params' => [$blog],
        'responses' => [
            ['status' => 200, 'description' => '`{issues: [{id, lang, subject, intro, post_slugs, posts, status, created_at, started_at, sent_at, deliveries: {queued, sending, sent, failed, unclear}}]}`'],
            ...$denied('newsletter:read'),
            $noBlog,
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => $issues,
        'tag' => 'Newsletter',
        'summary' => 'Ausgabe als Entwurf anlegen',
        'permission' => 'newsletter:write',
        'params' => [$blog, ...$fields],
        'responses' => [
            ['status' => 201, 'description' => '`{id}`'],
            ...$denied('newsletter:write'),
            $noBlog,
            ['status' => 422, 'description' => 'Betreff oder Inhalt fehlt oder ist zu lang.'],
        ],
    ],
    [
        'method' => 'PUT',
        'pattern' => $issues . '/{id:[0-9]+}',
        'tag' => 'Newsletter',
        'summary' => 'Entwurf ändern',
        'permission' => 'newsletter:write',
        'params' => [$blog, $issue, ...$fields],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ...$denied('newsletter:write'),
            $noIssue,
            ['status' => 409, 'description' => 'Der Versand hat schon begonnen.'],
            ['status' => 422, 'description' => 'Betreff oder Inhalt fehlt oder ist zu lang.'],
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => $issues . '/{id:[0-9]+}',
        'tag' => 'Newsletter',
        'summary' => 'Entwurf löschen',
        'permission' => 'newsletter:write',
        'params' => [$blog, $issue],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ...$denied('newsletter:write'),
            $noIssue,
            ['status' => 409, 'description' => 'Der Versand hat schon begonnen.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => $issues . '/{id:[0-9]+}/test',
        'tag' => 'Newsletter',
        'summary' => 'Testmail einer Ausgabe an eine Adresse',
        'permission' => 'newsletter:write',
        'params' => [$blog, $issue, ['in' => 'body', 'name' => 'email', 'type' => 'string', 'required' => true, 'description' => 'Empfänger der Testmail.']],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ...$denied('newsletter:write'),
            $noIssue,
            ['status' => 409, 'description' => 'Ein ausgewählter Beitrag ist nicht veröffentlicht.'],
            ['status' => 422, 'description' => 'Keine gültige E-Mail-Adresse.'],
            ['status' => 502, 'description' => 'Der Mailserver hat die Mail abgelehnt.'],
            $noMail,
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => $issues . '/{id:[0-9]+}/start',
        'tag' => 'Newsletter',
        'summary' => 'Versand einer Ausgabe beginnen',
        'description' => 'Hält Titel, Auszüge und Links der Beiträge fest und reiht alle bestätigten Abonnenten der Sprache '
            . 'ein. Verschickt selbst nichts; das macht `/batch`.',
        'permission' => 'newsletter:write',
        'params' => [$blog, $issue],
        'responses' => [
            ['status' => 200, 'description' => '`{remaining}`, die Zahl der Empfänger.'],
            ...$denied('newsletter:write'),
            $noIssue,
            ['status' => 409, 'description' => 'Schon begonnen, oder ein ausgewählter Beitrag ist nicht veröffentlicht.'],
            ['status' => 422, 'description' => 'Keine bestätigten Abonnenten in dieser Sprache.'],
            $noMail,
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => $issues . '/{id:[0-9]+}/batch',
        'tag' => 'Newsletter',
        'summary' => 'Die nächsten Mails einer Ausgabe verschicken',
        'description' => 'Bis zu 20 Mails je Aufruf. Das Panel wiederholt den Aufruf, bis `remaining` 0 ist. Parallele '
            . 'Aufrufe sind sicher, jeder Empfänger wird nur einmal vergeben.',
        'permission' => 'newsletter:write',
        'params' => [$blog, $issue],
        'responses' => [
            ['status' => 200, 'description' => '`{sent, failed, remaining}`'],
            ...$denied('newsletter:write'),
            $noIssue,
            ['status' => 409, 'description' => 'Der Versand wurde nicht begonnen.'],
            $noMail,
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => $issues . '/{id:[0-9]+}/retry',
        'tag' => 'Newsletter',
        'summary' => 'Fehlgeschlagene Mails erneut einreihen',
        'description' => 'Nur Mails, die der Mailserver abgelehnt hat. Bei abgebrochenen (`unclear`) ist offen, ob sie '
            . 'ankamen; sie werden nicht wiederholt.',
        'permission' => 'newsletter:write',
        'params' => [$blog, $issue],
        'responses' => [
            ['status' => 200, 'description' => '`{remaining}`, die Zahl der eingereihten Mails.'],
            ...$denied('newsletter:write'),
            $noIssue,
        ],
    ],
];
