# MusicCast Gateway

Zentrale Netzwerk-Schnittstelle für alle MusicCast Module. Nur das Gateway spricht
mit dem Netzwerk, Configurator und Devices hängen als Kinder daran.

## Aufgaben

- **Discovery:** sucht per SSDP (UDP 1900) nach Geräten und prüft jede antwortende IP per HTTP, ob es ein MusicCast Gerät ist. Die Suche läuft alle 60 Sekunden und auf Anforderung des Configurators.
- **HTTP-Requests:** führt die Aufträge der Devices an die Yamaha Extended Control API aus und meldet sich dabei für UDP-Events an.
- **Events:** empfängt die UDP-Events der Geräte über einen UDP Socket und leitet sie an die Devices weiter.
- **Geräteliste:** hält die erkannten Geräte vor und sendet sie nach jeder Suche an den Configurator.

## Einrichtung

1. Instanz **MusicCast Gateway** anlegen. Eine **UDP Socket** Instanz ("MusicCast UDP Notifications") wird automatisch als Parent angelegt.
2. **Netzwerk-Interface** wählen (Anzeige als `IP-Adresse (Name)`) und speichern.

Beim Speichern stellt das Gateway den UDP Socket als reinen Listener ein:
`BindPort` = Notification-Port, `BindIP` = IP des gewählten Interfaces, `EnableReuseAddress` und `Open` aktiv.
Am Socket muss nichts von Hand konfiguriert werden.

## Einstellungen

| Name | Standard | Beschreibung |
|---|---|---|
| `DiscoveryPort` | 1900 | SSDP-Port |
| `DiscoveryTimeout` | 10 | Wartezeit auf Antworten (Sekunden) |
| `APIPort` | 80 | HTTP-Port der Geräte |
| `NotificationPort` | 41100 | Port für die UDP-Events (Bind-Port des Sockets und `X-AppPort`-Header) |
| `NetworkInterface` | 0 | Index des Interfaces in `Sys_GetNetworkInfo()`, Anzeige per IP |

## Schnittstellen (Befehle)

Anfragen kommen über `ForwardData` mit der DataID `{D1A21138-…}`:

| `Command` | Parameter | Antwort |
|---|---|---|
| `GetDevices` | – | `{"Devices":[…]}` aus dem Speicher |
| `Discover` | – | neue Suche, dann `{"Devices":[…]}` |
| `Request` | `Host`, `Path`, optional `Params` | `{"Success":bool,"Data":{…}}` |

Ein erkanntes Gerät hat die Felder `ip`, `name`, `model`, `uuid`, `api_version`.

## Öffentliche Funktionen

| Funktion | Beschreibung |
|---|---|
| `MUGW_DiscoverDevices($id)` | startet eine Suche und sendet das Ergebnis an den Configurator (wird auch vom Timer genutzt) |

## Hinweise

- Das Gateway ist immer aktiv (Status 102), auch wenn keine Geräte gefunden wurden.
- Die Suche blockiert für die Dauer des Timeouts einen Instanz-Thread.

Mehr dazu in der [Architektur](../docs/ARCHITEKTUR.md) und der [Fehlersuche](../docs/FEHLERSUCHE.md).
