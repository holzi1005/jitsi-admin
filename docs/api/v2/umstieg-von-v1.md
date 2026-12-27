# Umstieg von v1 auf v2

v1 bleibt unverändert und wird weiter benötigt, zum Beispiel für Serverintegrationen ohne angemeldeten Nutzer. v2 ist für Anwendungen gedacht, die im Namen eines Nutzers handeln.

| | v1 | v2 |
|---|---|---|
| Anmeldung | API-Schlüssel eines Servers | OAuth-Login des Nutzers über Keycloak |
| Handelt für | den Server | den angemeldeten Nutzer |
| Rechte | gelten für den ganzen Server | wie in der Weboberfläche, zusätzlich begrenzt durch Scopes |
| Eingabe | Formularfelder | JSON |
| Zeitangaben | ohne Offset | RFC 3339 mit Offset |
| Fehler | HTTP-Status 200 mit `error: true` oder 4xx | passender HTTP-Status mit stabilem `code` |
| Personen | E-Mail-Adresse oder Benutzername | API-ID, E-Mail-Adresse nur beim Einladen |

| Aufgabe | v1 | v2 |
|---|---|---|
| Konferenz erstellen | `POST /api/v1/room` | `POST /api/v2/conferences` |
| Konferenz ändern | `PUT /api/v1/room` | `PATCH /api/v2/conferences/{id}` |
| Konferenz löschen | `DELETE /api/v1/room` | `DELETE /api/v2/conferences/{id}` |
| Konferenz lesen | `GET /api/v1/info/{uidReal}` | `GET /api/v2/conferences/{id}` und `/participants` |
| Konferenzen auflisten | `GET /api/v1/getAllEntries` | `GET /api/v2/conferences` |
| Teilnehmer einladen | `POST /api/v1/user` | `POST /api/v2/conferences/{id}/participants` |
| Teilnehmer entfernen | `DELETE /api/v1/user` | `DELETE /api/v2/conferences/{id}/participants/{participantId}` |
| Server lesen | `GET /api/v1/serverInfo` | `GET /api/v2/servers` |

Die `id` einer Konferenz in v2 ist die `uidReal` aus v1. Für die anderen Endpunkte von v1 (Lizenz, Telefonie, Themes, Transkription, Verschieben auf einen anderen Server durch den Betreiber) gibt es in v2 keine Entsprechung.
