# Feuer-Cookie 1.27.20 — Erweiterter Bericht und kompakter Consent

Datum: 25.11.2026. Auf Grundlage der korrigierten 1.27.19. Plugin-Ordner: `feuer-cookie` (unverändert).

## Einwilligung
- Der erste Bildschirm bleibt absichtlich kompakt: Erklärung, „Nur notwendige“, „Alle akzeptieren“, „Einstellungen“, Datenschutz und Impressum.
- Die optionalen Kategorien (Statistik, Medien, Karten, Marketing) und einzelnen Dienste werden erst im zweiten Schritt angezeigt. Schalter bleiben einzeln steuerbar; „Auswahl speichern“ wird weiter unterstützt.
- Das Formular wurde schmaler, die Darstellung auf kleinen Geräten verbessert und die Texte präzisiert. Keine vorangekreuzten optionalen Dienste.

## Übersicht, Statistik und Analyse
- Dashboard „Übersicht“ ersetzt den vorherigen Kurzbildschirm und entfernt den unerreichbaren Alt-Code hinter `return`.
- Dashboard-KPIs: 30-Tage-Aufrufe, 30-Tage-Sitzungen, Aktivität der letzten 15 Minuten und Anzahl geprüfter SEO-Seiten.
- Neues Untermenü „Analyse“: meistbesuchte Seiten, Herkunftsdomains, Aktivitätszeit/Scrolltiefe nach Seite und priorisierte SEO-Maßnahmen.
- Statistik: zusätzliche Kennzahlen aus Aktivitätsmeldungen; als Stichprobe gekennzeichnet, weil die Auswertung auf die neuesten 4.000 Ereignisse begrenzt ist.
- Frontend übermittelt nach ausdrücklicher Statistik-Einwilligung die maximale Scrolltiefe (0–100 %) mit einer Aktivitätsmeldung; keine Änderung an der Einwilligungspflicht.
- Bericht- und Cronzeitfenster korrigiert: `wp_date()` erhält echte Unix-Zeitstempel, statt doppelt verschobener WordPress-Offset-Timestamps.

## Diagnose
- Die bislang per `return` abgeschnittene Status-Diagnose wurde durch eine nutzbare Systemübersicht ersetzt.
- Tabellen-Status, letzter aufgezeichneter Aufruf, letzte Consent-Aktion, WordPress-Cron-Bereinigung, Sichtbarkeit für Suchmaschinen und letzte Datenbankfehler.
- „Live-Diagnose starten“ prüft als angemeldeter Administrator über AJAX Datenbank-Lesezugriff und die Erreichbarkeit des Endpunkts, ohne fiktive Besuche zu speichern.
- Dieser Admin-Test beweist **nicht**, dass ein anonymer Besucher nach Consent durch Cache/WAF hindurch tatsächlich eine Statistikmeldung senden kann. Das muss im Browser getestet werden.

## SEO-Audit
- Statt nur der letzten 150 Beiträge werden veröffentlichte öffentliche Inhalte in 150er-Batches verarbeitet; Schutzlimit 3.000, mit sichtbarem Hinweis bei Kürzung.
- Ergebnisliste in der Administration blätterbar (50 Zeilen/Seite).
- Auffällige doppelte Titel und Beschreibungen; fehlende Alt-Attribute im gespeicherten Beitragstext; globale Suchmaschinen-Sichtbarkeit. Unicode-freundlichere Wort- und Zeichenlängen.
- Zusätzlicher, **manuell ausgelöster Homepage-Live-Check** für HTTP-Status, HTML-Titel, Meta-Description, Canonical, H1, Robots/Noindex und fehlende Bild-Alt-Attribute.
- Kein behaupteter PageSpeed-, Core-Web-Vitals-, Search-Console- oder vollständiger Crawl-Wert.

## Prüfumfang und Grenzen
- `php -l` für alle PHP-Dateien, `node --check` für beide JavaScript-Dateien, ZIP-Integritätsprüfung und eigenständiger Test des SEO-Scanners mit simulierten WordPress-Objekten.
- Kein kompletter WordPress-Integrationstest, kein Test auf ff-lurup.de und keine browsergestützte visuelle Regression. Vor dem produktiven Einsatz Backup und Testinstallation empfohlen.
- Offen: Consent-HTML bei Full-Page-/CDN-Cache und Blockade fremder Inline-/dynamischer Drittanbieter-Skripte lassen sich nicht abschließend allein am ZIP nachweisen. Hier sind Tests mit dem realen Cache und den aktiven Drittplugins erforderlich.
