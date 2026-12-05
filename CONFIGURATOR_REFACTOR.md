# MusicCast Configurator Refactor - Detaillierte Dokumentation

## 🎯 Überblick

Das **MusicCastConfigurator Modul** wurde komplett neu geschrieben, um ein professionelles Configurator-Modul (Typ 2 in IPS) zu werden mit:
- 🔍 Automatischer Netzwerk-Erkennung von Yamaha MusicCast Geräten
- 🖥️ Manuellem IP-Fallback, wenn Auto-Discovery fehlschlägt
- 🎛️ Bereitstellung von MusicCast Commands über API

---

## 🔄 Was hat sich geändert?

### ❌ VORHER - Probleme:

```
❌ Identischer Code wie MusicCastSocket Modul
❌ Falsche Klassen-Bezeichnung (IPSMusicCast statt MusicCastConfigurator)
❌ Falsche Modul-ID (gleich wie Socket-Modul)
❌ Keine echte Configurator-Funktionalität
❌ Hardcodierte Werte
❌ Schlechte Fehlerbehandlung
❌ exit(1) statt korrektem Error-Handling
❌ Keine Logging-Struktur
```

### ✅ NACHHER - Lösung:

```
✅ Echtes Configurator-Modul (Type 2)
✅ Klasse: MusicCastConfigurator
✅ Eindeutige Modul-ID
✅ Echte Discovery & Command-Funktionalität
✅ Vollständig konfigurierbar
✅ Robuste Fehlerbehandlung
✅ Korrektes Exception-Handling
✅ Strukturiertes Logging
✅ CURL-basierte API-Integration
✅ Timer für regelmäßige Erkennung
```

---

## 📋 Klassen-Struktur

### MusicCastConfigurator Class

```php
class MusicCastConfigurator extends IPSModule
{
    // API-Konstanten
    private const MUSICCAST_API_PORT = 5005;
    private const MUSICCAST_API_TIMEOUT = 5;
    private const DISCOVERY_TIMEOUT = 10;
    
    // MusicCast Commands
    private const COMMANDS = [
        'playback_play' => '/YamahaExtendedControl/v1/playback/play',
        'playback_stop' => '/YamahaExtendedControl/v1/playback/stop',
        'playback_pause' => '/YamahaExtendedControl/v1/playback/pause',
        'playback_previous' => '/YamahaExtendedControl/v1/playback/previous',
        'playback_next' => '/YamahaExtendedControl/v1/playback/next',
        'volume' => '/YamahaExtendedControl/v1/main/setVolume',
        'mute' => '/YamahaExtendedControl/v1/main/setMute',
    ];
}
```

---

## 🔧 Eigenschaften (Properties)

| Property | Typ | Standard | Beschreibung |
|----------|-----|---------|------------|
| `NetworkInterface` | Integer | 0 | Zu verwendendes Netzwerk-Interface |
| `ManualDeviceIP` | String | "" | Manuelle Device IP-Adresse (Fallback) |
| `UseManualIP` | Boolean | false | Manuellen Modus aktivieren |

---

## 📌 Öffentliche Methoden

### `DiscoverDevices()`

**Zweck:** Erkennt verfügbare MusicCast Devices im Netzwerk  
**Parameter:** Keine  
**Rückgabe:** void  
**Logging:** Meldungen beim erfolg/Fehler  

**Verhalten:**
1. Prüft `UseManualIP` Einstellung
2. Wenn manuell: Versucht manuelle IP
3. Wenn automatisch: Führt Netzwerk-Scan durch
4. Ruft Device-Infos für jedes gefundene Gerät ab
5. Aktualisiert Configurator-Werte
6. Setzt Status (102 = Geräte gefunden, 104 = Keine gefunden)

**Beispiel:**
```php
// Automatisch durch Timer alle 60 Sekunden
$this->RegisterTimer('DiscoverDevices', 60000, 'MUCFG_DiscoverDevices($_IPS[\'TARGET\']);');

// Oder manuell über UI-Button:
// MUCFG_DiscoverDevices($id);
```

### `ExecuteCommand(string $ip, string $command, array $params = [])`

**Zweck:** Führt MusicCast Commands auf einem Device aus  
**Parameter:**
- `$ip` - IP-Adresse des Geräts
- `$command` - Command-Name (siehe Konstanten)
- `$params` - Array mit Query-Parametern (z.B. Volume-Wert)

**Rückgabe:** bool|array (Erfolg oder Daten)

**Verfügbare Commands:**
```php
'playback_play'      // Wiedergabe starten
'playback_stop'      // Wiedergabe stoppen
'playback_pause'     // Pausieren
'playback_previous'  // Zurück
'playback_next'      // Weiter
'volume'             // Lautstärke setzen
'mute'               // Stummschalten
```

