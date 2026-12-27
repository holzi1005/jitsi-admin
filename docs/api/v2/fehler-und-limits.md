# Fehler, Limits und Wiederholungen

Jeder Fehler hat das Format `application/problem+json` (RFC 9457):

```json
{
  "type": "about:blank",
  "title": "Unprocessable Content",
  "status": 422,
  "code": "validation_failed",
  "detail": "At least one field is not valid.",
  "errors": [{"field": "start", "message": "Use a date and time with offset, e.g. 2027-01-31T14:00:00+01:00."}]
}
```

`code` ist stabil und für Programme gedacht. `detail` und `message` sind für Menschen und können sich ändern.

| Status | `code` | Ursache und Abhilfe |
|---|---|---|
| 400, 405, 415 | `bad_request` | Kein gültiges JSON, falsche Methode oder falscher Content-Type |
| 401 | `token_missing` | Kein Access Token. `WWW-Authenticate` nennt den Weg zum Autorisierungsserver. |
| 401 | `invalid_token` | Token abgelaufen, falsche Audience, falscher Issuer oder kein Access Token |
| 403 | `insufficient_scope` | Der Scope aus `WWW-Authenticate` fehlt |
| 403 | `user_not_linked` | Das Konto ist mit keinem Meetling-Nutzer verknüpft. Einmal an der Weboberfläche anmelden. |
| 403 | `service_account_not_allowed` | Token eines Service Accounts. Die API benötigt einen Nutzer. |
| 403 | `terms_not_accepted` | Nutzungsbedingungen zuerst in der Weboberfläche annehmen |
| 403 | `forbidden` | Der Nutzer darf das nicht |
| 403 | `delegation_missing` | Der Nutzer darf diese Person nicht vertreten |
| 404 | `not_found` | Nicht vorhanden oder für den Nutzer nicht sichtbar |
| 404 | `participant_not_found` | Diese Person nimmt nicht teil |
| 409 | `conference_type_read_only` | Serie, Umfrage oder dauerhafter Raum |
| 409 | `conference_started` | Name und Beschreibung sind nach dem Beginn fest |
| 409 | `conference_running` | Der Server lässt sich nicht wechseln, solange jemand in der Konferenz ist |
| 409 | `organizer_immutable` | Der Organisator bleibt Teilnehmer und Moderator |
| 409 | `role_locked` | Diese Person darf laut Konfiguration nicht Moderator werden |
| 409 | `idempotency_in_progress` | Der erste Aufruf mit diesem Schlüssel läuft noch, siehe unten |
| 409 | `idempotency_result_gone` | Die Konferenz dieses Schlüssels wurde gelöscht |
| 412 | `precondition_failed` | `If-Match` passt nicht mehr. Konferenz neu lesen. |
| 413 | `payload_too_large` | Mehr als 256 KB |
| 422 | `validation_failed` | Eingabe ungültig, `errors` nennt die Felder |
| 422 | `invalid_cursor` | `cursor` ist ungültig oder gehört zu einer anderen Liste |
| 422 | `server_not_available` | Auf diesem Server darf der Nutzer keine Konferenz erstellen |
| 422 | `conference_in_past` | Die Konferenz wäre schon vorbei |
| 422 | `conference_invalid` | Eine Regel der Weboberfläche ist verletzt, `errors` nennt sie |
| 422 | `time_zone_not_allowed`, `lobby_not_available` | In dieser Installation abgeschaltet |
| 422 | `idempotency_key_reused` | Derselbe Schlüssel mit anderem Inhalt |
| 429 | `rate_limited` | Limit erreicht, `Retry-After` nennt die Wartezeit in Sekunden |
| 500 | `internal_error`, `deletion_failed` | Fehler auf dem Server. Mit `X-Request-Id` melden. |

## Limits

Gezählt wird je Nutzer und Client: lesende Aufrufe, schreibende Aufrufe und neu eingeladene Personen. Die Werte legt die Installation fest ([README](README.md#einschalten)). Alle Container zählen gemeinsam. Falsch gewählte Scopes und ungültige Eingaben zählen mit.

Ohne gültiges Token greifen diese Limits nicht. Aufrufe je IP-Adresse begrenzt der Reverse Proxy.

## Sicher wiederholen

- `GET`, `PATCH` und `DELETE` lassen sich wiederholen. Ein `PATCH` ohne Änderung verschickt keine E-Mails, ein zweites `DELETE` antwortet mit 404.
- Beim Erstellen einen `Idempotency-Key` mitschicken (1 bis 255 sichtbare ASCII-Zeichen, je Konferenz neu). Derselbe Aufruf mit demselben Schlüssel liefert 24 Stunden lang die erste Konferenz mit `Idempotency-Replayed: true`.
- Bleibt es nach einem Abbruch bei `idempotency_in_progress`, wurde der erste Aufruf unterbrochen. Dann in der Liste nachsehen, ob es die Konferenz gibt, und nur sonst einen neuen Schlüssel verwenden.
- Teilnehmer lassen sich erneut hinzufügen. Wer schon dabei ist, erhält keine zweite Einladung.
