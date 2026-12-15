# Feuer-Cookie – Änderungsprotokoll

Entwickler: Walter Färber · [wdmin.com](https://wdmin.com)
Diese Datei wird im Plugin unter **Feuer-Cookie → Änderungen** angezeigt. Ältere Einzelprotokolle liegen als `CHANGELOG-1.27.xx.md` im Plugin-Ordner, die frühe Versionsgeschichte steht in `HISTORIE.md`.

## 2.0.8 – 15.12.2026

Keine Änderung an gespeicherten Einwilligungen; Besucher müssen nicht erneut zustimmen.

- **Gemeinsamer Datenschutz-Link:** Feuer-Kontaktform (ab 3.10.1) kann die „Datenschutz-URL“ aus Feuer-Cookie übernehmen (dort Einstellungen → Datenschutz). Schnittstelle: Filter `feuer_cookie_privacy_url` und Funktion `feuer_cookie_get_privacy_url()`.
- **Consent-Nachweis:** Der Vergleich der Datenschutz-Links nutzt den im Kontaktformular wirksamen Link.
- **Neue Update-Quelle:** Adressen und Pfade erscheinen nicht mehr in Verwaltung und Fehlermeldungen.

## 2.0.7 – 15.12.2026

Abstimmung mit Feuer-Einsatzberichte. Keine Änderung an gespeicherten Einwilligungen; Besucher müssen nicht erneut zustimmen.

- **Neuer Reiter „Einsatzberichte“** unter Einstellungen (nur wenn Feuer-Einsatzberichte aktiv ist):
  - Übersicht, wie beide Plugins zusammenarbeiten (Einwilligung für Karten, Beschreibung der Berichte, Sitemap).
  - Karte im Einsatzbericht: Live-Karte nach Einwilligung, nur gespeichertes Kartenbild oder keine Karte.
  - Kartenbilder in der Übersicht: bei allen Berichten, nur beim neuesten oder keine.
  - Namen der Einsatzkräfte öffentlich zeigen oder nicht.
  - Gespeichert wird direkt in Feuer-Einsatzberichte, beide Plugins zeigen dieselben Werte.
- **Daten in den Berichten:** Auf Berichtsseiten gibt Feuer-Cookie keine zweite Meta-Beschreibung aus, wenn Feuer-Einsatzberichte sie schon schreibt. Das SEO-Audit meldet bei Berichten nicht mehr „Beschreibung fehlt“ oder „Canonical fehlt“. Diagnose und Cookie-Scanner prüfen auch Einsatzberichte. Steuert Feuer-Cookie die Sitemap, sind Einsatzberichte standardmäßig enthalten.
- **Kartendienst „Leaflet / OpenStreetMap“:** Zweck und Beschreibung (Einstellungen → Dienste) nennen die Einsatzkarten und dass ohne Freigabe ein gespeichertes Kartenbild erscheint.
- **Dienstliste im Banner, zweite Sicherung zu 2.0.6:** Unbekannte Adressen, die nur im Quelltext von Plugins oder Theme stehen, erscheinen erst, wenn sie im Inhalt einer Seite stehen oder der Cookie-Scanner sie beim Laden sieht. Der Cookie-Scanner zeigt sie in der neuen Liste „Nur im Quelltext gefunden – nicht im Banner“.

### Abstimmung mit Feuer-Kontaktform

Einwilligung zur Verarbeitung personenbezogener Daten über das Kontaktformular. Keine Änderung am Cookie-Banner und an gespeicherten Einwilligungen; Besucher müssen nicht erneut zustimmen. Feuer-Kontaktform selbst bleibt unverändert.

- **Formular-Einwilligung im Consent-Nachweis:** Setzt ein Absender im Kontaktformular das Häkchen „Ich stimme zu …“ und die Anfrage wird gespeichert, steht unter Einwilligungen → Consent-Nachweis ein Eintrag „Kontaktformular: Datenverarbeitung erlaubt“ mit Zeitpunkt, Anfrage-Nr., Datenschutz-Version, Wortlaut der Einwilligung, Seite und gekürzter IP (nach der Einstellung „Besucher-IP“). Name, E-Mail, Telefon und Nachricht werden nicht übernommen. Der Eintrag ist auch im CSV-Nachweis enthalten.
- **Suche nach Anfrage-Nr.:** Im Feld „Consent-ID oder Anfrage-Nr.“ lässt sich die 8-stellige Anfrage-Nr. eingeben, z. B. für Auskunftsanfragen.
- **Verknüpfung mit der Cookie-Einwilligung:** Hat derselbe Browser vorher im Cookie-Banner entschieden, trägt der Formular-Eintrag dieselbe Consent-ID. Beide Einwilligungen bleiben trotzdem getrennt: „Nur notwendige“ verhindert keine Anfrage, und eine Cookie-Zustimmung ersetzt nicht das Häkchen im Formular.
- **Kein zusätzliches Cookie:** Der Nachweis wird ohne Sitzungs-Cookie gespeichert und gilt auch für Besucher, die im Banner noch nicht entschieden haben.
- **Aufbewahrung** wie bei den Cookie-Einwilligungen (Einstellung „Aufbewahrung Consent- und Sicherheitsereignisse“, Standard 365 Tage).
- **Prüfhinweise im Consent-Nachweis:** Ist der Datenschutz-Schritt im Kontaktformular ausgeschaltet, fehlt dort der Link zur Datenschutzerklärung oder verlinken Formular und Cookie-Banner verschiedene Datenschutzerklärungen, zeigt Feuer-Cookie einen Hinweis.
- Gezählt werden nur Anfragen über das Formular, nicht per E-Mail eingegangene Anfragen.

### Neue Update-Adresse

- **Updates kommen jetzt von einer neuen Adresse auf `wdmin.com`.**
- **Keine Ordner- und Ortsangaben mehr im Update-Teil:** Die Verwaltung nennt als Update-Quelle nur noch `wdmin.com`, ohne Ordnerpfad. Die Update-Suche sendet keine Adresse dieser Website, keinen Plugin-Pfad und keine Cookies an wdmin.com, nur „Feuer-Cookie/<Version>“. Bisher schickte WordPress die Website-Adresse mit.

## 2.0.6 – 14.12.2026

Genauere Liste der Dienste im Cookie-Banner. Keine Änderung an gespeicherten Einwilligungen; Besucher müssen nicht erneut zustimmen.

- **Keine Fehltreffer mehr wie PayPal:** Die Diagnose las bisher alle Dateien der aktiven Plugins und meldete jede gefundene fremde Adresse als Dienst, der dann Besuchern im Banner angezeigt wurde. Dazu gehörten auch Spenden-Knöpfe (z. B. PayPal) auf Einstellungsseiten anderer Plugins, die Besucher nie sehen.
  - Formular-Ziele (`<form action>`) und Weiterleitungen per Klick (`….href = …`) zählen nicht mehr als Dienst: sie laden beim Besuch nichts.
  - Dateien in den Ordnern `admin/`, `languages/`, `tests/` und `docs/` von Plugins und Theme werden nicht mehr geprüft.
  - Echte Einbindungen (Skripte, Bilder, iframes, Schriften, Karten) werden weiter erkannt.
- **Diagnose läuft nach dem Update einmal neu** (im Hintergrund per WP-Cron, etwa eine Minute nach dem ersten Aufruf), damit alte Fehltreffer verschwinden. Manuell: Feuer-Cookie → Diagnose → „Diagnose ausführen“.
- **OpenStreetMap / Leaflet** erscheint nur noch, wenn Karten auf der Website erkannt wurden oder Feuer-Einsatzberichte aktiv ist. Der doppelte Eintrag „Leaflet“ wurde entfernt.

## 2.0.5 – 12.12.2026

Wählbares Aussehen der Knöpfe im Cookie-Banner. Keine Änderung an gespeicherten Einwilligungen; Besucher müssen nicht erneut zustimmen.

- **Drei Knöpfe, drei eigene Designs:** Unter Einstellungen → Banner & Texte lässt sich für „Alle akzeptieren“, „Nur notwendige“ und „Einstellungen“ jeweils ein Design wählen:
  - Rot gefüllt
  - Rote Umrandung, ohne Füllung
  - Hellrot hinterlegt
  - Grau umrandet, weiß
  - Dunkel gefüllt
  - Nur Text (Link)
- **Form der Knöpfe:** eckig (leicht abgerundet), abgerundet oder ganz rund (Pille).
- **Schrift der Knöpfe:** normal oder GROSSBUCHSTABEN, fett (passend zu Knöpfen wie auf ff-lurup.de).
- **Vorschau in der Verwaltung:** Die drei Knöpfe ändern sich sofort beim Auswählen; darunter eine Übersicht aller Designs.
- **Neuer Standard:** „Alle akzeptieren“ rot gefüllt, „Nur notwendige“ rote Umrandung ohne Füllung, „Einstellungen“ grau umrandet als richtiger Knopf statt Textlink. „Alle akzeptieren“ und „Nur notwendige“ sehen damit nicht mehr gleich aus.
- Die Auswahl gilt im Banner und im Einstellungsdialog. Dort übernimmt „Auswahl speichern“ das Design von „Einstellungen“ (als Link gewählt, wird es dort grau umrandet gezeigt).
- Auf dem Smartphone stehen „Nur notwendige“ und „Alle akzeptieren“ nebeneinander, „Einstellungen“ als breiter Knopf darunter. Alle Knöpfe sind 44 px hoch.

## 2.0.4 – 12.12.2026

Banner, Einstellungsdialog und Abstimmung mit den anderen Feuer-Plugins. Keine Änderung an gespeicherten Einwilligungen; Besucher müssen nicht erneut zustimmen.

- **Banner als schwebende Karte:** nicht mehr über die volle Bildschirmbreite, sondern mit Abstand zu den Seiten und zum unteren Rand (16 px am Computer, 10 px auf dem Smartphone), kleine Rundung, höchstens 1200 px breit. Am Computer stehen „Einstellungen“, „Nur notwendige“ und „Alle akzeptieren“ in einer Zeile, der Banner ist dadurch deutlich flacher.
- **Smartphone:** „Nur notwendige“ und „Alle akzeptieren“ nebeneinander, „Einstellungen“ darunter; der Banner ist rund ein Viertel kürzer. Geprüft auf iPhone 13, iPhone SE und Pixel 7: kein seitliches Verrutschen, Knöpfe 44 px hoch.
- **Neue Einstellung „Anzeige Banner“** (Einstellungen → Banner & Texte):
  - *Seite abdecken* (Standard, wie bisher): Hintergrund abgedunkelt, die Seite lässt sich erst nach der Auswahl bedienen und scrollen.
  - *Unten andocken*: kein abgedunkelter Hintergrund, die Seite bleibt bedienbar und scrollbar; unten wird Platz freigehalten, damit der Banner keine Inhalte verdeckt.
- **Pfeil bei „Dienste anzeigen“** im Einstellungsdialog: jetzt ein gezeichneter Pfeil statt eines Schriftzeichens. Er sitzt in jeder Schrift auf der Textlinie und dreht sich beim Aufklappen.
- **Kein Entwickler-Hinweis mehr für Besucher:** Die Zeile „Feuer-Cookie von … · wdmin.com“ wurde aus dem Einstellungsdialog, den älteren Banner-Varianten und der Sperrseite entfernt. Der Standardwert für „Support-URL“ zeigt nicht mehr auf die Entwicklerseite; ein noch gespeicherter alter Standardwert wird ignoriert. In der Verwaltung bleibt die Angabe erhalten.
- **Abstimmung mit Feuer-Kontaktformular, Feuer-Einsatzberichte und Feuer-Mannschaft:**
  - Die Schnittstellen, die diese Plugins erwarten (`feuer_cookie_analytics_consent_allows()`, `feuer_cookie_analytics_analytics_track_event()` und `window.FeuerCookieConsent` mit `allows()` und `onChange()`), gibt es wieder.
  - Kontaktformular: reCAPTCHA bzw. Turnstile wurden bisher nie geladen, auch nicht nach „Alle akzeptieren“, und die zusätzliche Spam-Prüfung entfiel still. Jetzt werden sie nach Zustimmung zu „Externe Medien“ geladen; der Dienst erscheint im Einstellungsdialog. Gesendete Formulare werden mit Statistik-Einwilligung als Ereignis gezählt (ohne Inhalte).
  - Einsatzberichte: Die Karte erhält die Einwilligung jetzt auch direkt im Browser (wichtig bei Seiten-Cache). OpenStreetMap ist im Dialog immer sichtbar, wenn das Plugin aktiv ist.
  - Feuer-Mannschaft lädt keine externen Inhalte und braucht keine Einwilligung.

## 2.0.3 – 12.12.2026

Feinschliff nach 2.0.2. Keine Änderung an gespeicherten Daten; Besucher müssen nicht erneut zustimmen.

- **Einstellungen mit drei statt fünf Reitern:** „Banner & Texte“ (Marke, Pflichtlinks, Banner, Knöpfe), „Dienste“ und „Datenschutz & Betrieb“ (Speicherung, IP-Modus, Blockierung, Journal der Consent-Versionen und Export). Die Reiter stehen jetzt in derselben Leiste oben wie in allen anderen Bereichen; es gibt keine zweite Reiterzeile mehr.
- Alte Adressen `tab=banner` und `tab=export` führen auf den passenden neuen Reiter.
- **Einstellungsdialog im Banner** im selben schlichten Stil wie die Leiste: ohne Kopfzeile in Großbuchstaben, kleine Rundung, flacher Schatten. „Nur notwendige“ und „Alle akzeptieren“ sind rot wie in der Leiste, „Auswahl speichern“ ist ein heller Knopf daneben (auf dem Smartphone darunter).
- **Dokumentation** zeigt keine Serverpfade mehr, sondern eine Liste der Unterlagen im Plugin mit kurzer Beschreibung.
- Hilfetexte zu „Position Banner“ und „Cookie-Icon im Frontend“ an die neuen Reiter angepasst.

## 2.0.2 – 12.12.2026

Aufgeräumte Verwaltung. Keine Änderung am Banner, an den Einstellungen oder an gespeicherten Daten; Besucher müssen nicht erneut zustimmen.

- **Sieben Bereiche im Menü** statt bisher sechzehn Einträgen: Übersicht, Statistik, Einwilligungen, SEO, Wartung, Einstellungen, Hilfe.
- Innerhalb eines Bereichs wechselt eine **Reiterleiste** oben zwischen den zugehörigen Seiten:
  - Statistik: Statistik · Besucher · Live · Weltkarte · Analyse
  - Einwilligungen: Consent-Nachweis · Cookie-Scanner
  - SEO: SEO-Audit · Suchmaschinen · Indexierung
  - Wartung: Berichte & Wartung · Status · Diagnose · IP-Sperrliste
  - Hilfe: Dokumentation · Änderungen
- Alle bisherigen Adressen (`admin.php?page=…`) funktionieren weiter, Lesezeichen bleiben gültig.
- **Einheitliche Größen auf allen Seiten:** Eingabefelder, Auswahllisten und Knöpfe 36 px hoch (auf dem Smartphone 40 px), gleiche Rundung und Schriftgröße; Filterzeilen stehen auf einer Linie.
- **Einheitliche Tabellen:** gleiche Zellenabstände, graue Kopfzeile, abwechselnd hinterlegte Zeilen, Datumsangaben ohne Zeilenumbruch, breite Tabellen scrollen auf dem Smartphone innerhalb ihrer Karte.
- **Einheitliche Karten und Überschriften:** gleicher Rahmen, gleiche Innenabstände, drei Überschriftengrößen; Kennzahlen mit Datum werden kleiner und ohne Umbruch gezeigt.
- Reiter auf den Seiten Einstellungen und Suchmaschinen haben dasselbe Aussehen.
- Einstellungen: Das Formular mit „Einstellungen speichern“ steht jetzt zuerst, die Werkzeuge (Demo-Modus, Einwilligung löschen, Kompatibilität) darunter.
- Überschriften „Status & Diagnose“ → „Status“ und „Feuer-Cookie · SEO & Suchmaschinen“ → „Suchmaschinen“.
- Neue Dateien: `includes/modules/class-feuer-cookie-admin-ui.php`, `assets/css/admin-unified.css`, `assets/js/admin-unified.js`.

## 2.0.1 – 11.12.2026

Neuer, schlichter Cookie-Banner. Besucher müssen nach dem Update nicht erneut zustimmen: Texte der Knöpfe, Kategorien und Dienste sind unverändert.

- **Schlichte Leiste unten** (neue Position, Standard): weiße Leiste über die ganze Breite, kurzer Text, Links zu Datenschutz und Impressum im Text, „Einstellungen“ als Textlink und zwei gleich gestaltete Knöpfe „Nur notwendige“ und „Alle akzeptieren“. Ohne Symbol, Kopfzeile, Verlauf, Unschärfe und abgerundete Karte. Auf dem Smartphone stehen die Knöpfe untereinander über die volle Breite.
- „Einstellungen“ öffnet wie bisher den gemeinsamen Einstellungsdialog.
- Websites mit dem bisherigen Standard „Mittig“ werden einmalig auf die schlichte Leiste umgestellt. Andere, bewusst gewählte Positionen bleiben erhalten und lassen sich unter **Einstellungen → Banner & Button → Position Banner** jederzeit ändern.
- Neue Datei `assets/css/banner-simple.css`.

## 2.0.0 – 11.12.2026

Grundlage: 1.27.32 (Entwicklungsstand). Voraussetzungen: WordPress 7.1.5 oder neuer, PHP 8.3.
Die Einwilligungsrevision bleibt unverändert: Besucher müssen nach dem Update nicht erneut zustimmen. Die neuen Einstellungen liegen in einer eigenen Option (`feuer_cookie_v2_settings`) und lösen keine neue Einwilligung aus.
Beim Update legt das Plugin zwei neue Tabellen an (`rollup` für Tagessummen, `notfound` für 404-Aufrufe). Bestehende Tabellen und Daten bleiben unverändert.

### 1. Statistik per E-Mail

- Neue Seite **Berichte & Wartung**: Wochen- oder Monatsbericht an beliebig viele Empfänger (Standard: Admin-E-Mail), mit Wochentag und Uhrzeit.
- Inhalt: Kennzahlen mit Vergleich zur Vorperiode (Seitenaufrufe, Sitzungen, anonyme Aufrufe, Absprungrate, Zustimmungsquote, Ø aktive Zeit), beliebte Seiten, Herkunftskanäle, UTM-Kampagnen, Einwilligungen, Google-Suchanfragen und 404-Seiten.
- Knöpfe „Testbericht senden“ und Vorschau für Wochen- und Monatsbericht. Ungültige Adressen werden beim Speichern verworfen.
- Der Bericht enthält nur Summen, keine IP-Adressen oder Sitzungskennungen.

### 2. Zeiträume und Vergleich

- Zeitraum-Auswahl: Heute, 7, 30, 90 und 365 Tage, dieser Monat, letzter Monat, dieses Jahr und frei wählbarer Zeitraum.
- Gruppierung nach Tag, Woche (KW) oder Monat, automatisch passend zum Zeitraum.
- Vergleich mit dem vorherigen Zeitraum oder dem Vorjahr; der Vergleich erscheint als gestrichelte Linie im Diagramm und als Veränderung in den Kennzahlen.

### 3. Neue Statistik-Ansicht

- Fünf Kennzahl-Kacheln mit Veränderung in Prozent bzw. Prozentpunkten.
- Verlaufsdiagramm mit umschaltbaren Kennzahlen (Seitenaufrufe, Sitzungen, Absprungrate, Zustimmungsquote, anonyme Aufrufe).
- Consent-Trichter, Seitentabelle, Ranglisten für Herkunft, Kampagnen, Geräte, Browser, Betriebssysteme und Länder.
- UTM-Link-Generator und Datenschutzhinweise direkt auf der Seite. CSV-Export des gewählten Zeitraums.

### 4. Offene Punkte aus 1.27.32

- Schaltfläche „Weltkarte nach Land“ mit Symbol statt fehlendem Bild.
- Das Consent-Protokoll beachtet jetzt den IP-Modus: bei „keine IP“ werden weder IP noch IP-Hash gespeichert.

### 5. Google Search Console im Bericht

- Die vorhandenen Search-Console-Daten (Suchanfragen, Klicks, Position) erscheinen in der Statistik als Panel „Google-Suche“ und im E-Mail-Bericht, inklusive neuer Suchanfragen.

### 6. Indexierung

- Neue Seite **Indexierung**.
- IndexNow: eigener Schlüssel, Schlüsseldatei wird vom Plugin ausgeliefert, neue und geänderte Seiten werden gesammelt an Bing, Yandex, Seznam und Naver gemeldet. Manuelles Senden der zuletzt geänderten Seiten.
- Prüfungen: Sichtbarkeit für Suchmaschinen, Erreichbarkeit der Sitemap, robots.txt (Sitemap eingetragen, keine Komplettsperre), IndexNow-Status.
- Liste der Seiten mit „noindex“ (Yoast SEO, Rank Math, SEOPress).
- Liste der nicht gefundenen Seiten (404) mit Anzahl und letztem Aufruf, ohne IP-Adressen.

### 7. „Was ist neu“

- Nach einem Update erscheint auf den Feuer-Cookie-Seiten, im Dashboard und in der Pluginliste eine Karte mit den wichtigsten Neuerungen. Sie lässt sich schließen und erscheint erst beim nächsten Update wieder.
- Neue Seite **Änderungen** zeigt dieses Änderungsprotokoll.

### 8. Erneute Einwilligung nach 12 Monaten

- Eine Einwilligung gilt so viele Tage wie unter „Gültigkeit der Einwilligung (Tage)“ eingestellt (empfohlen: 365). Danach zeigt der Banner erneut die Auswahl, auch wenn das Cookie im Browser noch existiert.

### 9. Consent-Nachweis

- Besucher sehen im Einstellungsdialog ihre Consent-ID (Format `XXXXX-XXXXX`).
- Neue Seite **Consent-Nachweis**: Suche nach Consent-ID und Zeitraum, Anzeige von Zeitpunkt, Entscheidung, Kategorien und Revision, Export als CSV.

### 10. Cookie-Scanner

- Neue Seite **Cookie-Scanner**: lädt die Startseite und die zuletzt geänderten Seiten im Browser des Administrators und listet Cookies, lokalen Speicher und externe Hosts.
- Bekannte Cookies werden einem Dienst und einer Kategorie zugeordnet (z. B. Google Analytics, Meta Pixel, YouTube, Matomo).
- Unbekannte externe Hosts lassen sich mit einem Klick als blockierter Dienst anlegen.

### 11. Verdichtung alter Daten

- Abgeschlossene Tage werden täglich zu Tagessummen verdichtet (Tabelle `rollup`). Die Statistik liest lange Zeiträume aus den Summen und bleibt auch bei großen Datenmengen schnell.
- Die Tagessummen werden standardmäßig 25 Monate aufbewahrt, damit der Vorjahresvergleich möglich bleibt. Rohdaten werden weiterhin nach der eingestellten Frist gelöscht.

### 12. Zwischenspeicher und Dateiprüfung

- Berichte werden zwischengespeichert (10 Minuten, wenn der heutige Tag enthalten ist, sonst 6 Stunden) und bei neuen Daten automatisch erneuert. Knopf „Zwischenspeicher leeren“.
- Wöchentliche Prüfung der Plugin-Dateien gegen `checksums.json`. Geänderte, fehlende oder zusätzliche PHP- und JS-Dateien werden als Hinweis im Admin angezeigt.

### 13. Aufbau in Modulen

- Alle neuen Funktionen liegen als eigene Module in `includes/modules/` (Optionen, Verdichtung, Zeiträume, Statistik, E-Mail-Bericht, Indexierung, Wartung, Cache, Neuigkeiten, Consent-Nachweis, Cookie-Scanner).
- Die bestehende Hauptklasse wurde bewusst nicht zerlegt: Banner, Blockierung und Consent-Logik laufen unverändert weiter, damit das Update kein Risiko für bestehende Websites bringt. Die Aufteilung folgt schrittweise in späteren Versionen.

### 14. Cache, CDN und Tests

- Seiten mit Consent-Cookie werden nicht aus dem Seiten-Cache ausgeliefert (`DONOTCACHEPAGE`, LiteSpeed, `Cache-Control: private`). Für WP Rocket wird das Consent-Cookie als Ausschluss eingetragen.
- Erkennung von WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache und Cloudflare mit Hinweisen auf der Seite „Berichte & Wartung“.
- Automatischer Test für neue WordPress-Versionen (Entwicklungsordner, nicht im Plugin-Paket).

### Weitere Korrekturen

- Schwebender Button auf Mobilgeräten: Abstand zum Rand jetzt auch bei den Positionen unten rechts und unten links 16 px.
- Kein Fokusrahmen mehr um den Banner beim Laden.
- PHP-Warnung auf der Statusseite bei fehlendem Berichtsdatum behoben.
- Datenbank-Update: Ein fehlgeschlagener Lauf der Vorversion verzögert das Update auf 2.0 nicht mehr um bis zu 5 Minuten.

## 1.27.32 – Entwicklungsstand

Grundlage: Release 1.27.31.

### Korrekturen

- **Datenbank-Migration:** `dbDelta()` erkennt Tabellen mit Bindestrich im Namen (`feu-cookie`) nicht und fügte bei Updates keine neuen Spalten oder Indizes hinzu. Fehlende Spalten und Indizes werden jetzt per `ALTER TABLE ... ADD` ergänzt. `dbDelta()` läuft nur noch für fehlende Tabellen.
- **Anonymer Zähler:** Das Neuladen nach einer Consent-Entscheidung wird nicht mehr doppelt gezählt.
- **Consent-Protokoll:** speichert den öffentlichen Seitenpfad statt `/wp-admin/admin-ajax.php`.
- **Mobile Bedienung:** Ein Wisch, der über „Alle akzeptieren“ endet, löst keine Einwilligung mehr aus.
- **Datenschutztexte** nennen den tatsächlich eingestellten IP-Modus.
- **Live-Traffic:** Heartbeats aktualisieren die bestehende Zeile statt neue Zeilen anzulegen.
- **Herkunft:** „Mit Quelle / Kampagne“ zählt auch Sitzungen mit UTM-Kampagne oder Kanal.
- **Texte:** Singular/Plural korrigiert, durchgehend ä, ö, ü und ß.

### Design

- Schwebender Button: weißer Kreis 44 px mit neuem Keks-Symbol, 16 px Abstand, Beschriftung beim Überfahren.
- Ein gemeinsamer Einstellungsdialog für Banner und schwebenden Button; Escape führt zurück zum Banner.
- Kürzerer Bannertext, kein Fokusrahmen beim Laden.

### Statistik

- Consent-Trichter mit Zustimmungsquote, Bannereinblendungen als anonyme Tagessumme.
- Absprungrate und Ø Scrolltiefe pro Seite.
- Hinweis bei fehlenden Tabellen oder Spalten.

### Entwickler-Angaben

- Walter Färber · wdmin.com im Plugin-Kopf, in der Pluginliste, im Admin, im Banner und im Kopf aller Dateien.

## 1.27.31 und älter

Siehe `CHANGELOG-1.27.31.md` bis `CHANGELOG-1.27.19.md` und `HISTORIE.md` im Plugin-Ordner.
