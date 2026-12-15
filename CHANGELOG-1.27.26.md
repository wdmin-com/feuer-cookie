# Feuer-Cookie 1.27.26 — Stabilität und Sicherheitskorrekturen

- Datenbankmigration nur bei erfolgreicher Tabellen-, Spalten- und Indexprüfung bestätigen.
- Status: Events-INSERT/DELETE-Test, Protokoll von Schemaproblemen und erneuter Reparaturversuch.
- Service-Domain-Zuordnung gegen Substring-Verwechslungen abgesichert.
- Consent-Cookie als HMAC-signierter Datensatz. Alte, unbestätigte Präferenzen erfordern erneute Auswahl.
- Anonyme Seitenabrufe auf veröffentlichte, öffentliche Seiten begrenzt; anonymes Rate-Limiting.
- Googlebot-IP-Verifizierung anhand offizieller, von WP-Cron aktualisierter Google-CIDR-Datei. Ungeprüfte Bot-Namen als User-Agent-Angabe markiert.
- Keine falschen Excerpt/Permalink-Fallbacks für Meta Description und Canonical im lokalen SEO-Audit.
- Search Console: passende Property-Prüfung, schrittweise API-Synchronisierung, gültigen Altbericht beibehalten.
- Aktive Sekunden und Anzahl Engagement-Signale getrennt.
- Automatische Plugin-Updates respektieren lokale WordPress-Auswahl.
- Aktive Einstellungen-CSS-Regeln in `assets/css/consent-v2.css` ausgelagert.

Hinweis: Direkte PHP-Bot-Zähler bleiben bei Full-Page-Caching unvollständig. Unkontrollierte externe Inhalte benötigen einen eigenen Consent-Integrationstest.
