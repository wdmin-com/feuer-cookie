=== Feuer-Cookie ===
Contributors: walterfaerber
Author: Walter Färber
Author URI: https://wdmin.com
Tags: cookie, consent, dsgvo, statistik, datenschutz
Requires at least: 7.1.5
Tested up to: 7.1.5
Requires PHP: 8.3
Stable tag: 2.0.8
License: Proprietär, siehe LICENSE.md

Cookie-Einwilligung, Blockierung externer Inhalte und datenschutzfreundliche Statistik für deutschsprachige WordPress-Websites.

== Description ==

Feuer-Cookie verwaltet Cookie-Einwilligungen im Opt-in-Modell, blockiert externe Dienste bis zur Freigabe und bietet eine eigene Statistik ohne Drittanbieter.

Neu in 2.0:

* Wochen- oder Monatsbericht per E-Mail
* Zeiträume nach Tag, Woche und Monat mit Vergleich zur Vorperiode oder zum Vorjahr
* Neue Statistik-Ansicht mit Diagramm, Kennzahlen und Consent-Trichter
* Google-Search-Console-Daten in Statistik und Bericht
* Indexierung: IndexNow, Prüfung von Sitemap und robots.txt, noindex- und 404-Listen
* Consent-ID und Consent-Nachweis mit Suche und CSV-Export
* Cookie-Scanner
* Erneute Einwilligung nach Ablauf der Gültigkeit (empfohlen 12 Monate)
* Verdichtung alter Daten, Zwischenspeicher und Dateiprüfung
* Kompatibilität mit Cache-Plugins und Cloudflare

Entwickler: Walter Färber · https://wdmin.com

== Installation ==

1. ZIP-Datei unter Plugins → Installieren → Plugin hochladen auswählen.
2. Plugin aktivieren.
3. Unter Feuer-Cookie → Einstellungen Banner, Dienste und Datenschutzlinks einrichten.

== Changelog ==

= 2.0.8 =
* Datenschutz-Link für Feuer-Kontaktform (ab 3.10.1) über den Filter feuer_cookie_privacy_url. Neue Update-Quelle; Adressen erscheinen nicht mehr in der Verwaltung.

= 2.0.7 =
* Einwilligung zur Datenverarbeitung aus dem Kontaktformular (Feuer-Kontaktform) steht im Consent-Nachweis, suchbar über die Anfrage-Nr.
* Abstimmung mit Feuer-Einsatzberichte: Reiter „Einsatzberichte“ (Karten, Namen der Einsatzkräfte), keine doppelte Beschreibung auf Berichtsseiten, SEO-Audit, Diagnose und Cookie-Scanner kennen die Berichte.
* Unbekannte Adressen aus dem Quelltext von Plugins und Theme erscheinen nur noch im Banner, wenn sie im Inhalt stehen oder der Cookie-Scanner sie sieht.

= 2.0.6 =
* Cookie-Banner zeigt keine fremden Dienste mehr, die Besucher gar nicht laden (z. B. PayPal aus Verwaltungsseiten anderer Plugins). OpenStreetMap nur noch, wenn Karten verwendet werden.

= 2.0.5 =
* Wählbares Design für die Knöpfe „Alle akzeptieren“, „Nur notwendige“ und „Einstellungen“ (sechs Designs), dazu Form und Schrift der Knöpfe, mit Vorschau in der Verwaltung.

= 2.0.4 =
* Banner als Karte mit Abstand zu den Rändern, neue Einstellung „Anzeige Banner“ (Seite abdecken oder unten andocken), sauberer Pfeil bei „Dienste anzeigen“, kein Entwickler-Hinweis mehr für Besucher, Schnittstellen für Feuer-Kontaktformular und Feuer-Einsatzberichte wieder vorhanden.

= 2.0.3 =
* Einstellungen mit drei Reitern in der oberen Leiste, schlichter Einstellungsdialog im Banner, Dokumentation ohne Serverpfade.

= 2.0.2 =
* Aufgeräumte Verwaltung: sieben Bereiche im Menü mit Reitern, einheitliche Größen für Felder, Auswahllisten, Knöpfe, Tabellen und Karten. Alte Adressen funktionieren weiter.

= 2.0.1 =
* Schlichter Cookie-Banner als Leiste am unteren Rand (neuer Standard): kurzer Text, zwei gleichwertige Knöpfe, „Einstellungen“ als Link. Keine erneute Einwilligung nötig.

= 2.0.0 =
* E-Mail-Bericht (wöchentlich oder monatlich) an frei wählbare Empfänger.
* Zeiträume: Tag, Woche, Monat, frei wählbar; Vergleich mit Vorperiode oder Vorjahr.
* Neue Statistik-Ansicht mit Kennzahlen, Verlaufsdiagramm, Trichter, Ranglisten und CSV-Export.
* Weltkarten-Schaltfläche mit Symbol; Consent-Protokoll beachtet den IP-Modus.
* Search-Console-Suchanfragen in Statistik und Bericht.
* Seite „Indexierung“: IndexNow, Prüfungen, noindex-Liste, 404-Liste.
* „Was ist neu“-Karte nach Updates und Seite „Änderungen“.
* Erneute Einwilligung nach Ablauf der eingestellten Gültigkeit.
* Consent-ID für Besucher, Seite „Consent-Nachweis“ mit Suche und Export.
* Cookie-Scanner mit Zuordnung bekannter Cookies und Anlegen neuer Dienste.
* Tägliche Verdichtung zu Tagessummen (25 Monate).
* Zwischenspeicher für Berichte, wöchentliche Dateiprüfung.
* Neue Funktionen als Module in includes/modules/.
* Cache- und CDN-Kompatibilität (WP Rocket, LiteSpeed, W3 Total Cache, WP Super Cache, WP Fastest Cache, Cloudflare).
* Vollständige Liste: CHANGELOG.md.

= 1.27.32 =
* Datenbank-Migration für Tabellen mit Bindestrich, korrekter anonymer Zähler, öffentlicher Seitenpfad im Consent-Protokoll.
* Neuer schwebender Button, ein gemeinsamer Einstellungsdialog, Consent-Trichter, Absprungrate, Scrolltiefe.
* Entwickler-Angaben Walter Färber · wdmin.com, durchgehend ä, ö, ü und ß.

= 1.27.31 und älter =
* Siehe CHANGELOG-1.27.xx.md und HISTORIE.md.
