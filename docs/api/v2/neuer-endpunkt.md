# Neuen Endpunkt ergänzen

| Ort | Aufgabe |
|---|---|
| `src/Api/V2/Controller` | Nur HTTP: Eingabe annehmen, Anwendungsfall aufrufen, Antwort bauen |
| `src/Api/V2/Dto` | Eingaben mit Validierung und Antworten |
| `src/Api/V2/Mapper/ApiMapper.php` | Einziger Weg von Entities zu Antworten |
| `src/Api/V2/Security` | Token, Scopes, Limits, Voter |
| `src/UseCase` | Fachlogik, gemeinsam genutzt mit der Weboberfläche |

1. **Test zuerst:** Die Route in `tests/API/V2/AccessMatrixTest.php` eintragen, mit Scope und erwartetem Status für jede Rolle. Ohne Eintrag schlägt der Test fehl.
2. **Fachlogik** als Anwendungsfall unter `src/UseCase` anlegen oder dorthin verschieben. Die Weboberfläche verwendet denselben. Ablehnungen sind eine `ConferenceException`, kein HTTP-Status.
3. **Eingabe und Antwort** als eigene DTO-Klassen anlegen. Nie eine Entity ausgeben. `User::uid`, die Keycloak-ID und Schlüssel eines Servers gehören in keine Antwort.
4. **Controller** von `ApiController` ableiten. Der Pfad beginnt mit `/api/v2`, die Route hat `options: ['i18n' => false]` und ein `#[RequiresScope(…)]`. Ohne dieses Attribut ist sie nicht erreichbar.
5. **Rechte** über `ConferenceFinder` und `ConferenceVoter` prüfen. Was der Nutzer nicht sehen darf, ist 404. Änderungen laufen in `ConferenceLock::run()`, damit zwei gleichzeitige Aufrufe sich nicht überschreiben.
6. **Neuer Scope?** In `ApiScope`, im Realm der Entwicklungsumgebung und in der [README](README.md#keycloak-einrichten) ergänzen.
7. **Beschreibung neu erzeugen:**

   ```bash
   php bin/console nelmio:apidoc:dump --format=json --env=test > docs/api/v2/openapi.json
   ```

   Ein Test vergleicht die Datei mit dem Code. Ein weiterer prüft jede Antwort der Tests gegen die Beschreibung.
8. [endpunkte.md](endpunkte.md), bei neuen Codes [fehler-und-limits.md](fehler-und-limits.md) und den [CHANGELOG](CHANGELOG.md) ergänzen.

## Was ohne neue Version möglich ist

- Erlaubt: neue Endpunkte, neue optionale Eingabefelder, neue Antwortfelder, neue Fehlercodes für neue Fälle.
- Nicht erlaubt: Felder, Codes oder Scopes umbenennen, entfernen oder umdeuten, neue Pflichtfelder.
