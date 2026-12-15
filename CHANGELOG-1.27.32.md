# Feuer-Cookie 1.27.32 (Entwicklungsstand)

Grundlage: Release 1.27.31. Entwickler: Walter Färber · [wdmin.com](https://wdmin.com).
Die Einwilligungsrevision bleibt unverändert: Besucher müssen nach dem Update nicht erneut zustimmen.

## Korrekturen

- **Datenbank-Migration:** `dbDelta()` erkennt Tabellen mit Bindestrich im Namen (`feu-cookie`) nicht und fügt bei Updates keine neuen Spalten/Indizes hinzu. Fehlende Spalten und Indizes werden jetzt per `ALTER TABLE ... ADD` ergänzt (nichts wird gelöscht oder geändert). `dbDelta()` läuft nur noch für fehlende Tabellen, damit das Debug-Log nicht bei jedem Update „Table already exists“ meldet.
- **Anonymer Zähler:** Das Neuladen der Seite nach einer Consent-Entscheidung wird nicht mehr als zweiter Browser-Aufruf gezählt (einmaliger Merker in `sessionStorage`, 30 Sekunden gültig, nur für denselben Pfad).
- **Consent-Protokoll:** Entscheidungen speichern den öffentlichen Seitenpfad, auf dem sie getroffen wurden, statt `/wp-admin/admin-ajax.php`.
- **Mobile Bedienung:** Der `touchend`-Handler an den Entscheidungsknöpfen wurde entfernt. Ein Wisch, der über „Alle akzeptieren“ endet, löst keine Einwilligung mehr aus.
- **Datenschutztexte:** Statistik-Hinweis, Besucherübersicht und README nennen den tatsächlich eingestellten IP-Modus (keine / gekürzt / vollständig).
- **Live-Traffic:** Heartbeats aktualisieren die bestehende Zeile derselben Sitzung und Seite (30 Minuten) statt alle 25 Sekunden eine neue Zeile anzulegen.
- **Herkunft:** „Mit Quelle / Kampagne“ zählt jetzt auch Sitzungen mit UTM-Kampagne oder Kanal (z. B. Instagram), nicht nur fremde Referrer.
- **Texte:** „1 Dienst anzeigen“ im Singular, „Sitzung/Sitzungen“ nach Anzahl, „Einwilligung löschen“ einheitlich. Alle Texte mit ä, ö, ü und ß statt ae/oe/ue/ss.

## Design

- **Schwebender Button:** weißer Kreis 44 px mit neuem Keks-Symbol, 16 px Abstand zum Rand (plus Safe Area), Beschriftung „Cookie-Einstellungen“ beim Überfahren mit der Maus.
- **Ein Einstellungsdialog:** „Einstellungen“ im Banner öffnet denselben Dialog wie der schwebende Button. Schließen oder Escape führt zurück zum Banner.
- **Banner:** kürzerer Einleitungstext; beim Laden kein Fokusrahmen mehr auf „Nur notwendige“ (Fokus liegt auf dem Dialog, die erste Tab-Taste führt zum ersten Button).

## Statistik

- **Consent-Trichter:** Banner angezeigt → Alle akzeptiert / Eigene Auswahl / Nur notwendige / Ohne Entscheidung, mit Zustimmungsquote. Bannereinblendungen werden anonym als Tagessumme gezählt (neue Spalte `banner_views`).
- **Absprungrate:** Anteil der Sitzungen mit nur einem Seitenaufruf.
- **Ø Scrolltiefe** pro Seite in „Seiten mit Aktivität“.
- **Schema-Hinweis:** fehlen Tabellen oder Spalten, erscheint auf allen Feuer-Cookie-Seiten ein Hinweis mit Link zur Statusseite.

## Entwickler-Angaben

Walter Färber · wdmin.com im Plugin-Kopf, in der Pluginliste, im Admin-Kopf und -Fuß aller Feuer-Cookie-Seiten, im Banner, im Einstellungsdialog, auf der Sperrseite und im Kopf aller PHP-, JS- und CSS-Dateien.

## Geprüft

WordPress 7.1.5, PHP 8.3, MariaDB, Chromium (Desktop 1440×900, iPhone 13): Annahme, eigene Auswahl, Ablehnung, Wisch-Test, Tastatur im Dialog, Escape zurück zum Banner, Größe und Position des Buttons, Zähler, Consent-Pfade, Trichter, Engagement und Scrolltiefe, Migration von 1.27.31 (gelöschte Spalte, gelöschte Tabelle), alle Admin-Seiten ohne PHP- und JavaScript-Fehler, leeres Debug-Log.

## Offen

- Bild der Schaltfläche „Weltkarte nach Land“ fehlt.
- Das Consent-Protokoll speichert die gekürzte IP unabhängig vom IP-Modus.
- Aufteilung der Hauptklasse (über 9.000 Zeilen) bewusst nicht in dieser Version.
