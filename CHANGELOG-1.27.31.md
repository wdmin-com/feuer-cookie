# Feuer-Cookie 1.27.31

## Besucher & Sitzungsverlauf

- Neuer Sitzungsbrowser: Land, IP (konfigurierbar), Gerät, Browser, OS, Quelle, aktive Zeit, Klicks, Seiten und Verlauf.
- Filter nach Zeitraum und Land; Detailansicht mit Sitzungsereignissen.
- Live Traffic zeigt technische Besucherprofile und Link zur Detailansicht.
- Statistik-IP-Modus: keine / gekürzte / vollständige IP. Vollständige IP nur mit Betreiberbestätigung und informierter Einwilligung.
- Statistik-IP-Adressen werden bei funktionierendem WP-Cron nach sieben Tagen aus den Ereignissen entfernt.
- Wechsel des IP-Modus führt zu einer neuen Einwilligungsrevision; bei Upgrade aus älteren Versionen wird die bestehende Einwilligung wegen der Änderung der Verarbeitung erneut eingeholt.
- Keine Erstellung von Personenprofilen oder Klickverläufen für Besucher ohne Statistik-Einwilligung.

## Voraussetzungen

- PHP 8.3+.
- WordPress 7.1.5+ (wie vom Betreiber angefordert).

## Nicht geändert

- Bestehende Funktionen für Sitemap, Search Console, SEO-Audit, Weltkarte, Cookie-Banner und aggregierte Robots/Browser-Anfragen.
