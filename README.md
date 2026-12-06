# Yamaha MusicCast für IP-Symcon

Steuert Yamaha MusicCast Geräte (Receiver, Soundbars, Lautsprecher) in IP-Symcon.
Die Geräte werden automatisch im Netzwerk gefunden, per Konfigurator angelegt und
über die Yamaha Extended Control API (HTTP) gesteuert. Statusänderungen kommen
in Echtzeit per UDP.

Getestet mit: Yamaha YSP-2700, IP-Symcon unter Linux.

Ursprünglich basiert das Projekt auf [mistljo/IPSMusicCast](https://github.com/mistljo/IPSMusicCast) von Joachim Mistlbacher.

## Module

| Modul | Typ | Aufgabe |
|---|---|---|
| [MusicCast Gateway](MusicCastGateway/README.md) | Gateway (Splitter) | Zentrale Netzwerk-Schnittstelle: Discovery, HTTP-Requests, Empfang der UDP-Events |
| [MusicCast Configurator](MusicCastConfigurator/README.md) | Konfigurator | Zeigt die gefundenen Geräte und legt Device-Instanzen an |
| [MusicCast Device](MusicCastDevice/README.md) | Gerät | Ein MusicCast Gerät mit Variablen und Steuerung |

Hinzu kommt eine **UDP Socket** Instanz, die das Gateway automatisch anlegt und
vorkonfiguriert. Sie empfängt nur, gesendet wird per HTTP.

```mermaid
flowchart LR
    UDP["UDP Socket<br/>(Listener, Port 41100)"] --> GW["MusicCast Gateway"]
    GW --> CFG["MusicCast Configurator"]
    GW --> DEV1["MusicCast Device<br/>Wohnzimmer"]
    GW --> DEV2["MusicCast Device<br/>Küche"]
    GW -. "HTTP :80" .-> MC["MusicCast Geräte"]
    MC -. "UDP-Events" .-> UDP
```

Die Datenflüsse im Detail stehen in der [Architektur](docs/ARCHITEKTUR.md).

## Voraussetzungen

- IP-Symcon mit Zugriff auf das Netzwerk der MusicCast Geräte (gleiches Subnetz).
- Die Geräte müssen Netzwerkzugriff erlauben (in der MusicCast Controller App aktivieren).
- Freie Ports auf dem Symcon-Server: **UDP 41100** (Events), ausgehend **UDP 1900** (Discovery) und **TCP 80** zu den Geräten.

## Installation

1. Repository über den **Module Control** in IP-Symcon hinzufügen (oder den Ordner nach `<Symcon>/modules/MusicCast` kopieren) und die Module neu laden.
2. Instanz **MusicCast Gateway** anlegen. Dabei entsteht automatisch eine UDP Socket Instanz ("MusicCast UDP Notifications").
3. Im Gateway das **Netzwerk-Interface** wählen, über das die MusicCast Geräte erreichbar sind (Auswahl nach IP-Adresse), und speichern. Das Gateway stellt den UDP Socket selbst ein.
4. Instanz **MusicCast Configurator** anlegen. Er verbindet sich mit dem Gateway.
5. Im Configurator erscheinen nach wenigen Sekunden die gefundenen Geräte. Mit **Erstellen** wird je Gerät eine **MusicCast Device** Instanz angelegt. "Jetzt scannen" startet die Suche erneut.

## Einstellungen im Gateway

| Einstellung | Standard | Bedeutung |
|---|---|---|
| Multicast Discovery Port | 1900 | SSDP-Port für die Gerätesuche |
| Discovery Timeout | 10 s | Wartezeit auf Antworten bei der Suche |
| MusicCast HTTP Control Port | 80 | Port der Yamaha Extended Control API |
| UDP Notification Port | 41100 | Port, auf dem die Geräte ihre Events senden |
| Netzwerk-Interface | erstes Interface | Interface (IP), auf dem der UDP Socket lauscht |

## Variablen eines Devices

| Variable | Steuerbar | Beschreibung |
|---|---|---|
| Power | ja | Ein / Standby |
| Volume | ja | Lautstärke, Bereich vom Gerät (`getFeatures`) |
| Mute | ja | Stummschaltung |
| State | ja | Stop / Pause / Play |
| Previous / Next | ja | Titel zurück / vor |
| Shuffle / Repeat | ja | Zufall / Wiederholung umschalten |
| Input | ja | Eingang, Liste vom Gerät |
| Favorite | ja | Preset (Favorit), Anzahl vom Gerät |
| Title, Artist, Album, Cover, Play Time, Group Name | nein | Anzeige |

## Bekannte Einschränkungen

- Gruppen (Coordinator / Slave) werden nur über die Einstellungen **Group ID** und **Is Coordinator** am Device abgebildet, es gibt keine automatische Gruppenverwaltung.
- Es wird nur die Zone `main` unterstützt.
- Die Steuerung ist bisher nur mit dem YSP-2700 getestet. Lautstärke- und Eingangsbereiche liest das Modul vom Gerät, Abweichungen anderer Modelle sind möglich.

## Dokumentation

- [Architektur und Datenflüsse](docs/ARCHITEKTUR.md)
- [Fehlersuche](docs/FEHLERSUCHE.md)
- [Änderungen](CHANGELOG.md)
