# Feuer-Cookie 1.27.30 — Consent-Banner Positionierung

- Standardposition für neue Installationen: **zentriertes Modal** statt rechte Ecke.
- Einmalige Migration: Bestehende Installation mit der bisherigen Position `bottom-right` erhält ein zentriertes Modal. Andere gewählte Positionen bleiben erhalten.
- `center-modal`: 640 px Breite am Desktop; auf Mobilgeräten flexibel in Bildschirmmitte.
- `bottom-bar`: volle Breite am unteren Bildschirmrand, auf Smartphones als Bottom-Sheet.
- Zwei gut sichtbare Positionen in den Einstellungen benannt: `Mittig (empfohlen)` und `Breite Leiste am unteren Bildschirmrand`.
- Isolierte CSS-Datei `assets/css/banner-layout.css`, nach `frontend.css`/`consent-v2.css` geladen.
- Keine Änderung an Consent-Speicherung, Statistik, Bots, SEO oder Google Search Console.

Die unterste CSS-Schicht überschreibt absichtlich ältere `.feuer-cookie-banner--simple`-Breitenlimits. Für Webseiten mit Cache nach dem Update alle CSS-Caches löschen.
