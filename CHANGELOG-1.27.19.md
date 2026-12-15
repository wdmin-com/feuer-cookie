# Feuer-Cookie 1.27.19 — Reparaturstand (lokal, nicht auf der Website getestet)

- Fehlende SEO-Audit-Klasse eingebunden und initialisiert. Fehlenden Optionsschlüssel `seo_audit_key` ergänzt.
- Fehlende interne Eigenschaft `request_logged` deklariert.
- Seitenaufrufe werden jetzt im Browser über `admin-ajax.php` gemeldet (POST, same-origin/custom header), nicht mehr über `template_redirect`. Damit ist die Erfassung unabhängig vom WordPress-Seiten-Cache.
- Der Tracking-Endpunkt validiert die gespeicherte Einwilligung serverseitig, inklusive expliziter Freigabe des Vendors „Feuer-Cookie Statistik“. Ohne Freigabe keine Statistik-Cookies und keine Events.
- Fehlgeschlagene Datenbank-Inserts werden als Admin-Diagnosewert gespeichert.
- Erster Consent-Dialog auf zwei einfache Entscheidungen und einen separaten Dialogschritt für Detail-Einstellungen reduziert.
- Doppelte Frontend-Initialisierungen durch Theme-Makros verhindert.

## Nach Installation prüfen
1. Vor Update vollständiges Backup, alte Version sichern. Plugin-Version in WordPress kontrollieren.
2. Seiten-Cache/CDN/JS-Optimierung leeren. Nicht eingeloggt in privatem Browserfenster testen.
3. Nur notwendige wählen: 0 PageViews, kein Statistik-Session-Cookie.
4. Alle akzeptieren wählen: Seite neu laden, `admin-ajax.php` POST `feuer_cookie_page_view` prüfen, Antwort `recorded:true`. Statistik unter Feuer-Cookie → Statistik sollte wachsen.
5. Unter SEO-Audit Scan starten: keine PHP-Warnungen/Fatals.
6. Einzelne Dienste in „Individuell einstellen“ wählen, Speicherung und erneutes Öffnen über Cookie-Symbol testen.

**Grenzen:** Nur statisch geprüft, nicht auf dem Produktivserver oder mit einem echten WordPress-Stack integriert getestet. Die Statistik bleibt absichtlich auf Besucher mit ausdrücklichem Statistik-Opt-in beschränkt.

- Consent-Nonce wird nach Ablauf bei einer gescheiterten Anfrage einmalig aus einer uncached AJAX-Antwort erneuert; Fehlversuche verursachen keine Reload-Schleife mehr.
- Personenbezogene Consent-Records werden nicht mehr in potenziell gecachtes JavaScript eingebettet.
- GTM-Defaults stehen im cachebaren HTML immer auf `denied`; Freigaben werden aus einer serverseitig geprüften AJAX-Antwort aktualisiert.
- Die konfigurierte Deckkraft des Overlays wird wieder beachtet.

- Widerruf oder Löschen der Einwilligung entfernt auch das separate lokale Statistik-Session-Cookie.

- Fehlende `page_engagement`-Erfassung ergänzt (sichtbare Aktivitätszeit, ab 2 Sekunden, nur nach Statistik-Opt-in; sendet beim Verstecken/Verlassen der Seite).
- Realtime-Besucher zählt nur PageViews, nicht Klicks im Cookie-Banner.
- CIDR-Sperrlisten-Präfixe werden vor IP-Vergleich auf gültige Bitlängen geprüft.
