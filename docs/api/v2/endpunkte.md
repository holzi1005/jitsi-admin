# Endpunkte

Alle Pfade beginnen mit `/api/v2`. Anfragen und Antworten sind JSON. Felder und Typen stehen vollständig in [openapi.json](openapi.json).

| Methode | Pfad | Scope | Wer |
|---|---|---|---|
| GET | `/me` | keiner | jeder Nutzer, eigenes Profil |
| GET | `/me/delegations` | `meetling:conferences:read` | jeder Nutzer: Personen, die er vertreten darf |
| GET | `/servers` | `meetling:servers:read` | jeder Nutzer: Server, auf denen er Konferenzen erstellen darf |
| GET | `/conferences` | `meetling:conferences:read` | jeder Nutzer, eigene Konferenzen |
| POST | `/conferences` | `meetling:conferences:write` | jeder Nutzer mit mindestens einem Server |
| GET | `/conferences/{id}` | `meetling:conferences:read` | Organisator, Vertretung, Teilnehmer |
| PATCH | `/conferences/{id}` | `meetling:conferences:write` | Organisator, berechtigte Vertretung |
| DELETE | `/conferences/{id}` | `meetling:conferences:write` | Organisator, berechtigte Vertretung |
| GET | `/conferences/{id}/participants` | `meetling:participants:read` | Organisator, Vertretung, Teilnehmer (abschaltbar mit `LAF_SHOW_PARTICIPANTS_ON_PARTICIPANTS`) |
| POST | `/conferences/{id}/participants` | `meetling:participants:write` | Organisator, berechtigte Vertretung |
| PATCH | `/conferences/{id}/participants/{participantId}` | `meetling:participants:write` | Organisator, berechtigte Vertretung |
| DELETE | `/conferences/{id}/participants/{participantId}` | `meetling:participants:write` | Organisator, berechtigte Vertretung, jeder Teilnehmer für sich selbst |

Eine Vertretung ist wie in der Weboberfläche für die Konferenzen berechtigt, die eine Vertretung für diese Person erstellt hat. Endet die Vertretung, endet der Zugriff sofort.

Jede Konferenz enthält unter `permissions`, was der Nutzer mit ihr tun darf. Eine Konferenz, die der Nutzer nicht sehen darf, antwortet wie eine nicht vorhandene mit 404.

## Konferenzen auflisten

```bash
curl -sS -G "$API/conferences" -H "Authorization: Bearer $TOKEN" \
  --data-urlencode from=2027-01-01T00:00:00+01:00 --data-urlencode to=2027-02-01T00:00:00+01:00 -d limit=50
```

- Ohne `from` und `to`: ab jetzt, 90 Tage. Ein Zeitraum darf höchstens 366 Tage umfassen und enthält auch Konferenzen, die ihn nur teilweise berühren.
- `collection`: `scheduled` (Standard: Termine und Termine einer Serie), `persistent` (dauerhafte Räume) oder `poll` (Terminumfragen).
- Weitere Seiten: `nextCursor` als `cursor` mit **demselben** `from` und `to` übergeben. `null` bedeutet letzte Seite. Wer mehrere Seiten liest, gibt `from` deshalb selbst an.

## Konferenz erstellen

```bash
curl -sS "$API/conferences" -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -H "Idempotency-Key: $(openssl rand -hex 16)" \
  -d '{"name": "Wochenplanung", "start": "2027-01-31T14:00:00+01:00", "durationMinutes": 60, "serverId": 12}'
```

- `start` benötigt einen Offset (`+01:00` oder `Z`).
- `durationMinutes` lässt dieselben Werte zu wie die Weboberfläche.
- Alles Weitere erhält die Standardwerte der Weboberfläche. Der Organisator erhält dieselbe Einladung per E-Mail.
- `onBehalfOf` erstellt die Konferenz für eine Person aus `/me/delegations`. Diese wird Organisator.

## Konferenz ändern und löschen

Fehlende Felder und `null` bleiben unverändert, ein leerer Text bei `agenda` entfernt die Beschreibung. Teilnehmer werden wie in der Weboberfläche benachrichtigt, aber nur, wenn sich etwas geändert hat.

Der `ETag` einer Antwort lässt sich als `If-Match` mitschicken. Hat inzwischen jemand anderes die Konferenz geändert, antwortet die API mit 412 und ändert nichts.

Serien, Terminumfragen und dauerhafte Räume lassen sich bisher nur lesen. Änderungen antworten mit `conference_type_read_only`.

## Teilnehmer

```bash
curl -sS "$API/conferences/$ID/participants" -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"emails": ["anna@example.org", "ben@example.org"]}'
```

Bis zu 50 Adressen je Aufruf. Die Antwort nennt je Adresse ein Ergebnis:

| `status` | Bedeutung |
|---|---|
| `invited` | Hinzugefügt und per E-Mail eingeladen |
| `already_participant` | War schon dabei, keine neue E-Mail |
| `rejected` | Unbekannte Adresse, und diese Installation legt keine neuen Personen an |
| `failed` | Konnte nicht hinzugefügt werden |

`PATCH` setzt `moderator` und `lobbyModerator` auf den angegebenen Wert. Der Organisator lässt sich weder ändern noch entfernen. E-Mail-Adressen sehen nur Personen, die die Teilnehmer verwalten dürfen, und jeder seine eigene.
