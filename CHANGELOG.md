# Änderungen

## 2.0

Die Module wurden neu aufgebaut. Statt einzelner Module mit jeweils eigener
Netzwerkanbindung gibt es jetzt ein zentrales Gateway.

### Neu

- **HTML-Kachel** für MusicCast Device (Symcon HTML-SDK): Cover, Titel, Lautstärke, Eingang, Favoriten, Power, Wiedergabe und Stumm/Shuffle/Repeat.
- **MusicCast Gateway** (aus dem früheren Configurator hervorgegangen): Discovery per SSDP, HTTP-Requests für die Devices, Empfang der UDP-Events über einen automatisch angelegten und vorkonfigurierten UDP Socket.
- **MusicCast Configurator** als echter Instanz-Konfigurator: zeigt die vom Gateway gefundenen Geräte und legt Device-Instanzen an.
- **Steuerung im Device** über die Yamaha Extended Control API: Power, Mute, Volume, Wiedergabe, Previous/Next, Input, Favoriten, Shuffle, Repeat. Slaves leiten Wiedergabe, Input, Favoriten, Shuffle und Repeat an den Gruppen-Koordinator weiter.
- **API-Katalog** `libs/YxcApi.php` nach der Yamaha Extended Control API Spec (Basic, Rev. 2.00): 113 GET-Endpunkte mit Parameterprüfung und Fehlertexten.
- **`MUC_SendRequest`** und Komfortfunktionen (Zonen, Klang, Tuner, Net/USB, Neustart) im Device.
- **Zonen 2–4** und zusätzliche Zonen-Variablen: Sound Program, Sleep Timer, Bass, Treble, Balance, Subwoofer, Dialogue Level/Lift, Direct, Pure Direct, Enhancer, Clear Voice, Bass Extension, 3D Surround.
- **Tuner-Variablen**: Band, Preset, Frequenz, Sender.
- **Echtzeit-Updates** per UDP (Port 41100) statt Abfragen.
- **Geräte-Profile** aus `system/getFeatures`: Lautstärkebereich, Eingänge und Anzahl der Favoriten kommen vom Gerät.
- **MusicCast-Playlists** (Variable `Playlist`): Namen aus `netusb/getMcPlaylistName`, Start über `netusb/manageMcPlaylist`. Die Auswahl erscheint in der Kachel nur, wenn das Gerät `mc_playlist` unterstützt.
- **Variablen sichtbar:** Das Device blendet Variablen nicht mehr automatisch aus (Gerät aus, kein Koordinator, Eingang ohne Radio). Beim Übernehmen werden alle Variablen eingeblendet.: Mute, Shuffle, Repeat und Power als Icons, Power grün (ein) / rot (aus), größere Auswahlfelder für Touch, erweiterte Zeile ab 280 px Höhe (Sleep).
- **Slave-Fallback**: Ist ein Gerät keiner Gruppe zugeordnet, werden Befehle direkt am Gerät ausgeführt. Die Gruppen-Suche läuft live über `dist/getDistributionInfo`.
- **Netzwerk-Interface** wird im Gateway nach IP-Adresse ausgewählt.
- **HTTP-Port** konfigurierbar (Standard 80).

### Geändert

- `IPSMusicCastDevice` heißt jetzt **MusicCast Device** (GUID und Präfix `MUC` unverändert).
- Das Device hängt am Gateway, nicht mehr an einem UDP Socket. Einstellungen für Port, Notification-Port und Netzwerk-Interface gibt es nur noch im Gateway.
- Die Discovery prüft jede antwortende IP per HTTP (`system/getDeviceInfo`) und listet nur MusicCast Geräte.
- Das Gateway bleibt auch ohne gefundene Geräte aktiv.

### Entfernt

- Module **IPSMusicCast** und **MusicCastSocket** (ersetzt durch das Gateway).
- Manuelles Fallback (feste Geräte-IP) und Scan-Button im Gateway. Gescannt wird über den Configurator.
- Eigener UDP-Listener im Device.
- Die bisherigen Refactoring-Berichte und Hilfsdokumente. Sie sind in der Git-Historie weiterhin vorhanden.

### Behoben

- Ungültige IP-Symcon-Funktionen und Konstanten (`IPS_SetConfigurationValues`, `KillTimer`, `IP_ADD_MEMBERSHIP`), `LogMessage`-Signaturen.
- Multicast-Join (Fehler 22) mit `MCAST_JOIN_GROUP`.
- `RequestAction` im Device warf bei jeder Aktion einen Fehler.
- Profile `MUC_State`, `MUC_Mute`, `MUC_Previous`, `MUC_Next` und `MUC_Volume` wurden nie angelegt.
- Wiedergabe-Variablen (GroupName, State, Shuffle, Repeat, Favorite, Title, Artist, Album, Cover) wurden nur aktualisiert, wenn das Device als Koordinator eingerichtet war.
- Favorit zeigte nur "Favorit 1 - 40". Die Auswahl listet jetzt die Favoriten des Geräts (`netusb/getPresetInfo`).

### Hinweis zum Umstieg

Alte Instanzen (Configurator als Splitter, Device mit UDP Socket als Parent) müssen
neu angelegt werden, weil sich die Datenverbindungen (GUIDs) geändert haben.
Reihenfolge: Gateway, Configurator, Devices.

## 1.0

Erste Version von [mistljo/IPSMusicCast](https://github.com/mistljo/IPSMusicCast).
