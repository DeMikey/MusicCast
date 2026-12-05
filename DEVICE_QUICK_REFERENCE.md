# IPSMusicCastDevice - Quick Reference

## 🎯 Schnelle Übersicht

```mermaid
graph TD
    A["IPSMusicCastDevice Modul"] --> B["Properties<br/>DeviceID, Host, Name, etc"]
    A --> C["Variables<br/>Power, Volume, State, etc"]
    A --> D["Data Flow"]
    
    D --> E["ReceiveData<br/>from UDP Socket"]
    E --> F["ProcessBufferData<br/>main/netusb/dist"]
    F --> G["Update Variables"]
    
    C --> H["User Action"]
    H --> I["RequestAction"]
    I --> J["Coordinator vs Slave"]
    J --> K["SetPower/SetVolume/etc"]
```

---

## 📋 Properties

| Property | Typ | Required | Beschreibung |
|----------|-----|----------|--------------|
| `DeviceID` | String | ✅ Ja | Eindeutige Geräte-ID (z.B. `ABC123XYZ`) |
| `Host` | String | ✅ Ja | IP-Adresse des Geräts (z.B. `192.168.1.100`) |
| `Name` | String | ✅ Ja | Display-Name (z.B. `Wohnzimmer`) |
| `GroupID` | String | ❌ Nein | Gruppen-ID für Multi-Room |
| `Coordinator` | Boolean | ❌ Nein | Ist das Gerät Coordinator? |
| `NetworkInterface` | Integer | ❌ Nein | Interface-Index (0-10) |

---

## 📊 Variables

### Control Variables (mit Action)

| Variable | Typ | Profil | Beschreibung |
|----------|-----|--------|--------------|
| `Power` | Boolean | `~Switch` | Ein/Aus |
| `Volume` | Integer | `MUC_Volume` | Lautstärke 0-60 |
| `Mute` | Boolean | `MUC_Mute` | Ton an/aus |
| `State` | Integer | `MUC_State` | 201=Stop, 202=Play, 203=Pause |
| `Previous` | Integer | `MUC_Previous` | Vorheriger Track (Button) |
| `Next` | Integer | `MUC_Next` | Nächster Track (Button) |
| `Input` | Integer | - | Input-Quelle |
| `Favorite` | Integer | - | Favorit/Preset |

### Info Variables (Read-Only)

| Variable | Typ | Beschreibung |
|----------|-----|--------------|
| `GroupName` | String | Name der Multi-Room-Gruppe |
| `Playtime` | String | Aktuelle Spielzeit (HH:MM:SS) |
| `Title` | String | Track-Titel |
| `Artist` | String | Künstler |
| `Album` | String | Album-Name |
| `AlbumArt` | String | Cover-Art (HTML) |
| `Shuffle` | Boolean | Shuffle ein/aus |
| `Repeat` | Boolean | Repeat ein/aus |

---

## 🔄 Datenfluss

```mermaid
sequenceDiagram
    participant UDP Socket
    participant IPSMusicCastDevice
    participant Symcon Variable
    
    UDP Socket->>IPSMusicCastDevice: ReceiveData(JSON)
    IPSMusicCastDevice->>IPSMusicCastDevice: ProcessBufferData()
    IPSMusicCastDevice->>IPSMusicCastDevice: ProcessMainSection()
    IPSMusicCastDevice->>Symcon Variable: SetValue('Mute', true)
    IPSMusicCastDevice->>Symcon Variable: SetValue('Volume', 50)
```

---

## 🎮 Action-Handling

### Coordinator Actions

```
Power ─→ SetPower()
Mute ─→ SetMute()
Volume ─→ SetVolume()
State ─→ SetPlaybackState()
Input ─→ SetInput()
Previous ─→ PlayPrevious()
Next ─→ PlayNext()
Shuffle ─→ ToggleShuffle()
Repeat ─→ ToggleRepeat()
Favorite ─→ PlayFavorite()
```

### Slave Actions (limitiert)

```
Power ─→ SetPower()
Mute ─→ SetMute()
Volume ─→ SetVolume()
❌ Alle anderen Funktionen blockiert
```

---

## 🔐 Error Handling

```
Try
  ├─ ValidateProperties()
  ├─ ProcessBufferData()
  └─ RequestAction()
│
Catch Exception
  ├─ LogError("[ERROR] ...")
  ├─ SetStatus(201) ← Fehler-Status
  └─ Continue (kein Crash!)
```

**Wichtig:** ❌ Kein `exit(1)` mehr! Alles wird geloggt.

---

## 📋 Status Codes

