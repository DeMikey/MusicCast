# MusicCast Device

Ein Yamaha MusicCast Gerät mit Variablen für Steuerung und Anzeige. Alle
Netzwerkzugriffe laufen über das **MusicCast Gateway** (Parent).

## Einrichtung

Am besten über den [Configurator](../MusicCastConfigurator/README.md) anlegen. Manuell
wird ein Device mit dem Gateway als Parent angelegt und folgende Einstellungen gesetzt:

| Einstellung | Pflicht | Beschreibung |
|---|---|---|
| Device ID | ja | ID des Geräts (`device_id` aus `system/getDeviceInfo`), ordnet die UDP-Events zu |
| Device IP Address | ja | IP-Adresse des Geräts |
| Device Name | ja | Anzeigename |
| Group ID | nein | Gruppen-ID für verknüpfte Geräte |
| Is Coordinator | nein | Gerät ist Koordinator seiner Gruppe |

Ports und Netzwerk-Interface werden im Gateway eingestellt.

## Ablauf nach dem Anlegen

Kurz nach dem Anlegen führt das Device ein Setup aus:

1. Liest `system/getFeatures` und erzeugt daraus die Profile für Volume, Input und Favoriten.
2. Prüft die Erreichbarkeit über das Gateway (`system/getDeviceInfo`) und gleicht die Device ID ab. Das meldet das Gateway auch für die UDP-Events an.
3. Liest den aktuellen Zustand (`main/getStatus`, `netusb/getPlayInfo`).

Die Anmeldung für Events wird alle 9 Minuten erneuert.

## Variablen

| Variable | Typ | Steuerbar | Beschreibung |
|---|---|---|---|
| Power | Boolean | ja | Ein / Standby (`~Switch`) |
| State | Integer | ja | 0 Stop, 1 Pause, 2 Play |
| Volume | Integer | ja | Bereich vom Gerät |
| Mute | Boolean | ja | Stummschaltung |
| Previous / Next | Integer | ja | Titel zurück / vor |
| Shuffle / Repeat | Boolean | ja | Umschalten |
| Input | Integer | ja | Eingang, Liste vom Gerät (Name = Input-ID, z. B. `net_radio`) |
| Favorite | Integer | ja | Preset, 0-basiert (Favorite 1 = Preset 1 auf dem Gerät) |
| Title, Artist, Album | String | nein | aktuelle Wiedergabe |
| Cover | String (HTML) | nein | Albumcover, vom Gerät geladen |
| Play Time | String | nein | Spielzeit |
| Group Name | String | nein | Gruppenname |

Befehle im Detail: [Architektur](../docs/ARCHITEKTUR.md#befehle-des-devices).

## Koordinator und Slaves

- Ein **Koordinator** kann alle Variablen steuern.
- Ein **Slave** kann nur Power, Mute und Volume steuern.
- Nur beim Koordinator werden die Wiedergabe-Informationen (Titel, Interpret usw.) aktualisiert. Bei ausgeschaltetem Koordinator werden alle Variablen außer Power ausgeblendet.

## Öffentliche Funktionen

| Funktion | Beschreibung |
|---|---|
| `MUC_subscribeDevice($id)` | prüft das Gerät und meldet das Gateway für Events an (läuft alle 9 Minuten per Timer) |
| `MUC_updateSpeakerIP($id)` | prüft die Erreichbarkeit unter der eingestellten IP |
| `MUC_RefreshStatus($id)` | liest den aktuellen Zustand vom Gerät |
| `MUC_DeviceSetup($id)` | liest die Gerätefunktionen neu und erstellt die Profile |

Die Buttons im Formular rufen dieselben Funktionen auf.

## Status

| Code | Bedeutung |
|---|---|
| 102 | Gerät erreichbar |
| 104 | Gerät nicht erreichbar |
| 201 | Konfigurationsfehler (Pflichtfeld fehlt) |

Probleme: siehe [Fehlersuche](../docs/FEHLERSUCHE.md).
