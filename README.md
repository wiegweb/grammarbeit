# Grammarbeit

Grammatikarbeiten mit iPad-Teil und Heft-Teil. Den iPad-Teil korrigiert das Tool vor, die abschließende Bewertung liegt bei der Lehrkraft.

**Seite:** https://wiegweb.github.io/grammarbeit/

## So geht es

1. **Vorgaben wählen** und den Prompt kopieren. Er passt sich an Fach, Klasse, Schwerpunkt und Punkte an.
2. **Antwort der KI einfügen.** Alternativ „Aus Vorlage“ für eine vorhandene Klassenarbeit, mit oder ohne Erwartungshorizont.
3. **Lösungen prüfen.** Das Tool prüft die Form, die Lehrkraft den Inhalt.
4. **Code erzeugen**, am Beamer zeigen, für alle gleichzeitig starten.
5. **Zweifelsfälle entscheiden** und das PDF mit Erwartungshorizont je Person erstellen.

## Dateien

| Datei | Zweck |
| --- | --- |
| `index.html` | die ganze Anwendung |
| `einstellungen.json` | Adresse des Servers |
| `grammarbeit-api.php` | Server, gehört in den Webordner (alwaysdata: `www`), nicht auf GitHub Pages |

## Ersteinrichtung

1. `grammarbeit-api.php` in den Ordner `www` laden.
2. Die Seite öffnen und sofort das Passwort festlegen. Das geht nur einmal.

Passwort vergessen? Auf dem Server im Ordner `grammarbeit-daten` die Datei `passwort.php` löschen.

## Datenschutz

- Lernende geben nur ein Kürzel ein, keinen Namen.
- Durchgänge und Antworten werden nach 90 Tagen gelöscht.
- Texte, Aufgaben und Lösungen liegen nur auf dem Server hinter dem Passwort. In dieses Repo gehören sie nicht.

## Rechtliche Hinweise im Tool

Grundlage sind die Kernlehrpläne NRW, Gymnasium Sek I (2019): Deutsch S. 38 und 40, Englisch S. 41–42, Französisch S. 46–47.
