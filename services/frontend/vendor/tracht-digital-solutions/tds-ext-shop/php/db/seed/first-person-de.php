<?php
declare(strict_types=1);

/**
 * German shop copy without a sentence that opens with "Ich" (2026-12-08):
 * every sentence as the catalogue seeds wrote it => its rewrite.
 *
 * Applied by `20261208000001_shop_rewrite_first_person_de` to the German
 * product translations and category texts. Whole sentences only, so a
 * hand-edited text keeps its own wording. No value contains a double quote
 * or a backslash: the FAQ columns are JSON and are rewritten as text.
 */
return [
    // Service packages (20260915) and their answers
    'Ich nehme Ihre Abläufe, Programme und Ideen auf und sage Ihnen schriftlich, was sich zuerst lohnt, was warten kann und mit welchen Kosten Sie rechnen sollten.'
        => 'Eine Bestandsaufnahme Ihrer Abläufe, Programme und Ideen, mit schriftlicher Einschätzung: was sich zuerst lohnt, was warten kann und mit welchen Kosten Sie rechnen sollten.',
    'Ich prüfe Ihre bestehende Webseite auf Handy-Tauglichkeit, Ladezeit, Auffindbarkeit und Verständlichkeit und gebe Ihnen eine sortierte Liste, was sich wirklich lohnt.'
        => 'Ihre bestehende Webseite wird auf Handy-Tauglichkeit, Ladezeit, Auffindbarkeit und Verständlichkeit geprüft. Sie erhalten eine sortierte Liste der Maßnahmen, die sich lohnen.',
    'Ich prüfe die Seite, ohne dass Sie etwas freischalten oder installieren müssen.'
        => 'Geprüft wird von außen, ohne dass Sie etwas freischalten oder installieren müssen.',
    'Ich richte Ihr Google-Unternehmensprofil ein oder bringe ein bestehendes in Ordnung, damit Ihr Betrieb in der Google-Suche und bei Maps mit den richtigen Angaben erscheint.'
        => 'Ihr Google-Unternehmensprofil wird eingerichtet oder ein bestehendes in Ordnung gebracht, damit Ihr Betrieb in der Google-Suche und bei Maps mit den richtigen Angaben erscheint.',
    'Ich richte alles ein und gebe Ihnen Bescheid, sobald das Profil vollständig ist.'
        => 'Danach richte ich alles ein und gebe Ihnen Bescheid, sobald das Profil vollständig ist.',
    'Ich gehe einen Ablauf, der Sie regelmäßig Zeit kostet, Schritt für Schritt mit Ihnen durch und zeige Ihnen, was sich streichen, vereinfachen oder automatisieren lässt.'
        => 'Gemeinsam gehen wir einen Ablauf, der Sie regelmäßig Zeit kostet, Schritt für Schritt durch. Sie sehen danach, was sich streichen, vereinfachen oder automatisieren lässt.',
    'Ich zeige Ihnen, was sich streichen, vereinfachen oder automatisieren lässt.'
        => 'Sie sehen danach, was sich streichen, vereinfachen oder automatisieren lässt.',
    'Ich prüfe, ob und wie das mit den vorhandenen Schnittstellen geht, was es kostet und ob es einen einfacheren Weg gibt.'
        => 'Geprüft wird, ob und wie das mit den vorhandenen Schnittstellen geht, was es kostet und ob es einen einfacheren Weg gibt.',
    'Ich prüfe, ob und wie zwei Programme über ihre vorhandenen Schnittstellen Daten austauschen können.'
        => 'Geprüft wird, ob und wie zwei Programme über ihre vorhandenen Schnittstellen Daten austauschen können.',
    'Ich prüfe Ihre Website auf Handy-Tauglichkeit, Ladezeit, Auffindbarkeit und Verständlichkeit.'
        => 'Ihre Website wird auf Handy-Tauglichkeit, Ladezeit, Auffindbarkeit und Verständlichkeit geprüft.',
    'Ich richte Ihr Google-Unternehmensprofil ein oder bringe ein bestehendes in Ordnung.'
        => 'Ihr Google-Unternehmensprofil wird eingerichtet oder ein bestehendes in Ordnung gebracht.',
    'Ich schätze den Aufwand und lege los, wenn Sie zustimmen.'
        => 'Den Aufwand schätze ich vorab, und die Arbeit beginnt, sobald Sie zustimmen.',

    // Category FAQ
    'Ich sage Ihnen vorher genau, was gebraucht wird, und helfe beim Ordnen.'
        => 'Was gebraucht wird, sage ich Ihnen vorher genau, und beim Ordnen helfe ich.',
    'Ich beseitige, was Sie nachweislich bremst, und zeige, was es bewirkt.'
        => 'Beseitigt wird, was Sie nachweislich bremst, und Sie sehen, was es bewirkt.',
    'Ich setze technisch um.'
        => 'Umgesetzt wird die technische Seite.',
    'Ich richte ein.'
        => 'Die Einrichtung übernehme ich.',
    'Ich übertrage die Postfächer und stelle erst um, wenn alles angekommen ist.'
        => 'Die Postfächer werden übertragen, und umgestellt wird erst, wenn alles angekommen ist.',
    'Ich nenne sie vorher, damit Sie entscheiden können.'
        => 'Sie erfahren sie vorher, damit Sie entscheiden können.',

    // Digitalisierung
    'Ich mache aus einem Ihrer Papierformulare ein Online-Formular.'
        => 'Aus einem Ihrer Papierformulare wird ein Online-Formular.',
    'Ich baue die Online-Version und schicke einen Test-Link.'
        => 'Danach baue ich die Online-Version und schicke einen Test-Link.',
    'Ich verbinde Ihr Kontaktformular und Ihr Postfach mit einem Ticketsystem.'
        => 'Ihr Kontaktformular und Ihr Postfach werden mit einem Ticketsystem verbunden.',
    'Ich richte es ein und verbinde Formular und Postfach.'
        => 'Danach richte ich es ein und verbinde Formular und Postfach.',
    'Ich automatisiere einen wiederkehrenden Ablauf zwischen zwei Programmen, zum Beispiel neue Bestellungen in eine Tabelle oder Anfragen in den Kalender.'
        => 'Ein wiederkehrender Ablauf zwischen zwei Programmen wird automatisiert, zum Beispiel neue Bestellungen in eine Tabelle oder Anfragen in den Kalender.',
    'Ich rechne das vorher durch.'
        => 'Das rechne ich vorher durch.',
    'Ich baue und teste die Automatisierung.'
        => 'Danach baue und teste ich die Automatisierung.',
    'Ich richte ein Rechnungsprogramm für Ihren Betrieb ein, mit Vorlagen, Artikeln und Ihren Stammkunden.'
        => 'Ein Rechnungsprogramm für Ihren Betrieb wird eingerichtet, mit Vorlagen, Artikeln und Ihren Stammkunden.',
    'Ich richte alles ein und weise Sie ein.'
        => 'Danach richte ich alles ein und weise Sie ein.',
    'Ich entwerfe mit Ihnen eine Ordnerstruktur und Regeln für Dateinamen und richte beides in Ihrer Cloud ein.'
        => 'Gemeinsam entwerfen wir eine Ordnerstruktur und Regeln für Dateinamen, und beides wird in Ihrer Cloud eingerichtet.',
    'Ich zeige Ihnen aber, wie es schnell geht.'
        => 'Wie es schnell geht, zeige ich Ihnen aber.',
    'Ich entwerfe die Struktur zur Freigabe.'
        => 'Die Struktur kommt als Entwurf zur Freigabe.',
    'Ich richte sie ein und erkläre sie dem Team.'
        => 'Nach der Freigabe richte ich sie ein und erkläre sie dem Team.',
    'Ich führe Ihre Kundendaten aus Tabellen, Handy und Postfach in einem CRM zusammen und entferne Dubletten.'
        => 'Ihre Kundendaten aus Tabellen, Handy und Postfach werden in einem CRM zusammengeführt, Dubletten entfernt.',
    'Ich achte auf Anbieter mit Vertrag zur Auftragsverarbeitung.'
        => 'Zur Wahl stehen nur Anbieter mit Vertrag zur Auftragsverarbeitung.',
    'Ich übernehme und bereinige die Daten.'
        => 'Danach übernehme und bereinige ich die Daten.',
    'Ich führe einen Passwortmanager für bis zu fünf Personen ein und übernehme die wichtigsten Zugänge.'
        => 'Ein Passwortmanager für bis zu fünf Personen wird eingeführt, die wichtigsten Zugänge werden übernommen.',
    'Ich richte Tresor und Freigaben ein.'
        => 'Danach richte ich Tresor und Freigaben ein.',

    // E-Mail und Domain
    'Ich registriere Ihre Wunschdomain auf Ihren Namen und richte bis zu fünf E-Mail-Postfächer ein.'
        => 'Ihre Wunschdomain wird auf Ihren Namen registriert, dazu kommen bis zu fünf eingerichtete E-Mail-Postfächer.',
    'Ich empfehle gern einen mit Serverstandort in Deutschland.'
        => 'Empfehlenswert ist einer mit Serverstandort in Deutschland.',
    'Ich richte auf Wunsch eine Weiterleitung ein.'
        => 'Auf Wunsch richte ich eine Weiterleitung ein.',
    'Ich richte es ein.'
        => 'Die Einrichtung übernehme ich.',
    'Ich richte Postfächer und Geräte ein.'
        => 'Danach richte ich Postfächer und Geräte ein.',
    'Ich richte Microsoft 365 für bis zu fünf Personen ein, verbunden mit Ihrer Domain.'
        => 'Microsoft 365 wird für bis zu fünf Personen eingerichtet, verbunden mit Ihrer Domain.',
    'Ich berate Sie vorher.'
        => 'Dazu berate ich Sie vorher.',
    'Ich richte alles ein und dokumentiere es.'
        => 'Danach richte ich alles ein und dokumentiere es.',
    'Ich richte Google Workspace für bis zu fünf Personen unter Ihrer Domain ein.'
        => 'Google Workspace wird für bis zu fünf Personen unter Ihrer Domain eingerichtet.',
    'Ich richte SPF, DKIM und DMARC für Ihre Domain ein.'
        => 'SPF, DKIM und DMARC werden für Ihre Domain eingerichtet.',
    'Ich beginne mit einer beobachtenden Einstellung und verschärfe erst, wenn alle echten Absender erfasst sind.'
        => 'Zuerst läuft eine beobachtende Einstellung. Verschärft wird erst, wenn alle legitimen Absender erfasst sind.',
    'Ich richte die Einträge ein.'
        => 'Danach richte ich die Einträge ein.',
    'Ich übertrage bis zu fünf Postfächer mit allen E-Mails und Ordnern zu Ihrem neuen Anbieter.'
        => 'Bis zu fünf Postfächer werden mit allen E-Mails und Ordnern zu Ihrem neuen Anbieter übertragen.',
    'Ich prüfe das vorher.'
        => 'Das prüfe ich vorher.',
    'Ich kopiere die Postfächer.'
        => 'Danach kopiere ich die Postfächer.',
    'Ich gestalte eine einheitliche E-Mail-Signatur mit Logo und den Pflichtangaben für Geschäftsbriefe.'
        => 'Gestaltet wird eine einheitliche E-Mail-Signatur mit Logo und den Pflichtangaben für Geschäftsbriefe.',
    'Ich teste in den gängigen Programmen auf Computer und Handy.'
        => 'Getestet wird in den gängigen Programmen auf Computer und Handy.',
    'Ich gestalte einen Entwurf zur Freigabe.'
        => 'Sie erhalten einen Entwurf zur Freigabe.',
    'Ich richte die Signaturen ein.'
        => 'Danach richte ich die Signaturen ein.',
    'Ich übertrage Ihre Domain zu einem neuen Anbieter und nehme alle DNS-Einträge mit.'
        => 'Ihre Domain wird zu einem neuen Anbieter übertragen, alle DNS-Einträge ziehen mit.',
    'Ich lege alle Einträge vorher beim neuen Anbieter an.'
        => 'Alle Einträge werden vorher beim neuen Anbieter angelegt.',
    'Ich sage Ihnen, wann.'
        => 'Den Zeitpunkt nenne ich Ihnen.',
    'Ich bereite den neuen Anbieter vor und starte den Umzug.'
        => 'Danach bereite ich den neuen Anbieter vor und starte den Umzug.',

    // Recht und Datenschutz
    'Ich binde Ihr Impressum und Ihre Datenschutzerklärung als eigene Seiten ein, verlinkt von jeder Seite.'
        => 'Ihr Impressum und Ihre Datenschutzerklärung werden als eigene Seiten eingebunden, verlinkt von jeder Seite.',
    'Ich bin kein Anwalt.'
        => 'Eine Rechtsberatung darf ich nicht leisten.',
    'Ich weise Sie darauf hin, welche Dienste Ihre Seite nutzt.'
        => 'Sie erfahren, welche Dienste Ihre Seite nutzt.',
    'Ich sorge für die technische Seite.'
        => 'Um die technische Seite kümmere ich mich.',
    'Ich schicke Ihnen die Liste der genutzten Dienste.'
        => 'Sie bekommen die Liste der genutzten Dienste.',
    'Ich binde sie ein.'
        => 'Danach binde ich sie ein.',
    'Ich richte ein Cookie-Banner ein, das externe Dienste erst nach Zustimmung lädt.'
        => 'Eingerichtet wird ein Cookie-Banner, das externe Dienste erst nach Zustimmung lädt.',
    'Ich prüfe Ihre Seite auf externe Dienste.'
        => 'Ihre Seite wird auf externe Dienste geprüft.',
    'Ich richte das Banner ein.'
        => 'Danach richte ich das Banner ein.',
    'Ich prüfe bis zu fünf Seiten Ihrer Website nach WCAG 2.1 AA, automatisiert und von Hand.'
        => 'Bis zu fünf Seiten Ihrer Website werden nach WCAG 2.1 AA geprüft, automatisiert und von Hand.',
    'Ich prüfe automatisiert und von Hand.'
        => 'Geprüft wird automatisiert und von Hand.',
    'Ich behebe die wichtigsten Barrieren Ihrer Website, etwa schwache Kontraste, fehlende Alternativtexte und nicht bedienbare Formulare.'
        => 'Die wichtigsten Barrieren Ihrer Website werden behoben, etwa schwache Kontraste, fehlende Alternativtexte und nicht bedienbare Formulare.',
    'Ich behebe die Mängel.'
        => 'Danach behebe ich die Mängel.',
    'Ich prüfe nach und dokumentiere das Ergebnis.'
        => 'Zum Schluss prüfe ich nach und dokumentiere das Ergebnis.',
    'Ich lade die Schriften Ihrer Website auf Ihren eigenen Server, damit beim Seitenaufruf keine Daten an Google gehen.'
        => 'Die Schriften Ihrer Website kommen auf Ihren eigenen Server, damit beim Seitenaufruf keine Daten an Google gehen.',
    'Ich prüfe mit den Entwicklerwerkzeugen des Browsers, dass keine Anfrage mehr an Google geht.'
        => 'Mit den Entwicklerwerkzeugen des Browsers wird geprüft, dass keine Anfrage mehr an Google geht.',
    'Ich stelle die Schriften um.'
        => 'Danach stelle ich die Schriften um.',
    'Ich liste alle Dienste auf, mit denen Ihre Website Verbindung aufnimmt, etwa Schriften, Karten, Videos oder Statistik.'
        => 'Sie erhalten eine Liste aller Dienste, mit denen Ihre Website Verbindung aufnimmt, etwa Schriften, Karten, Videos oder Statistik.',
    'Ich analysiere die Verbindungen.'
        => 'Danach analysiere ich die Verbindungen.',
    'Ich erstelle aus Ihrem Prüfbericht einen Entwurf der Erklärung zur Barrierefreiheit und binde ihn als eigene Seite ein.'
        => 'Aus Ihrem Prüfbericht entsteht ein Entwurf der Erklärung zur Barrierefreiheit, eingebunden als eigene Seite.',
    'Ich erstelle einen Entwurf aus dem Prüfbericht.'
        => 'Erstellt wird ein Entwurf aus dem Prüfbericht.',
    'Ich erstelle den Entwurf zur Freigabe.'
        => 'Daraus erstelle ich den Entwurf zur Freigabe.',

    // Schulung
    'Ich zeige Ihnen, wie Sie Änderungen rückgängig machen.'
        => 'Sie lernen, wie Sie Änderungen rückgängig machen.',
    'Ich sichere die Website und bereite Übungen vor.'
        => 'Vorher sichere ich die Website und bereite Übungen vor.',
    'Ich bereite passende Übungen vor.'
        => 'Dazu bereite ich passende Übungen vor.',
    'Ich passe die Beispiele an Ihre Branche an.'
        => 'Die Beispiele passe ich an Ihre Branche an.',
    'Ich zeige Ihnen, wie Sie Ihr Google-Unternehmensprofil selbst aktuell halten.'
        => 'In der Einweisung lernen Sie, wie Sie Ihr Google-Unternehmensprofil selbst aktuell halten.',
    'Ich sehe mir Ihr Profil vorab an.'
        => 'Vorab sehe ich mir Ihr Profil an.',
    'Ich helfe Ihnen, die passende Plattform zu wählen und einen einfachen Themenplan aufzustellen.'
        => 'Gemeinsam wählen wir die passende Plattform und stellen einen einfachen Themenplan auf.',
    'Ich sehe mir Ihren Betrieb und Ihre Mitbewerber an.'
        => 'Vorab sehe ich mir Ihren Betrieb und Ihre Mitbewerber an.',
    'Ich bereite passende Regeln vor.'
        => 'Dazu bereite ich passende Regeln vor.',
    'Ich lege die Kanäle an.'
        => 'Danach lege ich die Kanäle an.',

    // SEO und Sichtbarkeit
    'Ich recherchiere und ordne die Begriffe zu.'
        => 'Danach recherchiere ich die Begriffe und ordne sie zu.',
    'Ich lege Ihren Betrieb in bis zu zehn wichtigen Verzeichnissen an oder korrigiere bestehende Einträge.'
        => 'Ihr Betrieb wird in bis zu zehn wichtigen Verzeichnissen eingetragen, bestehende Einträge werden korrigiert.',
    'Ich lege die Einträge an oder korrigiere sie.'
        => 'Danach lege ich die Einträge an oder korrigiere sie.',
    'Ich prüfe, ob KI-Assistenten Ihre Website lesen und verstehen können, und behebe die wichtigsten Hürden.'
        => 'Geprüft wird, ob KI-Assistenten Ihre Website lesen und verstehen können. Die wichtigsten Hürden werden behoben.',
    'Ich prüfe Ihre Website und frage typische Kundenfragen bei KI-Assistenten ab.'
        => 'Zuerst prüfe ich Ihre Website und frage typische Kundenfragen bei KI-Assistenten ab.',
    'Ich setze die Maßnahmen um.'
        => 'Danach setze ich die Maßnahmen um.',
    'Ich behebe die technischen Fehler, die Google am Lesen Ihrer Website hindern.'
        => 'Behoben werden die technischen Fehler, die Google am Lesen Ihrer Website hindern.',
    'Ich prüfe Ihre Website mit einem Crawler und der Search Console.'
        => 'Zuerst prüfe ich Ihre Website mit einem Crawler und der Search Console.',
    'Ich behebe die gefundenen Fehler.'
        => 'Danach behebe ich die gefundenen Fehler.',
    'Ich zeichne Ihren Betrieb, Ihre Leistungen und häufige Fragen mit strukturierten Daten aus.'
        => 'Ihr Betrieb, Ihre Leistungen und häufige Fragen werden mit strukturierten Daten ausgezeichnet.',
    'Ich prüfe, welche Auszeichnungen zu Ihrer Seite passen.'
        => 'Zuerst prüfe ich, welche Auszeichnungen zu Ihrer Seite passen.',
    'Ich baue sie ein.'
        => 'Danach baue ich sie ein.',
    'Ich mache Ihre Website messbar schneller, vor allem auf dem Handy.'
        => 'Ihre Website wird messbar schneller, vor allem auf dem Handy.',
    'Ich nenne nach der ersten Messung eine realistische Erwartung.'
        => 'Eine realistische Erwartung nenne ich nach der ersten Messung.',
    'Ich messe den Ist-Zustand.'
        => 'Zuerst messe ich den Ist-Zustand.',
    'Ich optimiere mit Sicherung vor jedem Schritt.'
        => 'Danach optimiere ich, mit Sicherung vor jedem Schritt.',
    'Ich richte die Google Search Console für Ihre Website ein und reiche die Sitemap ein.'
        => 'Die Google Search Console wird für Ihre Website eingerichtet, die Sitemap eingereicht.',
    'Ich richte ihn auf Ihr Google-Konto ein.'
        => 'Eingerichtet wird er auf Ihr Google-Konto.',
    'Ich richte die Search Console ein.'
        => 'Danach richte ich die Search Console ein.',

    // Wartung und Betrieb
    'Ich bringe Ihre WordPress-Seite einmalig auf den aktuellen Stand.'
        => 'Ihre WordPress-Seite wird einmalig auf den aktuellen Stand gebracht.',
    'Ich nenne sie im Bericht und schlage Ersatz vor.'
        => 'Im Bericht stehen sie mit einem Vorschlag für Ersatz.',
    'Ich sichere und aktualisiere.'
        => 'Danach sichere und aktualisiere ich die Seite.',
    'Ich stelle den gesicherten Stand wieder her und melde mich bei Ihnen.'
        => 'Der gesicherte Stand wird wiederhergestellt, und Sie bekommen Bescheid.',
    'Ich warte einmal pro Monat.'
        => 'Danach warte ich die Website einmal pro Monat.',
    'Ich richte die Überwachung ein und warte monatlich.'
        => 'Danach richte ich die Überwachung ein und warte monatlich.',
    'Ich richte automatische Sicherungen Ihrer Website an einem zweiten Ort ein.'
        => 'Automatische Sicherungen Ihrer Website werden an einem zweiten Ort eingerichtet.',
    'Ich richte die Sicherung ein.'
        => 'Danach richte ich die Sicherung ein.',
    'Ich spiele eine Sicherung testweise zurück und dokumentiere das.'
        => 'Zum Schluss spiele ich eine Sicherung testweise zurück und dokumentiere das.',
    'Ich ziehe Ihre Website zu einem neuen Hoster um und teste sie dort, bevor die Domain umgestellt wird.'
        => 'Ihre Website zieht zu einem neuen Hoster um und wird dort getestet, bevor die Domain umgestellt wird.',
    'Ich achte darauf, dass E-Mails weiter ankommen.'
        => 'Dass E-Mails weiter ankommen, stelle ich sicher.',
    'Ich empfehle zwei bis drei passende Anbieter.'
        => 'Sie bekommen zwei bis drei passende Anbieter empfohlen.',
    'Ich sage Ihnen, wann es so weit ist.'
        => 'Den Zeitpunkt nenne ich Ihnen.',
    'Ich ziehe um und teste.'
        => 'Danach ziehe ich um und teste.',
    'Ich entferne Schadcode von Ihrer Website, schließe die Lücke und erneuere alle Zugänge.'
        => 'Schadcode wird von Ihrer Website entfernt, die Lücke geschlossen und alle Zugänge erneuert.',
    'Ich sichere den Ist-Zustand und bereinige.'
        => 'Danach sichere ich den Ist-Zustand und bereinige die Website.',
    'Ich stelle Ihre Website vollständig auf HTTPS um.'
        => 'Ihre Website wird vollständig auf HTTPS umgestellt.',
    'Ich nutze kostenlose Zertifikate, wenn Ihr Hoster sie anbietet.'
        => 'Bietet Ihr Hoster kostenlose Zertifikate an, nutze ich diese.',
    'Ich richte Zertifikat und Weiterleitungen ein.'
        => 'Danach richte ich Zertifikat und Weiterleitungen ein.',
    'Ich prüfe alle Seiten auf Warnungen.'
        => 'Zum Schluss prüfe ich alle Seiten auf Warnungen.',

    // Webauftritt
    'Ich helfe beim Aufbau und schärfe Ihre Texte.'
        => 'Beim Aufbau helfe ich und schärfe Ihre Texte.',
    'Ich baue die Seite und schicke einen Vorschau-Link.'
        => 'Danach baue ich die Seite und schicke einen Vorschau-Link.',
    'Ich baue die Seite und schicke Ihnen einen Vorschau-Link.'
        => 'Danach baue ich die Seite und schicke Ihnen einen Vorschau-Link.',
    'Ich baue die Website und schicke Ihnen einen Vorschau-Link.'
        => 'Danach baue ich die Website und schicke Ihnen einen Vorschau-Link.',
    'Ich analysiere und erstelle das Konzept.'
        => 'Danach analysiere ich und erstelle das Konzept.',
    'Ich richte eine zweite Sprache auf Ihrer bestehenden Website ein, mit Umschalter und eigenen Adressen je Sprache.'
        => 'Ihre bestehende Website bekommt eine zweite Sprache, mit Umschalter und eigenen Adressen je Sprache.',
    'Ich richte alles ein und prüfe die Verknüpfungen.'
        => 'Danach richte ich alles ein und prüfe die Verknüpfungen.',
    'Ich baue ein Kontaktformular in Ihre Website ein, das zuverlässig zustellt und Spam abfängt.'
        => 'Ihre Website bekommt ein Kontaktformular, das zuverlässig zustellt und Spam abfängt.',
    'Ich stelle auf einen sauberen Versand über Ihr Postfach um.'
        => 'Umgestellt wird auf einen sauberen Versand über Ihr Postfach.',
    'Ich setze unsichtbare Prüfungen ein, die Besucher nicht stören.'
        => 'Unsichtbare Prüfungen halten Spam fern, ohne Besucher zu stören.',
    'Ich baue und teste das Formular.'
        => 'Danach baue und teste ich das Formular.',
    'Ich richte ein Buchungstool ein und binde es in Ihre Website ein.'
        => 'Ein Buchungstool wird eingerichtet und in Ihre Website eingebunden.',
    'Ich nenne sie vorher.'
        => 'Sie erfahren sie vorher.',
    'Ich richte Bestätigung und Erinnerung per E-Mail ein.'
        => 'Bestätigung und Erinnerung per E-Mail richte ich ein.',
    'Ich richte das Tool ein und binde es ein.'
        => 'Danach richte ich das Tool ein und binde es ein.',
    'Ich lege eine Referenzseite mit bis zu zwölf Projekten an.'
        => 'Angelegt wird eine Referenzseite mit bis zu zwölf Projekten.',
    'Ich optimiere sie, damit die Seite auch mobil schnell lädt.'
        => 'Die Bilder werden optimiert, damit die Seite auch mobil schnell lädt.',
    'Ich zeige Ihnen, wie ein neues Projekt angelegt wird.'
        => 'Wie ein neues Projekt angelegt wird, zeige ich Ihnen.',
    'Ich lege die Seite an.'
        => 'Danach lege ich die Seite an.',
];
