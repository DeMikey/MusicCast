# Architektur

## Grundidee

Das **MusicCast Gateway** ist die einzige Instanz, die mit dem Netzwerk spricht.
Configurator und Devices kommunizieren ausschließlich mit dem Gateway über den
IP-Symcon-Datenfluss. Neue Funktionen (Discovery, Requests, Events) müssen also
nur an einer Stelle gepflegt werden.

```mermaid
flowchart TB
    subgraph IPS["IP-Symcon"]
        SOCK["UDP Socket<br/>BindPort 41100, nur Empfang"]
        GW["MusicCast Gateway"]
        CFG["MusicCast Configurator"]
        DEV["MusicCast Device (1..n)"]
    end
    MC["MusicCast Geräte"]

    MC -- "UDP-Events" --> SOCK
    SOCK -- "ReceiveData" --> GW
    GW -- "Events (DataID Gateway→Device)" --> DEV
    GW -- "Geräteliste (DataID Gateway→Configurator)" --> CFG
    CFG -- "GetDevices / Discover" --> GW
    DEV -- "Request (HTTP-Auftrag)" --> GW
    GW -- "HTTP GET :80" --> MC
    GW -- "SSDP M-SEARCH, UDP 1900" --> MC
```

## Datenflüsse (Daten-GUIDs)

Die Kopplung der Module steht in den `module.json` Dateien.

| Richtung | DataID | Inhalt |
|---|---|---|
| Configurator / Device → Gateway | `{D1A21138-9C67-4F56-97F9-A26B53ADCB53}` | `Command`: `GetDevices`, `Discover` oder `Request` |
| Gateway → Configurator | `{23F47FCE-845E-409A-BDA7-81E031560A26}` | Liste der erkannten Geräte |
| Gateway → Device | `{6FC7D3C4-3846-4C03-9F23-51F78DA5CD65}` | UDP-Event eines Geräts (`Host`, `Buffer`) |
| UDP Socket → Gateway | `{018EF6B5-AB94-40C6-AA53-46943E824ACF}` | Standard-Datenfluss eines I/O-Moduls |

Modul-GUIDs: Gateway `{C13D7F88-B8A6-4B75-B426-C0E5B1D8B9C2}`,
Configurator `{EB6F805F-3C15-4AFB-8A21-81DA3C7F743E}`,
Device `{332C2875-7503-4054-95BE-250081AF03DF}`.

## Discovery

Das Gateway sucht alle 60 Sekunden (erste Suche 2 Sekunden nach dem Übernehmen der
Einstellungen) und auf Anforderung des Configurators.

```mermaid
sequenceDiagram
    participant GW as Gateway
    participant CFG as Configurator
    participant N as Netzwerk
    participant D as Gerät

    GW->>N: SSDP M-SEARCH (Multicast 239.255.255.250:1900)
    N-->>GW: Antworten verschiedener UPnP-Geräte
    loop jede antwortende IP
        GW->>D: GET /YamahaExtendedControl/v1/system/getDeviceInfo (Port 80)
        alt gültige MusicCast-Antwort (response_code 0)
            D-->>GW: Modell, Device-ID
            GW->>D: GET .../network/getNetworkStatus
            D-->>GW: Name
        else kein MusicCast Gerät
            D--xGW: keine / ungültige Antwort (wird verworfen)
        end
    end
    GW->>GW: Geräteliste speichern
    GW-->>CFG: Liste an den Configurator senden
```

Nur Geräte, die auf die Yamaha-API antworten, kommen in die Liste. Andere
UPnP-Geräte (z. B. Chromecast, Router) werden verworfen.

## Geräte anlegen

```mermaid
sequenceDiagram
    actor U as Benutzer
    participant C as Configurator
    participant G as Gateway

    U->>C: Formular öffnen
    C->>G: GetDevices
    G-->>C: erkannte Geräte
    C->>C: vorhandene Device-Instanzen über Host (IP) zuordnen
    C-->>U: Liste (neu / vorhanden)
    U->>C: Erstellen
    C->>C: Device-Instanz mit DeviceID, Host, Name anlegen
```

Das Device verbindet sich beim Übernehmen der Einstellungen mit dem Gateway.
Ist ein veralteter, nicht passender Parent (z. B. ein UDP Socket) verbunden,
trennt das Device ihn und verbindet sich mit einem Gateway.

## Steuerung und Status

```mermaid
sequenceDiagram
    participant V as Device (Variable)
    participant G as Gateway
    participant D as Gerät

    V->>G: Request (Host, Path, Params)
    G->>D: GET /YamahaExtendedControl/v1/{Path}<br/>Header X-AppName, X-AppPort
    D-->>G: JSON
    G-->>V: Success + Daten

    Note over D,G: Die Header melden das Gateway ca. 10 Minuten<br/>für UDP-Events an, das Device erneuert alle 9 Minuten.
    D->>G: UDP-Event (Port 41100) über den UDP Socket
    G->>V: Event (Host, Buffer)
    V->>V: Variablen aktualisieren
```

