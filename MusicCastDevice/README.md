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

1. Liest `system/getFeatures` und erzeugt daraus die Profile für Volume und Input.
2. Liest `netusb/getPresetInfo` und erzeugt daraus die Auswahlliste für Favorite (Name des Presets, sonst „Favorite N“). Die Liste wird bei `preset_info_updated` neu geladen.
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
| Favorite | Integer | ja | Auswahlbox mit den Presets des Geräts, 0-basiert (Index 0 = Preset 1) |
| Playlist | Integer | ja | Auswahlbox mit den MusicCast-Playlists (5 Bänke, 0-basiert). Nur vorhanden, wenn das Gerät `mc_playlist` meldet. Start spielt die Bank ab |
| Title, Artist, Album | String | nein | aktuelle Wiedergabe |
| Cover | String (HTML) | nein | Albumcover, vom Gerät geladen |
| Play Time | String | nein | Spielzeit |
| Group Name | String | nein | Gruppenname |

Befehle im Detail: [Architektur](../docs/ARCHITEKTUR.md#befehle-des-devices).

### Zusätzliche Variablen je Zone

Aus `system/getFeatures` legt das Device für jede Zone (`main`, `zone2` bis `zone4`) nur die
Variablen an, die das Gerät dort unterstützt. Zonen außer Main haben das Präfix „Zone N“
(z. B. „Zone 2 Volume“, Ident `Zone2_Volume`). Für Zone 2–4 gibt es zusätzlich Power, Volume,
Mute und Input.

| Variable | Typ | Beschreibung |
|---|---|---|
| Sound Program | Integer | Klangprogramm (Liste vom Gerät) |
| Sleep Timer | Integer | 0, 30, 60, 90, 120 Minuten |
| Bass, Treble | Integer | Klangregelung (wirkt nur im Tone-Mode „manual“) |
| Balance | Integer | Balance |
| Subwoofer Volume | Integer | Subwoofer-Lautstärke |
| Dialogue Level, Dialogue Lift | Integer | Dialog-Einstellungen |
| Direct, Pure Direct, Enhancer, Clear Voice, Bass Extension, 3D Surround | Boolean | Schalter |

### Tuner

Hat das Gerät einen Tuner, gibt es **Tuner Band** (AM/FM/DAB) und **Tuner Preset** (Presets ab 1,
0 = keins) zum Steuern sowie **Tuner Frequency** und **Tuner Station** (RDS bzw. DAB-Sender) zur Anzeige.

## Koordinator und Slaves

- Ein **Koordinator** kann alle Variablen steuern.
- Ein **Slave** steuert Power, Mute und Volume direkt. Wiedergabe (State, Previous, Next), Shuffle, Repeat, Favorite und Input werden an den Koordinator der Gruppe weitergeleitet. Der Koordinator wird über die `group_id` gefunden (Instanzen mit gleicher Gruppe und Rolle `server`). Ist kein Koordinator in Symcon vorhanden oder das Gerät in keiner Gruppe, wird der Befehl direkt am Gerät ausgeführt.
- Die Wiedergabe-Informationen (Titel, Interpret usw.) werden bei allen Geräten aktualisiert. Bei ausgeschaltetem Koordinator werden alle Variablen außer Power ausgeblendet.

## Öffentliche Funktionen

| Funktion | Beschreibung |
|---|---|
| `MUC_subscribeDevice($id)` | prüft das Gerät und meldet das Gateway für Events an (läuft alle 9 Minuten per Timer) |
| `MUC_updateSpeakerIP($id)` | prüft die Erreichbarkeit unter der eingestellten IP |
| `MUC_RefreshStatus($id)` | liest den aktuellen Zustand vom Gerät |
| `MUC_DeviceSetup($id)` | liest die Gerätefunktionen neu und erstellt die Profile |

Die Buttons im Formular rufen dieselben Funktionen auf.

### Befehle der Yamaha Extended Control API

`MUC_SendRequest` schickt jeden Befehl aus dem Katalog [libs/YxcApi.php](../libs/YxcApi.php)
(113 GET-Endpunkte der Basic-Spezifikation: System, Zone, Tuner, Net/USB, CD, Clock). Pfad und
Parameter werden vor dem Senden geprüft (Pflichtparameter, Werte, Bereiche). Fehlercodes des Geräts
werden im Log als Text ausgegeben.

```php
// Rückgabe: Antwort des Geräts als Array, bei Fehler false
$status = MUC_SendRequest($id, 'main/getStatus');
MUC_SendRequest($id, 'main/setSoundProgram', ['program' => 'straight']);
// Zonen-Vorlage: {zone} wird durch den Parameter zone ersetzt
MUC_SendRequest($id, '{zone}/setMute', ['zone' => 'zone2', 'enable' => true]);
```

Komfortfunktionen (alle liefern `true` bei Erfolg, `false` bei Fehler):

| Funktion | Beschreibung |
|---|---|
| `MUC_GetDeviceFeatures($id)` | `system/getFeatures` |
| `MUC_GetZoneStatus($id, $zone)` | `<zone>/getStatus` |
| `MUC_SetZonePower($id, $zone, $on)` | Zone ein / Standby |
| `MUC_SetZoneVolume($id, $zone, $volume, $step)` | Lautstärke als Zahl oder `'up'` / `'down'` (mit `$step`) |
| `MUC_SetZoneMute($id, $zone, $mute)` | Stummschaltung |
| `MUC_SetZoneInput($id, $zone, $input)` | Eingang (Input-ID, z. B. `'net_radio'`) |
| `MUC_SetSoundProgram($id, $zone, $program)` | Klangprogramm |
| `MUC_SetSleep($id, $zone, $minutes)` | Sleep-Timer (0, 30, 60, 90, 120) |
| `MUC_SetToneControl($id, $zone, $bass, $treble, $mode)` | Klangregelung |
| `MUC_SetZoneSwitch($id, $zone, $feature, $enable)` | `direct`, `pure_direct`, `enhancer`, `clear_voice`, `bass_extension`, `surround_3d`, `contents_display` |
| `MUC_RecallScene($id, $zone, $scene)` | Szene abrufen |
| `MUC_ControlCursor($id, $zone, $cursor)` / `MUC_ControlMenu($id, $zone, $menu)` | Menüsteuerung |
| `MUC_TunerSetBand($id, $band)` | Tuner-Band |
| `MUC_TunerSetFrequency($id, $band, $tuning, $frequency)` | Frequenz / Suchlauf |
| `MUC_TunerRecallPreset($id, $zone, $band, $number)` | Tuner-Preset |
| `MUC_NetUsbPlayback($id, $playback)` | Wiedergabe-Steuerung |
| `MUC_NetUsbSetRepeat($id, $mode)` / `MUC_NetUsbSetShuffle($id, $mode)` | Repeat / Shuffle |
| `MUC_NetUsbRecallPreset($id, $zone, $number)` | Net/USB-Preset |
| `MUC_RequestNetworkReboot($id)` / `MUC_RequestSystemReboot($id)` | Neustart des Netzwerks / Geräts |

**Nicht enthalten:** POST-Befehle (Namen setzen, Suche, Alarm), Netzwerk-Einstellungen
(WLAN, IP, MAC-Filter, Netzwerkname, AirPlay-PIN). Das Gateway sendet nur GET-Requests.
`netusb/getListInfo` blockiert das Gerät bis zu 30 Sekunden.

## Visualisierung

Das Device stellt eine HTML-Kachel bereit (Symcon ab 7.1, HTML-SDK). Sie zeigt Power, Cover, Titel, Künstler und Album, Lautstärke, Eingang, Favoriten und (falls vorhanden) Playlists. Bedienbar sind Power, Zurück, Play/Pause, Weiter, Stumm, Shuffle, Repeat, Lautstärke, Eingang, Favorit und Playlist. Ist die Kachel hoch genug (ab 280 px), erscheinen zusätzlich Gruppe, Klang, Sleep, Bass und Höhen. Die Bedienelemente rufen `RequestAction` auf, der Zustand wird nach jedem Geräte-Event und jeder Aktion neu an die Kachel gesendet. Die Dateien liegen in `module.html` und `module.php` (`GetVisualizationTile`).

## Status

| Code | Bedeutung |
|---|---|
| 102 | Gerät erreichbar |
| 104 | Gerät nicht erreichbar |
| 201 | Konfigurationsfehler (Pflichtfeld fehlt) |

Probleme: siehe [Fehlersuche](../docs/FEHLERSUCHE.md).
