# Feuer-Cookie 1.27.29 — Weltkarte und Länderfilter

## Neue Funktionen
- Adminseite **Feuer-Cookie → Weltkarte**: lokale SVG-Weltkarte mit abgestufter Länderfarbe nach Zahl der einwilligungsbasierten Sitzungen.
- Zeiträume 7, 30 und 90 Tage, Tooltip mit Sitzungen und Seitenaufrufen.
- Auswahl per Maus oder Tastatur, gezoomte Kartenansicht auf Mobilgeräten.
- Landklick: **Besucher**, mit ISO-2-Länderfilter und Zeitraum; einzelne Ereignisse bleiben exportierbar (CSV/JSON).
- Länderübersicht und Detailbericht mit Sitzungen, Seitenaufrufen, Link-Klicks, Aktivzeit-Stichprobe, Verkehrsquellen und meistbesuchten Seiten.
- `country_code` / `country_name` werden nach Statistik-Einwilligung in Page-View-, Engagement-, Link- und Heartbeat-Ereignisse geschrieben, sofern lokal verfügbare GeoIP-Information vorhanden ist.
- GeoIP aus `GEOIP_COUNTRY_CODE`, `REDIRECT_GEOIP_COUNTRY_CODE`, `MM_COUNTRY_CODE`, der optionalen lokalen `geoip_country_code_by_name`-Erweiterung oder dem WordPress-Filter `feuer_cookie_geoip_country_code`.
- Neue MySQL-Indexdefinition `geo_period` für Länderberichte.

## Datenschutz und technische Grenzen
- Kein GeoIP-Drittanbieter und kein externer JavaScript-Dienst; Ländergrenzen sind lokal gebündelt.
- Ohne Einwilligung zur Statistik werden keine detailbezogenen Länderbesuche erfasst.
- **Keine GeoIP-Konfiguration = unbekanntes Land.** Die Karte darf nicht raten: Browser-Sprache ist keine zuverlässige Landeszuordnung.
- Bereits erfasste Ereignisse ohne Land bleiben unverändert. Sessions sind keine eindeutig identifizierten Personen.
- Die Weltkarte ist eine vereinfachte Darstellung mit 176 Landesflächen. Kleine Inseln sind teilweise nicht abgebildet, bleiben aber in der Ländertabelle erfasst.

## Herkunft der Kartendaten
Die vereinfachten Ländergrenzen basieren auf **Natural Earth**, Admin 0 Countries 1:110m, Public Domain.
Original: https://www.naturalearthdata.com/downloads/110m-cultural-vectors/110m-admin-0-countries/

## Installation
1. Sicherung von Plugin und MySQL anlegen.
2. ZIP als Update installieren.
3. Bei **Feuer-Cookie → Status** das Datenbankschema prüfen.
4. Unter **Feuer-Cookie → Weltkarte** die Länderdaten kontrollieren.
5. Falls alle Länder als unbekannt erscheinen: eine lokale/serverseitige GeoIP-Lösung konfigurieren und in einem neuen, consentierten Testbesuch prüfen.
