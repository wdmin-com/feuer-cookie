# Feuer-Cookie 1.27.21 — Cache, Datenqualität und Zuverlässigkeit

- Consent-Banner und Einstellungen werden als neutrale, initial ausgeblendete HTML-Oberfläche für alle öffentlichen Besucher ausgegeben. Ein neuer, nicht gecachter AJAX-Status liefert die tatsächlichen Präferenzen und aktiviert nur die richtige Oberfläche. Der HTML-Cache gibt keine persönlichen Auswahlwerte mehr aus.
- Der Rückruf-Button ist nach vorhandener Zustimmung immer vorhanden, auch wenn das HTML ohne Zustimmung gecacht wurde; Änderungen werden aus der live geprüften Auswahl geladen.
- Statistik wird nach der ungecachten Zustimmungskontrolle gestartet. Kein optionales Tracking während des Status-Requests.
- Datenquelle für die Herkunftsauswertung korrigiert (`referrer_path` statt leerem `referrer_url`), inklusive Legacy-Fallback.
- Aktive Zeit bei langen Besuchen in 45-Sekunden-Intervallen gespeichert; Timer bleibt nach jeder Meldung aktiv.
- SQL-Indizes und Datumsbereichs-Abfragen für tägliche Besucherzählung optimiert; Index nach Plugin-Update über dbDelta ergänzt.
- Aufräum-Cron wird bei fehlendem Zeitplan wieder eingetragen.
- Status-Diagnose ergänzt um Datenabdeckungswerte aus den letzten 7 Tagen.
- Datenschutzhinweis zur Speicherdauer verwendet die tatsächliche Einstellung statt eines hartcodierten Werts.

**Grenzen:** WP-/CDN-Full-Page-Caches können eingebettete Fremdskripte vor Zustimmung wiedergeben. Das ungecachete Banner behebt nicht automatisch diese separate technische Herausforderung. Externe Dienste im Browser-Netzwerkmonitor testen. Plugin vor Produktivbetrieb auf Testumgebung integrieren.
- Banner-Markup, JS und Consent-Mode-Default bleiben bei anonymen, eingeloggten und Bot-Seitenaufrufen identisch; die ungecachete Statusantwort unterdrückt die UI bei Admin-Bypass und Bots.
- Status zeigt einen ausdrücklichen Hinweis zu serverseitigen Drittanbieter-Filtern bei Full-Page-Cache und CDN.
