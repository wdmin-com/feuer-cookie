# SEO & Suche — Einrichtung

## 1. Installation

1. Sicherung von WordPress-Dateien, Plugin und Datenbank anlegen.
2. ZIP im WordPress-Backend installieren/ersetzen.
3. Seitencache und eventuell CDN-/Objektcache leeren.
4. **Feuer-Cookie → SEO & Suche** öffnen.
5. Anforderungen: PHP 8.3 oder neuer, WordPress 7.1.5 oder neuer (Plugin-Metadaten).

## 2. Automatische XML-Sitemap

WordPress stellt normalerweise `https://IHRE-DOMAIN/wp-sitemap.xml` bereit. Feuer-Cookie verwendet diesen Dienst und erstellt keine konkurrierende Sitemap-Datei.

- Im Reiter **XML Sitemap** kann die Auswahl von Inhaltstypen, Taxonomien und Autoren bei Bedarf eingeschaltet werden.
- Kein eigenständiges Sitemap-Modul aktivieren, wenn Yoast, Rank Math, AIOSEO oder SEOPress diese Aufgabe übernimmt.
- Ausschluss-IDs und noindex-Direktiven prüfen; Einträge sollten nur für tatsächlich indexierbare Inhalte erscheinen.
- Eine physische robots.txt-Datei kann den WordPress-Filter übersteuern.
- Änderungen an Titeln, Texten oder Metadaten nicht künstlich als Aktualisierung der Sitemap datieren.

## 3. Google Search Console verknüpfen

1. In Google Search Console die eigene Domain **ff-lurup.de** verifizieren (DNS-Methode bevorzugt) oder eine URL-Präfix-Eigenschaft verwenden.
2. In der Google Cloud Console ein eigenes Projekt auswählen oder anlegen.
3. Die **Google Search Console API** aktivieren.
4. Unter APIs & Services einen OAuth 2.0 **Web application**-Client erstellen; falls nötig OAuth-Zustimmungsbildschirm konfigurieren. Bei einer App im Testmodus den Google-Account als Testnutzer freigeben.
5. Als **Authorized redirect URI** exakt die im Tab `Google Search Console` angezeigte `admin-post.php?action=feuer_cookie_gsc_callback`-Adresse eintragen.
6. Client ID und Secret im WordPress-Admin hinterlegen. Alternativ im `wp-config.php` die Konstanten `FEUER_COOKIE_GSC_CLIENT_ID` und `FEUER_COOKIE_GSC_CLIENT_SECRET` verwenden.
7. Auf **Mit Google verbinden** klicken, den Lesezugriff bestätigen und die korrekte Search-Console-Eigenschaft auswählen.
8. **Jetzt synchronisieren** drücken. Ab dann kann WP-Cron automatisch zweimal täglich aktualisieren.

Die Berechtigung `https://www.googleapis.com/auth/webmasters.readonly` erlaubt nur das Lesen, nicht das Einreichen/Ändern von Sitemaps. Sitemaps können im Search-Console-Webinterface manuell eingereicht werden.

## 4. SEO-Seitenfelder

Beim Bearbeiten einer veröffentlichten Seite/Beitragsseite (und nur ohne erkanntes anderes SEO-Plugin) stehen Felder für SEO-Titel, Meta-Beschreibung und `noindex` bereit. Leere Felder verändern den Standard der Website nicht. `noindex` nur für Seiten aktivieren, die wirklich nicht bei Google erscheinen sollen.

## 5. Diagnose

**SEO & Suche → Indexierung & Diagnose → Technische Prüfung starten** führt manuelle HTTP-Prüfungen durch. Prüfen Sie insbesondere:

- HTTP 200 für `/wp-sitemap.xml` und `/robots.txt`;
- gültige XML-Struktur und passende `Sitemap:`-Anweisung;
- WordPress-Einstellung „Suchmaschinen davon abhalten, diese Website zu indexieren“;
- tatsächliche Indexierung im Google Search Console Bericht, die vom lokalen HTTP-Test nicht ableitbar ist.

## 6. Datenschutz und Sicherheit

- Der Plugin-Teil fragt keine Besucherinformationen ab, sondern aggregierte Suchdaten der verifizierten Website.
- Google-Refresh-/Access-Tokens und OAuth-Client-Secret werden verschlüsselt gespeichert; bei Wechsel der WordPress-Salts muss die Verbindung ggf. erneuert werden.
- Google-Cloud-Zugangsdaten werden nicht an Dritte weitergegeben.
- Bei Trennung der Verbindung werden Tokens und synchronisierte Berichte entfernt.
- Der letzte vollständige lokale Bericht wird durch neue Synchronisierungen überschrieben.
- Für einen zuverlässigen Cron-Lauf auf Websites mit geringem Traffic empfiehlt sich ein serverseitiger Cron.

## 7. Grenzen

Ein Sitemap, strukturierte Daten und eine Search-Console-Verbindung garantieren keine Google-Rankings. Diese Version führt keine automatische Google-Indexierung, SERP-Manipulation, Link-Käufe oder Content-Spam aus.