**Beispiel:**
```php
// Play starten
$configurator->ExecuteCommand('192.168.1.10', 'playback_play');

// Lautstärke setzen
$configurator->ExecuteCommand('192.168.1.10', 'volume', ['volume' => 50]);

// Stummschalten
$configurator->ExecuteCommand('192.168.1.10', 'mute', ['enable' => true]);
```

---

## 🔐 Private Methoden

### `DiscoverDevicesInNetwork()`
Verwendet MusicCast\Network für SSDP-basierte Erkennung

### `GetDeviceInfo(string $ip)`
Ruft über HTTP-API Device-Informationen ab:
```json
{
    "ip": "192.168.1.10",
    "name": "Livingroom Speaker",
    "model": "WXC-50",
    "uuid": "device-uuid-123",
    "api_version": "1.0"
}
```

### `UpdateConfiguratorValues(array $devices)`
Aktualisiert Configurator-Liste für UI

### `FindInstanceByIP(string $ip)`
Findet bestehende Device-Instanzen

### `GetObjectProperty($obj, string $property)`
Reflections-Pattern für Zugriff auf geschützte Eigenschaften

---

## 🌐 MusicCast API Integration

### Endpoints

Die folgenden Yamaha MusicCast Extended Control API Endpoints werden verwendet:

```
System Info:
  GET http://{ip}:5005/YamahaExtendedControl/v1/system/getSystemInformation

Playback:
  GET http://{ip}:5005/YamahaExtendedControl/v1/playback/play
  GET http://{ip}:5005/YamahaExtendedControl/v1/playback/stop
  GET http://{ip}:5005/YamahaExtendedControl/v1/playback/pause
  GET http://{ip}:5005/YamahaExtendedControl/v1/playback/previous
  GET http://{ip}:5005/YamahaExtendedControl/v1/playback/next

Lautstärke:
  GET http://{ip}:5005/YamahaExtendedControl/v1/main/setVolume?volume={value}
  GET http://{ip}:5005/YamahaExtendedControl/v1/main/setMute?enable={true|false}
```

### Timeout-Einstellungen

```php
private const MUSICCAST_API_PORT = 5005;        // Standard MusicCast Port
private const MUSICCAST_API_TIMEOUT = 5;        // 5 Sekunden pro API-Call
private const DISCOVERY_TIMEOUT = 10;           // 10 Sekunden für Discovery
```

---

## 🎮 Discovery-Modi

### Modus 1: Automatische Netzwerk-Erkennung (Standard)

**Aktivierung:** `UseManualIP = false`

**Prozess:**
1. Verwendet MusicCast\Network::getSpeakers()
2. Führt SSDP-basierte Erkennung durch
3. Testet jeden gefundenen Host via HTTP-API
4. Sammelt Device-Informationen

**Vorteil:** Automatisch, keine manuelle Konfiguration nötig

### Modus 2: Manuelle IP-Eingabe (Fallback)

**Aktivierung:** `UseManualIP = true` + `ManualDeviceIP = "192.168.x.x"`

**Prozess:**
1. Versucht direkte Verbindung zu manuelle IP
2. Ruft Device-Info ab
3. Aktualisiert Configurator-Liste

**Vorteil:** Funktioniert auch wenn Discovery fehlschlägt
**Validierung:** IP-Adress-Regex in Form

---

## 📊 Configurator-Werte

Die UI zeigt folgende Spalten:

| Spalte | Datentyp | Beschreibung |
|--------|----------|------------|
| InstanceID | Integer | ID bestehender Instanz (0 = neu) |
| IP | String | Device IP-Adresse |
| Name | String | Geräte-Name |
| Model | String | Geräte-Modell |
| UUID | String | Eindeutige Geräte-ID |
| APIVersion | String | MusicCast API-Version |

---

## ⏱️ Timer-basierte Erkennung

```php
$this->RegisterTimer('DiscoverDevices', 60000, 'MUCFG_DiscoverDevices($_IPS[\'TARGET\']);');
```

**Verhalten:**
- Interval: 60 Sekunden (konfigurierbar)
- Automatische Erkennung im Hintergrund
- Aktualisiert Configurator-Liste
- Warnt bei Fehlern im Log

**Deaktivierung:**
- In `Destroy()`: `$this->KillTimer('DiscoverDevices');`

---

## 🔄 Lebenszyklus

### Create()
- Registriert Properties
- Erstellt Timer für regelmäßige Erkennung

### ApplyChanges()
- Validiert manuelle IP (wenn aktiviert)
- Setzt Status auf 102 (aktiv)
- Startet Discovery-Timer

### Destroy()
- Löscht Timer
- Cleanup

---

## 📝 Logging-Format

