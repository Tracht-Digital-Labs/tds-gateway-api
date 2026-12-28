<?php
/**
 * API documentation for this module's routes — consumed through `ApiDocSource`
 * and rendered in the admin frontend's API reference (`GET /wiki.json`).
 *
 * `pattern` must match the Slim pattern in `register()` VERBATIM, inline regex
 * included: it is the join key for the route introspection.
 * `php/tests/BlogCmsApiDocsTest.php` fails the build if the documented set and
 * the registered set drift apart in either direction.
 */

declare(strict_types=1);

$blog = ['in' => 'path', 'name' => 'blog', 'type' => 'slug', 'required' => true, 'description' => 'Blog-Schlüssel (Kebab).'];
$slug = ['in' => 'path', 'name' => 'slug', 'type' => 'slug', 'required' => true, 'description' => 'Slug des Beitrags (Kebab). Er ist zusammen mit der Sprache der Schlüssel.'];
$langQuery = ['in' => 'query', 'name' => 'lang', 'type' => 'de|en', 'description' => 'Sprache; Vorgabe `de`.'];
$mediaKey = ['in' => 'path', 'name' => 'key', 'type' => 'string', 'required' => true, 'description' => 'Der Schlüssel des Bilds, 24 Hex-Zeichen.'];

return [
    [
        'method' => 'GET',
        'pattern' => '/content/blog',
        'tag' => 'Öffentlich',
        'summary' => 'Veröffentlichte Beiträge des gebundenen Blogs (Build-Quelle)',
        'description' => 'Die Nachfolgerin von `tds-content-api`s offener `/content/blog`, '
            . 'unter demselben Pfad, damit Blog und Landingpage **unverändert** '
            . 'weiterlesen. Liefert nur veröffentlichte Beiträge in der camelCase-Form, '
            . 'die `tds-shared` als `BlogPost` definiert; der Text bleibt Markdown und '
            . 'wird erst im Frontend gerendert. **Ein Datenbankproblem gibt eine leere '
            . 'Seite zurück, niemals 500**, der statische Build fällt dann auf seine '
            . 'eingebauten Vorgaben zurück statt zu scheitern.',
        'auth' => 'public',
        'params' => [
            $langQuery,
            ['in' => 'query', 'name' => 'limit', 'type' => 'int', 'description' => 'Seitengröße.'],
            ['in' => 'query', 'name' => 'cursor', 'type' => 'string', 'description' => 'Cursor aus der vorigen Antwort.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{posts: [...], nextCursor}`, bei einem Fehler eine leere Seite.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/content/blog/popular',
        'tag' => 'Öffentlich',
        'summary' => 'Beliebte Beiträge, mangels Zähler die neuesten',
        'description' => 'Dieses Modul führt **keinen** Aufrufzähler, „beliebt" fällt daher '
            . 'bewusst auf „neueste zuerst" zurück. Die Route existiert trotzdem, weil '
            . 'das Blog-Frontend einen gefüllten Tab erwartet; ein 404 wäre dort eine '
            . 'leere Rubrik.',
        'auth' => 'public',
        'params' => [
            $langQuery,
            ['in' => 'query', 'name' => 'limit', 'type' => 'int', 'description' => 'Seitengröße.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{posts: [...]}`'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/content/blog/{slug:[a-z0-9-]+}',
        'tag' => 'Öffentlich',
        'summary' => 'Einen veröffentlichten Beitrag lesen',
        'description' => 'Aus dem an den Site-Key gebundenen Blog und nur veröffentlicht: '
            . 'ein Entwurf ist über diese Route nicht erreichbar und ergibt 404. Für die '
            . 'Übergangsrelease bleibt der bisherige Standard-Blog die Rückfallauswahl, '
            . 'wenn kein gebundener Site-Key vorliegt.',
        'auth' => 'public',
        'params' => [$slug, $langQuery],
        'responses' => [
            ['status' => 200, 'description' => 'Der Beitrag in der `BlogPost`-Form, dazu `shortAnswer` (string|null), '
                . '`relatedProduct` (Shop-Slug|null) und `faq` (Liste `{question, answer}`, leer ohne Fragen).'],
            ['status' => 404, 'description' => 'Kein veröffentlichter Beitrag mit diesem Slug, auch bei einem Datenbankfehler.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/content/topics',
        'tag' => 'Öffentlich',
        'summary' => 'Kuratierte Themen, bewusst leer',
        'description' => 'Kuratierte Themen waren eine Funktion von `tds-content-api`, für '
            . 'die es hier keine Entsprechung gibt. Die Route antwortet in der Form, '
            . 'die die Frontends ohnehin als Rückfall behandeln, damit deren Build '
            . 'grün bleibt statt an einem 404 zu scheitern.',
        'auth' => 'public',
        'params' => [$langQuery],
        'responses' => [
            ['status' => 200, 'description' => 'Die „nichts gepflegt"-Form (leere Themen).'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/content/snippets',
        'tag' => 'Öffentlich',
        'summary' => 'Eigene Textbausteine, bewusst leer',
        'description' => 'Wie `/content/topics`: übernommen, damit die öffentlichen Builds '
            . 'unverändert durchlaufen.',
        'auth' => 'public',
        'responses' => [
            ['status' => 200, 'description' => 'Leere Textbausteine.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blog/summary',
        'tag' => 'Redaktion',
        'summary' => 'Anzahl der Beiträge',
        'description' => 'Die `dataEndpoint`-Route des Dashboard-Widgets.',
        'permission' => 'blog:read',
        'responses' => [
            ['status' => 200, 'description' => '`{posts: <Anzahl>}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:read`.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blogs',
        'tag' => 'Blogs',
        'summary' => 'Alle registrierten Blogs',
        'permission' => 'blog:read',
        'responses' => [
            ['status' => 200, 'description' => '`{blogs: [{id, blog_key, name, cache_url, updated_at}]}`: `cache_url` ist nur der Übergangs-Fallback; neue Verbindungen stehen in der Verbindungsressource.'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:read`.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/blogs',
        'tag' => 'Blogs',
        'summary' => 'Blog anlegen',
        'permission' => 'blog:write',
        'params' => [
            ['in' => 'body', 'name' => 'blog_key', 'type' => 'slug', 'required' => true, 'description' => 'Kebab-Schlüssel, eindeutig.'],
            ['in' => 'body', 'name' => 'name', 'type' => 'string', 'required' => true, 'description' => 'Anzeigename.'],
        ],
        'responses' => [
            ['status' => 201, 'description' => '`{id}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 409, 'description' => '`blog_key` ist bereits vergeben.'],
            ['status' => 422, 'description' => '`blog_key` ist kein Kebab-Slug, oder `name` fehlt.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/connection',
        'tag' => 'Verbindungen',
        'summary' => 'API-Verbindung eines Blogs lesen',
        'description' => 'Liefert ausschließlich die öffentliche Identität und echte '
            . 'Statuszeitpunkte. Site-Key und Cache-Token werden nie ausgegeben.',
        'permission' => 'blog:read',
        'params' => [$blog],
        'responses' => [
            ['status' => 200, 'description' => '`{connection: {resource_type, resource_id, origin, profile, bindings, scopes, status, paired_at, last_seen_at}}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:read`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog oder noch keine Verbindung.'],
            ['status' => 503, 'description' => 'Der zentrale Verbindungsdienst ist nicht verfügbar.'],
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/connection',
        'tag' => 'Verbindungen',
        'summary' => 'API-Verbindung eines Blogs trennen',
        'permission' => 'blog:write',
        'params' => [$blog],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true, deleted: bool}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
            ['status' => 503, 'description' => 'Der zentrale Verbindungsdienst ist nicht verfügbar.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/connection/pairing',
        'tag' => 'Verbindungen',
        'summary' => 'Blog mit seiner öffentlichen Site verbinden oder neu verbinden',
        'description' => 'Erzeugt eine zehn Minuten gültige, einmal verwendbare Freigabe '
            . 'und liefert sie serverseitig direkt an die HTTPS-Origin. Schlägt das fehl, '
            . 'enthält `fallback_url` den Einrichtungslink; das Geheimnis steht nur im '
            . 'URL-Fragment. Eine bestehende Verbindung bleibt bis zur Finalisierung aktiv.',
        'permission' => 'blog:write',
        'params' => [
            $blog,
            ['in' => 'body', 'name' => 'origin', 'type' => 'https-origin', 'required' => true, 'description' => 'Reine HTTPS-Origin des Blogs, ohne Zugangsdaten, Pfad, Query oder Fragment.'],
            ['in' => 'body', 'name' => 'bindings', 'type' => 'object', 'description' => 'Optional `{website: "<site_key>"}`. Bei genau einer Website wird automatisch gebunden; bei mehreren ist die Auswahl Pflicht.'],
        ],
        'responses' => [
            ['status' => 201, 'description' => 'Geheimnisfreier Lieferstatus mit optionaler `connection` oder `fallback_url`.'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
            ['status' => 422, 'description' => 'Ungültige Origin, fehlende Auswahl bei mehreren Websites oder unbekannter Website-Schlüssel.'],
            ['status' => 429, 'description' => 'Zu viele Pairing-Versuche.'],
            ['status' => 503, 'description' => 'Pairing- oder Verbindungsdienst ist nicht verfügbar.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blog/authors',
        'tag' => 'Autoren',
        'summary' => 'Autorenverzeichnis für Bylines',
        'description' => 'Blog-übergreifend: ein Autor kann in mehreren Blogs zeichnen.',
        'permission' => 'blog:read',
        'responses' => [
            ['status' => 200, 'description' => '`{authors: [{id, name, bio, avatar_url, user_id}]}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:read`.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/blog/authors',
        'tag' => 'Autoren',
        'summary' => 'Autor anlegen oder die Momentaufnahme eines Nutzers auffrischen',
        'description' => 'Mit `user_id` ist der Autor an einen Panel-Nutzer gebunden und es '
            . 'gibt **genau eine** Momentaufnahme je Nutzer (erneutes Senden frischt '
            . 'sie auf, statt ein Duplikat anzulegen). Ohne `user_id` entsteht ein '
            . 'freier Gastautor.',
        'permission' => 'blog:write',
        'params' => [
            ['in' => 'body', 'name' => 'name', 'type' => 'string', 'required' => true, 'description' => 'Anzeigename der Byline.'],
            ['in' => 'body', 'name' => 'user_id', 'type' => 'int', 'description' => 'Panel-Nutzer, an den die Byline gebunden wird.'],
            ['in' => 'body', 'name' => 'bio', 'type' => 'string', 'description' => 'Optional, auf 500 Zeichen gekürzt.'],
            ['in' => 'body', 'name' => 'avatar_url', 'type' => 'string', 'description' => 'Optional, auf 500 Zeichen gekürzt.'],
        ],
        'responses' => [
            ['status' => 201, 'description' => '`{id}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 422, 'description' => '`name` fehlt.'],
        ],
    ],
    [
        'method' => 'PUT',
        'pattern' => '/blog/authors/{id:[0-9]+}',
        'tag' => 'Autoren',
        'summary' => 'Autor bearbeiten',
        'description' => 'Ändert Name, Kurzbio und Avatar an Ort und Stelle. Die Beiträge '
            . 'behalten ihre Byline, anders als beim Entfernen und neu Anlegen.',
        'permission' => 'blog:write',
        'params' => [
            ['in' => 'path', 'name' => 'id', 'type' => 'int', 'required' => true, 'description' => 'Id des Autors.'],
            ['in' => 'body', 'name' => 'name', 'type' => 'string', 'required' => true, 'description' => 'Anzeigename der Byline.'],
            ['in' => 'body', 'name' => 'bio', 'type' => 'string', 'description' => 'Optional, auf 500 Zeichen gekürzt. Leer entfernt die Kurzbio.'],
            ['in' => 'body', 'name' => 'avatar_url', 'type' => 'string', 'description' => 'Optional, auf 500 Zeichen gekürzt. Leer entfernt den Avatar.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannte Id.'],
            ['status' => 422, 'description' => '`name` fehlt.'],
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => '/blog/authors/{id:[0-9]+}',
        'tag' => 'Autoren',
        'summary' => 'Autor entfernen',
        'permission' => 'blog:write',
        'params' => [
            ['in' => 'path', 'name' => 'id', 'type' => 'int', 'required' => true, 'description' => 'Id des Autors.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/content/blog-media/{key:[a-f0-9]{24}}',
        'tag' => 'Öffentlich',
        'summary' => 'Ein Bild aus einem Beitrag',
        'description' => 'Wird von den Browsern der Leser und von Vorschau-Crawlern geladen und '
            . 'liegt deshalb bewusst außerhalb der Routen, die einen Site-Key verlangen. '
            . 'Ein neuer Upload bekommt eine neue Adresse, das Bild darf dauerhaft im Cache bleiben.',
        'auth' => 'public',
        'params' => [$mediaKey],
        'responses' => [
            ['status' => 200, 'description' => 'Das Bild (JPEG, PNG oder WebP).'],
            ['status' => 404, 'description' => 'Kein Bild unter dieser Adresse.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/media',
        'tag' => 'Bilder',
        'summary' => 'Bilder eines Blogs',
        'permission' => 'blog:read',
        'params' => [$blog],
        'responses' => [
            ['status' => 200, 'description' => '`{media: [{key, filename, alt, aiGenerated, width, height, sizeBytes, usedIn}]}`; `usedIn` nennt die Slugs der Beiträge, die das Bild zeigen.'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:read`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/media',
        'tag' => 'Bilder',
        'summary' => 'Bild hochladen',
        'description' => 'Multipart. Das Format wird an den Bytes erkannt, nicht am Dateinamen.',
        'permission' => 'blog:write',
        'params' => [
            $blog,
            ['in' => 'body', 'name' => 'file', 'type' => 'file', 'required' => true, 'description' => 'JPEG, PNG oder WebP, höchstens 3 MB.'],
            ['in' => 'body', 'name' => 'alt', 'type' => 'string', 'description' => 'Bildbeschreibung, höchstens 300 Zeichen.'],
        ],
        'responses' => [
            ['status' => 201, 'description' => '`{media: {...}}`'],
            ['status' => 400, 'description' => 'Keine oder eine unvollständige Datei.'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
            ['status' => 413, 'description' => 'Größer als 3 MB.'],
            ['status' => 415, 'description' => 'Kein JPEG, PNG oder WebP.'],
        ],
    ],
    [
        'method' => 'PUT',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/media/{key:[a-f0-9]{24}}',
        'tag' => 'Bilder',
        'summary' => 'Bildbeschreibung ändern',
        'description' => 'Gilt für künftiges Einfügen. In bestehenden Beiträgen steht die Beschreibung im Text.',
        'permission' => 'blog:write',
        'params' => [
            $blog,
            $mediaKey,
            ['in' => 'body', 'name' => 'alt', 'type' => 'string', 'description' => 'Bildbeschreibung, höchstens 300 Zeichen.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog oder unbekanntes Bild.'],
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/media/{key:[a-f0-9]{24}}',
        'tag' => 'Bilder',
        'summary' => 'Bild löschen',
        'permission' => 'blog:write',
        'params' => [$blog, $mediaKey],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog oder unbekanntes Bild.'],
            ['status' => 409, 'description' => 'Ein Beitrag zeigt das Bild noch; `usedIn` nennt die Slugs.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/posts',
        'tag' => 'Redaktion',
        'summary' => 'Beiträge eines Blogs: Entwürfe eingeschlossen',
        'description' => 'Die redaktionelle Sicht, im Gegensatz zur öffentlichen '
            . '`/content/blog`: hier sind auch unveröffentlichte Beiträge dabei.',
        'permission' => 'blog:read',
        'params' => [$blog, $langQuery],
        'responses' => [
            ['status' => 200, 'description' => '`{posts: [...]}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:read`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
        ],
    ],
    [
        'method' => 'GET',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/posts/{slug:[a-z0-9-]+}',
        'tag' => 'Redaktion',
        'summary' => 'Einen Beitrag zum Bearbeiten lesen',
        'permission' => 'blog:read',
        'params' => [$blog, $slug, $langQuery],
        'responses' => [
            ['status' => 200, 'description' => 'Der Beitrag mit allen redaktionellen Feldern.'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:read`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog oder Beitrag.'],
        ],
    ],
    [
        'method' => 'PUT',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/posts/{slug:[a-z0-9-]+}',
        'tag' => 'Redaktion',
        'summary' => 'Beitrag speichern (anlegen oder überschreiben)',
        'description' => 'Ein Upsert über (Blog, Slug, Sprache). Drei Seiteneffekte: das '
            . 'Speichern **löscht das `machine_translated`-Kennzeichen** (Handarbeit '
            . 'sticht Maschine), es **legt die Gegensprache maschinell an** (DeepL, '
            . 'best effort, nur für Veröffentlichtes). `published_at` wird beim ersten '
            . 'Veröffentlichen automatisch gesetzt. Eine unbekannte `author_id` wird '
            . 'stillschweigend verworfen statt die Anfrage abzulehnen: eine gelöschte '
            . 'Byline soll das Speichern nicht blockieren.'
            . "\n\n" . 'Der Seiten-Cache wird **artikelgenau** neu gebaut: gemeldet wird '
            . 'genau dieser Beitrag (`{type:"post", id:"<slug>"}`), und welche Seiten das '
            . 'sind (Artikelseite, Übersicht, Kategorie, Schlagwort, Autor, Feed) '
            . 'entscheidet der öffentliche Blog anhand seiner eigenen Routen-Tabelle. '
            . 'Wurde die Gegensprache im selben Aufruf maschinell übersetzt, entfällt die '
            . 'Sprachangabe, damit auch der englische Artikel neu gerendert wird.',
        'permission' => 'blog:write',
        'params' => [
            $blog,
            $slug,
            ['in' => 'body', 'name' => 'title', 'type' => 'string', 'required' => true, 'description' => 'Darf nicht leer sein.'],
            ['in' => 'body', 'name' => 'body', 'type' => 'markdown', 'required' => true, 'description' => 'Der Beitragstext als Markdown. Darf nicht leer sein.'],
            ['in' => 'body', 'name' => 'lang', 'type' => 'de|en', 'description' => 'Sprache dieser Fassung; Vorgabe `de`.'],
            ['in' => 'body', 'name' => 'draft', 'type' => 'bool', 'description' => 'Vorgabe **true**, ohne Angabe wird als Entwurf gespeichert.'],
            ['in' => 'body', 'name' => 'category', 'type' => 'string', 'description' => 'Vorgabe `allgemein`.'],
            ['in' => 'body', 'name' => 'excerpt', 'type' => 'string', 'description' => 'Anrisstext.'],
            ['in' => 'body', 'name' => 'meta_description', 'type' => 'string', 'description' => 'SEO-Beschreibung, auf 300 Zeichen gekürzt.'],
            ['in' => 'body', 'name' => 'tags', 'type' => 'string', 'description' => 'Kommaliste, auf 200 Zeichen gekürzt.'],
            ['in' => 'body', 'name' => 'short_answer', 'type' => 'string', 'description' => 'Kurzantwort auf die Titelfrage, höchstens 400 Zeichen.'],
            ['in' => 'body', 'name' => 'related_product', 'type' => 'string', 'description' => 'Slug der passenden Shop-Leistung.'],
            ['in' => 'body', 'name' => 'faq', 'type' => 'list', 'description' => 'Höchstens 6 Einträge `{question, answer}`; leere Paare entfallen.'],
            ['in' => 'body', 'name' => 'cover_hint', 'type' => 'string', 'description' => 'Hinweis für das Titelbild.'],
            ['in' => 'body', 'name' => 'author_id', 'type' => 'int', 'description' => 'Byline. Unbekannte Ids werden verworfen.'],
            ['in' => 'body', 'name' => 'published_at', 'type' => 'datetime', 'description' => 'Nur für Veröffentlichtes; leer ⇒ jetzt.'],
        ],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true, translated: bool, cache_status, cached, rebuilt, skipped, failed, unknownEvents}`: '
                . '`translated` sagt, ob die Gegensprache geschrieben wurde; `cached`, ob '
                . 'wirklich ein Cache-Neubau rausgegangen ist. Ein Entwurf löst nie einen '
                . 'aus, deshalb darf die Oberfläche das nicht aus `ok` ableiten.'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
            ['status' => 422, 'description' => '`title` oder `body` fehlt, oder Kurzantwort, Leistung oder FAQ verletzen ihre Grenzen.'],
        ],
    ],
    [
        'method' => 'DELETE',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/posts/{slug:[a-z0-9-]+}',
        'tag' => 'Redaktion',
        'summary' => 'Beitrag löschen',
        'permission' => 'blog:write',
        'params' => [$blog, $slug, $langQuery],
        'responses' => [
            ['status' => 200, 'description' => '`{ok: true}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/blog-cms/scheduled',
        'tag' => 'Verbindungen',
        'auth' => 'public',
        'summary' => 'Fällige geplante Beiträge ankündigen',
        'description' => 'Sucht veröffentlichte Beiträge, deren `published_at` erreicht ist und deren '
            . 'Seiten noch nicht neu gebaut wurden, stößt den Seiten-Cache je Beitrag an und markiert ihn. '
            . 'Ein geplanter Job ruft das alle 15 Minuten auf. Öffentlich, weil wiederholbar ohne Wirkung: '
            . 'Es betrifft nur Beiträge, die ohnehin schon öffentlich sind. Nicht erreichbare Sites bleiben '
            . 'fällig und werden beim nächsten Aufruf erneut versucht.',
        'responses' => [
            ['status' => 200, 'description' => '`{announced: [{blog, slug, lang}], pending: [{blog, slug, lang, cache_status}]}`'],
            ['status' => 503, 'description' => 'Datenbank nicht erreichbar.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/cache/rebuild',
        'tag' => 'Verbindungen',
        'summary' => 'Seiten-Cache eines Blogs neu bauen',
        'description' => 'Rendert Seiten aus bereits gespeichertem Inhalt, ohne Build oder '
            . 'Deployment. Ohne '
            . '`slug` werden die Übersichts- und Archivseiten erfasst, mit `slug` '
            . 'zusätzlich der Artikel samt seiner Kategorie-, Tag- und Autorenseiten.',
        'permission' => 'blog:write',
        'params' => [
            $blog,
            ['in' => 'body', 'name' => 'slug', 'type' => 'string', 'description' => 'Nur diesen Beitrag (und was ihn listet) neu bauen.'],
            ['in' => 'body', 'name' => 'lang', 'type' => 'string', 'description' => '`de` oder `en`; ohne Angabe beide Sprachbäume.'],
        ],
        'responses' => [
            ['status' => 202, 'description' => '`{ok: true, cache_status: "refreshed", cached: true, rebuilt, skipped, failed, unknownEvents}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
            ['status' => 422, 'description' => 'Die gespeicherte Übergangs-Origin ist ungültig.'],
            ['status' => 503, 'description' => 'Der Blog ist nicht verbunden oder die Cache-Anbindung ist nicht vollständig konfiguriert.'],
            ['status' => 502, 'description' => 'Die öffentliche Site meldete einen Fehler oder nur einen Teilerfolg.'],
        ],
    ],
    [
        'method' => 'POST',
        'pattern' => '/blogs/{blog:[a-z0-9-]+}/translations/backfill',
        'tag' => 'Redaktion',
        'summary' => 'Fehlende Übersetzungen für alle Beiträge nachziehen',
        'description' => 'Läuft über die von Hand gepflegten Beiträge und legt die '
            . 'Gegensprache maschinell an. **Maschinelle Fassungen sind Ziele, keine '
            . 'Quellen** und werden übersprungen, sonst würde eine Übersetzung eine '
            . 'Übersetzung übersetzen.',
        'permission' => 'blog:write',
        'params' => [$blog],
        'responses' => [
            ['status' => 200, 'description' => '`{created, translation_skipped, cache_status, cached, rebuilt, skipped, failed, unknownEvents}`'],
            ['status' => 401, 'description' => 'Keine Sitzung.'],
            ['status' => 403, 'description' => 'Kein `blog:write`.'],
            ['status' => 404, 'description' => 'Unbekannter Blog.'],
            ['status' => 503, 'description' => 'Kein DeepL-Schlüssel hinterlegt oder Auto-Übersetzung abgeschaltet.'],
        ],
    ],
    ...require __DIR__ . '/newsletter.php',
];
