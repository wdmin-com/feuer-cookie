# Feuer-Cookie 1.27.27 — Besucherquellen und Kampagnen

- Neue First-Touch-Attribution innerhalb einwilligungsbasierter 30-Minuten-Sitzungen.
- Herkunftskanäle: Organische Suche, soziale Netzwerke, Verweise, Direkt/Unbekannt, E-Mail, bezahlte Kampagnen.
- Erkennung von Google, Bing, Instagram, Facebook, TikTok, YouTube usw. anhand von Referrer-Domains und UTM-Labels.
- Nur restriktiv normalisierte UTM-Quelle, Medium, Kampagne und Host; keine vollständige Referrer-URL, Query-Strings oder Click-IDs gespeichert.
- Übergabe des ersten Referrers nach ausdrücklicher Statistik-Einwilligung über kurzfristigen Tab-Speicher, um den Cookie-Reload korrekt zuzuordnen.
- Neue Diagramme und CSV-Berichte für Kanäle, Quellen und Kampagnen.
- DB-Schema-Migration prüft die neuen Spalten und Index. Historische Events werden nicht künstlich nachklassifiziert.