Alle Meldungen folgen strukturiertem Format:

```
IPS_LogMessage("MusicCast", "[ERROR] ...")     // Fehler
IPS_LogMessage("MusicCast", "[WARNUNG] ...")   // Warnung
IPS_LogMessage("MusicCast", "[INFO] ...")      // Info
```

**Beispiele:**
```
[INFO] Netzwerk-Scan abgeschlossen
[INFO] 2 MusicCast Device(s) gefunden
[WARNING] Keine MusicCast Devices gefunden
[WARNING] SSDP Discovery fehlgeschlagen: ...
[ERROR] Fehler bei der Geräte-Erkennung: ...
[ERROR] Command playback_play fehlgeschlagen (HTTP 404)
[INFO] Command playback_play ausgeführt auf 192.168.1.10
```

---

## 🛡️ Fehlerbehandlung

### Try-Catch Blöcke in:
- `DiscoverDevices()` - Haupt-Discovery-Prozess
- `DiscoverDevicesInNetwork()` - SSDP-Erkennung
- `GetDeviceInfo()` - Device-Info-Abruf
- `ExecuteCommand()` - Command-Ausführung

### CURL Error-Handling:
- HTTP-Status-Code Validierung
- Timeout-Behandlung
- JSON-Parse Validierung
- Exception-Wrapping mit Logging

---

## 🚀 Verwendungsbeispiele

### Beispiel 1: Automatische Erkennung

```php
// In IPS WebFront Form
// User klickt "Jetzt scannen" Button
// Ruft auf: MUCFG_DiscoverDevices($id);
// 
// Modul:
// 1. Prüft UseManualIP (false = automatisch)
// 2. Führt SSDP-Discovery durch
// 3. Zeigt gefundene Devices in Liste
```

### Beispiel 2: Manuelle IP

```php
// User aktiviert "UseManualIP"
// Gibt IP "192.168.1.50" ein
// Klickt "Jetzt scannen"
// 
// Modul:
// 1. Versucht http://192.168.1.50:5005/...
// 2. Ruft Device-Info ab
// 3. Zeigt Gerät in Liste
```

### Beispiel 3: Commands ausführen (von Device-Instanz)

```php
// In MusicCast Device Instanz:
$configurator = IPS_GetInstance(GetParentId());
$configuratorId = $configurator['ConnectionID'];

// Play-Command
IPS_CallFunctionEx(['target' => $configuratorId, 'function' => 'ExecuteCommand'], 
    ['192.168.1.10', 'playback_play', []]);

// Volume setzen
IPS_CallFunctionEx(['target' => $configuratorId, 'function' => 'ExecuteCommand'], 
    ['192.168.1.10', 'volume', ['volume' => 75]]);
```

---

## 📊 Status-Codes

| Code | Icon | Beschreibung |
|------|------|------------|
| 102 | ✅ active | Geräte gefunden, Modul aktiv |
| 104 | ❌ inactive | Keine Geräte gefunden, Fehler aufgetreten |

---

## 🔍 Debugging

### Nachrichtenprotokoll überwachen:
```
Kategorie: MusicCast
Filter: [INFO], [WARNING], [ERROR]
```

### Häufige Probleme:

**Problem:** "Keine MusicCast Devices gefunden"
- ✓ Netzwerk-Interface korrekt?
- ✓ Devices im gleichen Netz?
- ✓ Port 5005 erreichbar?
- ✓ MusicCast Extended Control aktiviert?

**Problem:** "HTTP Fehler 404"
- ✓ Device IP korrekt?
- ✓ Port 5005 erreichbar?
- ✓ Command existiert?

**Problem:** "Timeout bei Device-Erkennung"
- ✓ Netzwerk stabil?
- ✓ Device online?
- ✓ Firewall blockiert Port 5005?

---

## 🎯 Zukünftige Erweiterungen (Backlog)

- [ ] Erweiterte Command-Liste (Equalizer, Input-Quellen, etc.)
- [ ] WebSocket-Support für Echtzeit-Updates
- [ ] Caching der Device-Liste
- [ ] mDNS-basierte Discovery
- [ ] Device-Gruppen-Verwaltung
- [ ] Multi-Language-Support
- [ ] Unit-Tests

---

## 📋 Checkliste für Integration

- [ ] MusicCastConfigurator Modul installiert
- [ ] MusicCastSocket Modul aktualisiert (vorige Refactor)
- [ ] MusicCast Device Modul existiert (nicht in dieser Refactor)
- [ ] Netzwerk-Interface ID konfiguriert
- [ ] Discovery getestet
- [ ] Commands getestet
- [ ] Logging überprüft

---

**Version:** 2.0  
**Erstellungsdatum:** 4. Dezember 2026  
**Status:** Production Ready ✅
