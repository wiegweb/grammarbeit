# Grammarbeit

Grammatikarbeiten mit iPad-Teil und Heft-Teil. Den iPad-Teil korrigiert das Tool vor, die abschließende Bewertung liegt bei der Lehrkraft.

**Seite:** https://wiegweb.github.io/grammarbeit/

## So geht es

1. **Vorgaben wählen** und den Prompt kopieren. Er passt sich an Fach, Klasse, Art der Arbeit, Schwerpunkt und Punkte an und nennt amtliche Vergleichsaufgaben.
2. **Antwort der KI einfügen.** Alternativ „Aus Vorlage“ für eine vorhandene Klassenarbeit, mit oder ohne Erwartungshorizont.
3. **Lösungen prüfen.** Das Tool prüft Form und Aufbau (Didaktik-Check), die Lehrkraft den Inhalt. Auf Wunsch prüft eine andere KI die ganze Arbeit („Zweite Meinung“).
4. **Code erzeugen**, am Beamer zeigen, für alle gleichzeitig starten.
5. **Zweifelsfälle entscheiden** und das PDF mit Erwartungshorizont je Person erstellen.

## Öfter nutzen

| Form | Fach | Wie oft |
| --- | --- | --- |
| Text überarbeiten (Typ 5) | Deutsch | in der Regel höchstens eine Klassenarbeit je Schuljahr |
| Klassenarbeit mit Schreibteil | Englisch, Französisch | mehrmals im Schuljahr |
| Schriftliche Übung, höchstens 20 Minuten | alle | öfter, zählt zu den sonstigen Leistungen |
| Probearbeit | alle | beliebig, Lösungen erscheinen nach der Abgabe |

**Variante:** Aus jeder Arbeit in der Sammlung entsteht eine neue mit gleichem Aufbau und anderem Thema, z. B. für Parallelklassen und Nachschreibtermine.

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

## Amtliche Grundlage

- **Kernlehrpläne NRW**, Gymnasium Sek I (2019): Deutsch S. 38 und 40, Englisch S. 41–42, Französisch S. 46–47. Zu jedem Schwerpunkt zeigt das Tool die passende Stelle im Wortlaut.
- **Beispiel-Lehrpläne** der QUA-LiS NRW (2020): Dauer der Arbeiten, schriftliche Übungen, in Englisch auch Aufbau, Themen und Schwerpunkte je Klasse.
- **Empfehlungen der Fachaufsicht NRW** zur Leistungsbewertung in den modernen Fremdsprachen (2020): Bewertung von Inhalt und Sprache.
- **Aufbau der Englischarbeiten:** ausgewertet an 13 Jahrgangsstufentests des ISB Bayern (Klasse 6, 7 und 10, 2017 bis 2026), zwei ganzen Klassenarbeiten (ISB Bayern 2017, LISUM Berlin-Brandenburg 2012) und den Vorgaben der ZP 10 in NRW. Übernommen sind Reihenfolge, Aufgabenformate, Textmenge je Lücke, geprüfte Regeln und typische Fehler, keine Texte oder Aufgaben.
- **Vergleichsaufgaben:** VERA-8 (IQB) und Jahrgangsstufentests (ISB Bayern). Das Tool verlinkt sie nur. Fremde Texte und Aufgaben gehören nicht in dieses Repo.
