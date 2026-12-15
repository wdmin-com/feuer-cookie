# Feuer-Cookie 1.27.23

- Mindestversionen: WordPress 7.1.5, PHP 8.3.
- Neues anonymes Tagesaggregat für Browser-Seitenabrufe, ohne Session-Cookie, IP-Speicherung, Query-Parameter oder Nutzerkennung.
- Separate Robot-Zählung mit User-Agent-Klassifizierung und Seiten-Aufschlüsselung für Requests, die WordPress erreichen.
- Übersicht, Statistik, Besucher und Dashboard-Widget zeigen Gesamt-Aufrufe, Robot-Aufrufe und Opt-in-Sitzungen getrennt.
- Status-Diagnose testet neben DB-Lesezugriff jetzt auch den Datenbank-Schreibzugriff anhand eines sofort wieder gelöschten Testdatensatzes.
- Die bisherige Einwilligungs-basierte Sitzungs- und Engagement-Statistik bleibt erhalten.
- Warnung: Server-/CDN-Full-Page-Caches können Robot-Anfragen ohne WordPress-PHP-Ausführung beantworten; hierzu sind Webserver/CDN-Logs erforderlich.
