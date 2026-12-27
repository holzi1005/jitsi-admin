# API v2

Die API v2 arbeitet immer im Namen eines angemeldeten Nutzers. Ein Client meldet den Nutzer über Keycloak an (OAuth 2, Authorization Code mit PKCE) und ruft die API mit dessen Access Token auf. Er sieht und ändert damit nur, was der Nutzer auch in der Weboberfläche sehen und ändern darf. Die API v1 bleibt unverändert bestehen.

| Datei | Inhalt |
|---|---|
| [openapi.json](openapi.json) | Maschinenlesbare Beschreibung (OpenAPI 3.1), aus dem Code erzeugt |
| [endpunkte.md](endpunkte.md) | Endpunkte, Rechte und Beispiele |
| [fehler-und-limits.md](fehler-und-limits.md) | Fehlerformat, Fehlercodes, Limits, Wiederholungen |
| [umstieg-von-v1.md](umstieg-von-v1.md) | Was sich gegenüber v1 ändert |
| [neuer-endpunkt.md](neuer-endpunkt.md) | Anleitung für Entwickler |
| [CHANGELOG.md](CHANGELOG.md) | Änderungen |

## Einschalten

Die API ist ausgeschaltet, bis `API_V2_ENABLED=1` gesetzt ist. Ausgeschaltet antwortet jeder Pfad unter `/api/v2` mit 404.

1. Migrationen ausführen: `php bin/console doctrine:migrations:migrate`
2. Keycloak einrichten (nächster Abschnitt)
3. `API_V2_ENABLED=1` setzen
4. Prüfen: `curl https://meetling.example.org/.well-known/oauth-protected-resource/api/v2` nennt den Keycloak-Realm und die Scopes.
5. `php bin/console cache:pool:prune` täglich ausführen. Der Befehl entfernt abgelaufene Zähler der Limits aus der Tabelle `cache_items`.

| Variable | Standard | Bedeutung |
|---|---|---|
| `API_V2_ENABLED` | `0` | Schaltet die API ein |
| `API_V2_OIDC_AUDIENCE` | `meetling-api` | Audience, die jedes Access Token enthalten muss |
| `API_V2_OIDC_ISSUER` | leer | Issuer der Token. Leer: `OAUTH_KEYCLOAK_SERVER/realms/OAUTH_KEYCLOAK_REALM` |
| `API_V2_OIDC_DISCOVERY_URL` | leer | Adresse des Realms aus Sicht von Meetling, falls sie vom Issuer abweicht |
| `API_V2_CORS_ALLOW_ORIGIN` | `(?!)` | Regulärer Ausdruck der erlaubten Browser-Origins. Der Standard erlaubt keinen. |
| `API_V2_LIMIT_READ_PER_MINUTE` | `120` | Lesende Aufrufe je Nutzer und Client |
| `API_V2_LIMIT_WRITE_PER_MINUTE` | `30` | Schreibende Aufrufe je Nutzer und Client |
| `API_V2_LIMIT_INVITATIONS_PER_HOUR` | `200` | Neu eingeladene Personen je Nutzer und Client |

## Keycloak einrichten

Der Realm der Entwicklungsumgebung (`.ddev/keycloak/import/jitsiadmin-realm.json`) enthält alles fertig als Vorlage. In einem bestehenden Realm:

1. **Client `meetling-api` anlegen.** Er steht nur für die API und dient nicht zur Anmeldung: alle Flows ausschalten.
2. **Fünf Client Scopes anlegen**, Typ „None“, „Include in token scope“ an, „Display on consent screen“ an:

   | Scope | Erlaubt |
   |---|---|
   | `meetling:servers:read` | Server lesen, auf denen der Nutzer Konferenzen erstellen darf |
   | `meetling:conferences:read` | Konferenzen und Vertretungen lesen |
   | `meetling:conferences:write` | Konferenzen erstellen, ändern, löschen |
   | `meetling:participants:read` | Teilnehmer lesen |
   | `meetling:participants:write` | Teilnehmer einladen, entfernen, Rollen setzen |

3. **In jedem dieser Scopes einen Audience Mapper anlegen:** „Included Client Audience“ `meetling-api`, „Add to access token“ an, „Add to ID token“ aus. Ohne API-Scope enthält ein Token die Audience dann nicht und die API lehnt es ab. Deshalb die Audience nicht über einen Scope vergeben, den alle Clients erhalten.
4. **Je Anwendung einen eigenen Client anlegen:** Standard Flow an, Direct Access Grants aus, Service Accounts aus, PKCE-Methode `S256`, „Consent required“ an, „Full scope allowed“ aus, nur vollständige Redirect-URIs. Die benötigten Meetling-Scopes als **optionale** Scopes zuweisen.
5. **Laufzeiten prüfen:** Access Token 5 Minuten. „Revoke Refresh Token“ einschalten, wenn keine andere Anwendung im Realm ein Refresh Token mehrfach verwendet.

Ein bereits ausgestelltes Access Token gilt bis zu seinem Ablauf, auch nach einer Abmeldung. Deshalb die kurze Laufzeit.

## Erster Aufruf

Voraussetzung: Der Nutzer hat sich mindestens einmal an der Weboberfläche angemeldet. Sonst antwortet die API mit `user_not_linked`.

Das Beispiel nutzt den Client `meetling-api-test` der Entwicklungsumgebung und benötigt `curl`, `openssl` und `jq`.

```bash
KC=https://jitsi-admin.ddev.site:8443/realms/jitsiadmin/protocol/openid-connect
API=https://jitsi-admin.ddev.site/api/v2
REDIRECT=http://127.0.0.1/callback
SCOPE='openid meetling:servers:read meetling:conferences:read meetling:conferences:write'

VERIFIER=$(openssl rand -hex 32)
CHALLENGE=$(printf %s "$VERIFIER" | openssl dgst -sha256 -binary | openssl base64 -A | tr '+/' '-_' | tr -d '=')

# 1. Diese Adresse im Browser öffnen, anmelden und zustimmen
echo "$KC/auth?client_id=meetling-api-test&response_type=code&redirect_uri=$REDIRECT&code_challenge=$CHALLENGE&code_challenge_method=S256&scope=${SCOPE// /%20}"

# 2. Der Browser landet auf einer Seite, die nicht lädt. Den Wert "code" aus der Adresszeile binnen 60 Sekunden einfügen
read -r -p 'code: ' CODE
TOKEN=$(curl -sS "$KC/token" -d grant_type=authorization_code -d client_id=meetling-api-test \
  -d redirect_uri="$REDIRECT" -d code_verifier="$VERIFIER" --data-urlencode code="$CODE" | jq -r .access_token)

# 3. API aufrufen
curl -sS "$API/me" -H "Authorization: Bearer $TOKEN" | jq
```

## Protokoll

Jeder Aufruf erzeugt eine Zeile im Kanal `api` (`var/log/api-JJJJ-MM-TT.log`): Nutzer, Client, vertretene Person, Route, Konferenz und Status. Personen stehen dort nur mit ihrer API-ID. Tokens, E-Mail-Adressen und Inhalte werden nicht protokolliert. Die `request_id` steht auch in der Antwort im Header `X-Request-Id`.