Das Gateway prüft jeden Request: `Host` muss eine IP-Adresse sein, `Path`
darf nur Buchstaben, Ziffern, `_` und `/` enthalten.

### Befehle des Devices

| Aktion | API-Aufruf |
|---|---|
| Power | `main/setPower` (`on` / `standby`) |
| Mute | `main/setMute` |
| Volume | `main/setVolume` |
| State | `netusb/setPlayback` (`stop`, `pause`, `play`) |
| Previous / Next | `netusb/setPlayback` (`previous`, `next`) |
| Input | `main/setInput` |
| Favorite | `netusb/recallPreset` (`zone=main`, `num`) |
| Shuffle / Repeat | `netusb/toggleShuffle` / `netusb/toggleRepeat` |
| Zone 2–4: Power, Volume, Mute, Input | `<zone>/setPower`, `setVolume`, `setMute`, `setInput` |
| Sound Program, Sleep, Bass, Treble, Balance, Subwoofer, Dialogue, Schalter | `<zone>/setSoundProgram`, `setSleep`, `setToneControl`, `setBalance`, `setSubwooferVolume`, `setDialogueLevel`, `setDialogueLift`, `setDirect` usw. |
| Tuner Band / Preset | `tuner/setBand` / `tuner/recallPreset` |

### API-Katalog

`libs/YxcApi.php` beschreibt die Endpunkte der Yamaha Extended Control API (Basic, Rev. 2.00):
113 GET-Befehle für System, Zone, Tuner, Net/USB, CD und Clock mit Parametern, Typen,
Wertebereichen und Fehlertexten. Jeder Befehl des Devices (`SendCommand`) läuft durch
`YxcApi::Build`: Pflichtparameter, Enum-Werte, Bereiche und Muster werden geprüft, Booleans zu
`true` / `false` umgewandelt. Zonen-Befehle sind als `{zone}/…` hinterlegt.

Bewusst **nicht** im Katalog: POST-Befehle (das Gateway sendet nur GET), Netzwerk-Einstellungen
(WLAN, IP, MAC-Filter, Netzwerkname, AirPlay-PIN). Aus der System-Gruppe ist nur der Neustart enthalten.

Die Zonen-Variablen entstehen aus `system/getFeatures` (`zone[].func_list`, `range_step`,
`input_list`, `sound_program_list`); es gibt nur Variablen für Funktionen, die das Gerät meldet.

### Events

Die Geräte senden JSON mit `device_id` und den Abschnitten `main`, `zone2`–`zone4`, `tuner`, `netusb` und `dist`:

| Abschnitt | Auswirkung |
|---|---|
| `main`, `zone2`–`zone4` | Zonen-Variablen (Power, Volume, Mute, Input, Klang …); bei `status_updated` wird die Zone neu gelesen |
| `tuner` | bei `play_info_updated` Tuner-Anzeige neu lesen |
| `netusb` | Spielzeit, geänderte Wiedergabeinfo (Titel, Interpret, Album, Cover, State), Preset |
| `dist` | Änderung der Gruppen-Informationen |

Das Device verarbeitet nur Events, deren `device_id` zu seiner Instanz passt.

## Profile des Devices

| Profil | Quelle |
|---|---|
| `MUC_State`, `MUC_Mute`, `MUC_Previous`, `MUC_Next` | fest, beim Anlegen der Instanz |
| `MUC_Volume_<DeviceID>` | Bereich aus `system/getFeatures` (`range_step`) |
| `MUC_Input_<DeviceID>` | Eingänge aus `system/getFeatures` (Zone `main`, `input_list`) |
| `MUC_Favorite_<DeviceID>` | Anzahl aus `system/getFeatures` (`netusb.preset.num`) |
| `MUC_<Funktion>_<DeviceID>_<zone>` | Bereiche und Listen je Zone (Bass, Treble, Sound Program …) aus `system/getFeatures` |
| `MUC_Sleep` | fest (0, 30, 60, 90, 120 Minuten) |
| `MUC_TunerBand_<DeviceID>`, `MUC_TunerPreset_<DeviceID>` | aus `system/getFeatures` (`tuner`) |

Die gerätespezifischen Profile entstehen beim Setup kurz nach dem Anlegen. Der
Button **Reload Device Profiles** wiederholt das, falls das Gerät damals offline war.

## Ordnerstruktur

```
MusicCast/
├── MusicCastGateway/        Gateway (module.json, module.php, form.json)
├── MusicCastConfigurator/   Konfigurator
├── MusicCastDevice/         Gerät
├── libs/                    YxcApi.php (API-Katalog) und Composer-Abhängigkeiten
├── docs/                    diese Dokumentation
├── library.json
├── README.md
└── CHANGELOG.md
```
