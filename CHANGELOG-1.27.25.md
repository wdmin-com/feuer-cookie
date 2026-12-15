# Feuer-Cookie 1.27.25 — SEO & Suchmaschinen

## Neu

- Separater Admin-Bereich **SEO & Suche** innerhalb von Feuer-Cookie.
- Steuerung der **nativen WordPress XML Sitemap** über WP-Hooks (keine zusätzliche Sitemap-Datei).
- Wählbare öffentliche Inhaltstypen, Taxonomien, Autorensitemaps und ausgeschlossene Beitrags-IDs (opt-in).
- Echte `lastmod`-Zeitstempel aus dem WordPress-Änderungsdatum, sofern die Sitemap-Steuerung eingeschaltet ist.
- Optionaler `Sitemap:`-Hinweis in der virtuellen `robots.txt`, ohne bestehende Direktiven zu duplizieren.
- HTTP-Prüfung von Sitemap, robots.txt und Startseite auf Anforderung durch Administratoren.
- Optionale Verifizierungs-Metatags für Google und Bing.
- Optionale minimale `Organization`-JSON-LD-Daten auf der Startseite (nur Name, URL und vorhandenes WordPress-Logo).
- SEO-Editor für Titel, Meta-Beschreibung und noindex auf öffentlichen Inhaltsseiten, wenn kein bekanntes SEO-Plugin aktiv ist.
- noindex-Seiten werden mit aktivierten Feuer-Cookie-SEO-Metafeldern aus der nativen Sitemap ausgefiltert.
- Bestehender lokaler SEO-Audit berücksichtigt die neuen SEO-Felder.
- Google Search Console OAuth-Anbindung mit `webmasters.readonly`-Scope und verschlüsselten Tokens.
- Auswahl einer bestätigten Search-Console-Eigenschaft dieser Website.
- Manuelle und WP-Cron-gestützte Synchronisierung: Suchanfragen, Seiten, Geräte, Tagesdaten und Google-Sitemap-Status.
- Übersicht zu potenziellen SEO-Chancen basierend auf echten Impressionen, Positionen und CTR (heuristische Hinweise, keine Rankingprognosen).
- Lokale Speicherung des letzten erfolgreichen Reports; Fehler überschreiben bestehende Daten nicht.

## Absicherung

- Administrationsberechtigungen und WordPress Nonces für sämtliche schreibenden Aktionen.
- OAuth-CSRF-State mit Ablaufzeit, Zugriff nur im Admin-Bereich.
- Verschlüsselung von Client-Secret und OAuth-Tokens mit einem von WordPress-Salts abgeleiteten Schlüssel.
- API-Endpunkte auf HTTPS/Google-Hosts festgelegt, ohne HTTP-Weiterleitungen für Token- oder API-Anfragen.
- Fremde SEO-Plugins (Yoast, Rank Math, All in One SEO, SEOPress) werden nicht durch alternative Sitemap- und Schema-Ausgaben überschrieben.
- Bestehende Consent-, Statistik- und UI-Funktionen aus 1.27.24 bleiben erhalten.

## Wichtig

- Die WordPress-Sitemap ist standardmäßig auch ohne erweiterte Feuer-Cookie-Steuerung verfügbar.
- Google OAuth benötigt ein eigenes Google-Cloud-Projekt mit aktiviertem Search Console API und konfigurierter Redirect-URI.
- Automatische Synchronisierung läuft über WP-Cron und benötigt eine funktionierende Cron-Ausführung.
- Die API-Daten stammen aus der Search Console, nicht aus dem lokalen Besuchercounter.
- IndexNow, vollautomatische Crawls und PageSpeed-API-Integration sind noch keine Bestandteile dieser Version.
- Diese Version wurde nicht auf der produktiven WordPress-Installation getestet.