```
102 = Online    ✅ Grün
104 = Offline   ❌ Rot
201 = Error     ⚠️ Orange
```

---

## 🔧 Häufige Probleme

### Problem: Device antwortet nicht
```php
// 1. IP prüfen
MUC_updateSpeakerIP($id);

// 2. Device online?
// Status sollte 102 sein, wenn online

// 3. Logs prüfen
// Suche nach "[ERROR]" in Symcon Logs
```

### Problem: Favoriten funktionieren nicht
```php
// 1. Favorit-Profile erstellen
// MUC_Favorite_[DeviceID] muss existieren

// 2. Device Setup durchführen
MUC_DeviceSetup($id);

// 3. Logs prüfen
// Profile werden beim Setup erstellt
```

### Problem: Coordinator/Slave falsch erkannt
```php
// updateCoordinatorStatus() aufrufen
// Prüft aktuellen Status des Devices

// Oder manuell setzen:
IPS_SetProperty($id, 'Coordinator', true);
IPS_ApplyChanges($id);
```

---

## 💾 Cache Management

```
Temp-Verzeichnis: sys_get_temp_dir() / musiccast
Wird geleert bei: updateSpeakerIP()
Sichere Löschung: DeleteFilesRecursive() mit Limit
Max. Rekursions-Tiefe: 10 Ebenen
```

---

## 🎓 Wichtige Methoden

### Public (von außen nutzbar)

```php
subscribeDevice()           // Device-Subscription erneuern
updateSpeakerIP()           // IP prüfen & aktualisieren
playInfoUpdated()           // Track-Info aktualisieren
signalInfoUpdated()         // Zustand aktualisieren
updateCoordinatorStatus()   // Rolle prüfen
DeviceSetup()               // Initial-Setup
RequestAction($ident, $value)  // User-Action
ReceiveData($JSONString)    // Data vom Socket
```

### Protected (interne Hilfsmethoden)

```php
GetVariableValueName()      // Name vom Profil
GetVariableIntegerByName()  // Index vom Profil
LogError/Warning/Message()  // Strukturiertes Logging
```

---

## 🚀 Setup-Schritte

### 1. Device hinzufügen

```php
// In Symcon:
// + Instanz → IPSMusicCastDevice

// Properties ausfüllen:
DeviceID:  "ABCD1234567"     // Von Device auslesen
Host:      "192.168.1.100"   // IP-Adresse
Name:      "Wohnzimmer"      // Display-Name
Coordinator: true/false      // Prüfen!
```

### 2. Device konfigurieren

```php
// Automatisch nach ApplyChanges:
// - Timer werden gestartet
// - Profile werden erstellt
// - Device wird geprüft
```

### 3. Device abfragen

```php
// Nach ~2 Sekunden:
MUC_subscribeDevice($id);
MUC_updateSpeakerIP($id);
```

### 4. Variablen steuern

```php
// Jetzt sollten alle Variablen funktionieren:
SetValue($this->GetIDForIdent('Power'), true);
SetValue($this->GetIDForIdent('Volume'), 50);
```

---

## 📊 Logging Format

```
[ERROR]   Schwerwiegende Fehler
[WARNING] Warnungen (recoverable)
[INFO]    Info-Meldungen

Format:
MUC-Device [Name]: [Level] Message
```

**Beispiele:**
```
MUC-Device [Wohnzimmer]: [INFO] Device online
MUC-Device [Wohnzimmer]: [ERROR] Device offline
MUC-Device [Wohnzimmer]: [WARNING] IP changed
```

---

## 🔗 Abhängigkeiten

| Komponente | Rolle |
|-----------|-------|
| UDP Socket (`{82347F20...}`) | Parent-Verbindung |
| MUC_Mute Profile | Global |
| MUC_Volume Profile | Global |
| MUC_State Profile | Global |
| MUC_Previous Profile | Global |
| MUC_Next Profile | Global |
| MUC_Input_[DeviceID] | Dynamisch |
| MUC_Favorite_[DeviceID] | Dynamisch |

---

## ✅ Checkliste für Production

- [ ] Device-IP ist statisch oder reserviert
- [ ] DeviceID korrekt kopiert
- [ ] Device Name aussagekräftig
- [ ] Coordinator-Einstellung korrekt
- [ ] UDP Socket Parent existiert
- [ ] Status ist 102 (Online)
- [ ] Variablen updaten (ReceiveData funktioniert)
- [ ] Actions funktionieren (SetValue ist erfolgreich)
- [ ] Logs sind sauber (keine Errors)

---

**Last Update:** 2026-12-04  
**Version:** 2.0 (Refactored)  
**Status:** ✅ Production Ready
