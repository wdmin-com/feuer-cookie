> Neuer Stand 2.0.3 (drei Reiter in den Einstellungen, schlichter Einstellungsdialog), 2.0.2 (aufgeräumte Verwaltung), 2.0.1 (schlichter Cookie-Banner) und 2.0.0: siehe [CHANGELOG.md](CHANGELOG.md) (E-Mail-Bericht, Zeiträume mit Vergleich, neue Statistik, Indexierung, Consent-Nachweis, Cookie-Scanner, Verdichtung, Cache-Kompatibilität). Im Admin unter **Feuer-Cookie → Änderungen**.

# feuer-cookie

**Lizenz:** proprietär; Nutzung nur mit ausdrücklicher persönlicher Genehmigung des Entwicklers. Die Veröffentlichung auf GitHub oder der Download eines ZIP-Archivs erteilen keine Nutzungserlaubnis. Vollständige Bedingungen: [LICENSE.md](LICENSE.md).
Feuer-Cookie ist ein professionelles WordPress-Plugin für deutschsprachige Websites, die Cookie-Einwilligungen, externe Inhalte und eine einwilligungsbasierte Reichweitenmessung transparent verwalten wollen. Lokale Statistik startet nur nach ausdrücklicher Freigabe von „Feuer-Cookie Statistik“.

## Datenschutz und Google Tag Manager

Feuer-Cookie arbeitet im Opt-in-Modell: Optionale Dienste und erkannte externe Ressourcen bleiben im Standardmodus gesperrt, bis eine ausdrückliche Auswahl gespeichert wurde. Die eigenen Consent-, Präferenz- und Session-Cookies werden ausschließlich nach einer Entscheidung gesetzt und erhalten `SameSite=Lax`, `Secure` und `HttpOnly`.

Die Einstellung **GTM Consent Mode v2 aktivieren** ist unter **Feuer-Cookie → Einstellungen → Datenschutz** verfügbar. Sie setzt vor dem Laden eines GTM-Containers alle Google-Consent-Typen auf `denied` und übermittelt nach Freigabe des Dienstes **Google Analytics / Tag Manager** die aktualisierte Auswahl. Die v2-Felder `ad_user_data` und `ad_personalization` sind dabei enthalten.

> Hinweis: Cookies mit dem Attribut `Secure` werden vom Browser nur über HTTPS gespeichert. Die Produktionsseite muss daher per HTTPS ausgeliefert werden.

## Darstellung und Consent-Funktionen

Unter **Banner & Button** stehen mehrere Bannerpositionen zur Auswahl, darunter kompakte, seitliche und zentrierte Dialoge. Das nach der Auswahl sichtbare Datenschutz-Icon lässt sich in Form, Farbe, Symbol und Position konfigurieren.

Zusätzlich stehen drei Feuer-Cookie-Bannerstile bereit: eine dunkle untere Leiste, ein kompakter Toast und eine helle Akzentkarte. Die datenschutzkonforme Opt-in-Auswahl mit „Alle akzeptieren“, „Nur notwendige“ und Einstellungen bleibt vollständig erhalten.


Die Statistik unter **Feuer-Cookie → Statistik** zeigt Seitenaufrufe, pseudonyme 30-Minuten-Sitzungen, beliebte Seiten, externe Herkunftsdomains und grobe Geräte-/Browsergruppen. Seitenaufrufe und Sitzungen lassen sich mit dem vorherigen Zeitraum vergleichen; aggregierte Berichte können als CSV exportiert werden. Für Seitenaufrufe speichert sie keine vollständigen URLs, Query-Parameter, rohen User-Agents oder Bildschirmgrößen. Die IP-Adresse wird je nach Einstellung „Besucher-IP“ nicht, gekürzt oder vollständig gespeichert (Standard: gekürzt) und nach der eingestellten Frist gelöscht. Länder- und Ortsangaben werden nur übernommen, wenn der Webserver `GEOIP_COUNTRY_CODE` bzw. `GEOIP_CITY` bereitstellt. Erfassung ist standardmäßig aus, bis Besucher die Statistik-Kategorie freigeben; Rohdaten werden nach der konfigurierten Frist gelöscht.

## Optionale Feuer-Analytics-Synchronisierung

Unter **Einstellungen → Speicherung & Betrieb** kann Feuer Analytics ausdrücklich als optionaler Statistik-Dienst aktiviert werden. Erst dann erscheint der Dienst im Consent-Banner und Feuer Analytics darf Besuche nach der individuellen Freigabe zählen. Zwischen den Plugins wird nur die aktuelle Freigabe übertragen, niemals ein Consent-Protokoll, eine IP-Adresse oder ein Besucherprofil. Der gemeinsame Bericht bleibt im Dashboard von Feuer Analytics; Feuer-Cookie zeigt dazu einen Datenschutz-Status und aggregierte Freigaben.

## Updates

Neue Versionen werden über das Manifest auf `wdmin.com` erkannt. WordPress lädt das ZIP ausschließlich per HTTPS; vor der Installation vergleicht Feuer-Cookie dessen SHA-256-Prüfsumme mit dem Manifest. Der Release-Generator erstellt Archiv, Prüfsumme und beide Manifest-Kanäle gemeinsam.

## Reparaturstand 1.27.19

In 1.27.19 wurde das SEO-Audit initialisiert, die Seitenaufrufstatistik auf ein serverseitig consent-geprüftes, ungecachtes AJAX-Tracking umgestellt und die sichtbare Verweildauer ergänzt. Der Erstbesucher-Dialog wurde auf zwei Hauptentscheidungen und einen separaten Detailbereich reduziert. Weitere Informationen stehen in `CHANGELOG-1.27.19.md`.

**Betrieb:** Nach dem Update Seiten-/CDN-/JS-Cache leeren und die Statistik als nicht eingeloggter Besucher nach explizitem Statistik-Opt-in testen. Ohne Opt-in ist eine Null in der Reichweitenmessung korrekt.

## Entwickler

Feuer-Cookie wird von **Walter Färber** entwickelt und gepflegt.
Website: [wdmin.com](https://wdmin.com) · Plugin-Seite: [wdmin.com/projekt/plugins/feuer-cookie](https://wdmin.com/projekt/plugins/feuer-cookie/)

Copyright © 2026 Walter Färber, wdmin.com.
