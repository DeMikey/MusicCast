# MusicCast Protocol Implementation - Option C ✅

## 📋 Übersicht

Implementierung der vollständigen MusicCast-Protokollunterstützung gemäß offizielle Yamaha-Dokumentation:

| Feature | Port | Protokoll | Status |
|---------|------|-----------|--------|
| **Automatische Discovery** | 1900 | UDP Multicast | ✅ Implementiert |
| **Device-Steuerung** | 80 | HTTP (konfigurierbar) | ✅ Implementiert |
| **Live State Updates** | 41100 | UDP Notifications | ✅ Implementiert |

---

## 🔍 Teil 1: Multicast Discovery auf Port 1900

### MusicCastConfigurator/module.php

#### Neue Properties (Create-Methode):
```php
$this->RegisterPropertyInteger('DiscoveryPort', 1900);       // Multicast Port
$this->RegisterPropertyInteger('DiscoveryTimeout', 10);      // Discovery Duration (Sekunden)
$this->RegisterPropertyInteger('APIPort', 80);              // HTTP Control Port (neu)
$this->RegisterPropertyInteger('NotificationPort', 41100);  // UDP Notification Port
```

#### Neue Methode: DiscoverDevicesInNetwork()
- Erstellt UDP Socket
- Bindet an Multicast-Adresse: **239.255.255.250:1900**
- Sendet **SSDP M-SEARCH** Anfrage
- Sammelt Antworten für konfigurierbare Zeit (Default: 10 Sekunden)
- Extrahiert IP-Adressen aus LOCATION Header
- Versucht Device-Infos zu holen (Port 5005 → Fallback Port 80)

**Flow:**
```
1. SSDP M-SEARCH → 239.255.255.250:1900
   "M-SEARCH * HTTP/1.1\r\nST: ssdp:all\r\n"
   
2. Device antwortet mit LOCATION Header
   "LOCATION: http://192.168.128.132:5005/..."
   
3. Extrahiere IP: 192.168.128.132
   
4. Hole Device-Info von http://ip:5005/ oder http://ip:80/
```

#### Neue Methode: GetDeviceInfo(string $ip, int $apiPort)
- **Port 5005 zuerst**: MusicCast Extended Control API (bevorzugt)
- **Fallback Port 80**: Standard HTTP Web-Interface (zuverlässig)
- Versucht `/YamahaExtendedControl/v1/system/getSystemInformation` Endpoint
- Returned Device-Daten (Name, Modell, UUID, API-Version)

### MusicCastConfigurator/form.json

**Neue Felder:**
```json
{
  "type": "NumberSpinner",
  "name": "DiscoveryPort",
  "caption": "Multicast Discovery Port",
  "value": 1900
},
{
  "type": "NumberSpinner",
  "name": "DiscoveryTimeout",
  "caption": "Discovery Timeout (Sekunden)",
  "value": 10
},
{
  "type": "NumberSpinner",
  "name": "APIPort",
  "caption": "MusicCast HTTP Control Port",
  "value": 80
},
{
  "type": "NumberSpinner",
  "name": "NotificationPort",
  "caption": "UDP Notification Port",
  "value": 41100
}
```

---

## 🎵 Teil 2: HTTP Control Port 80 (Konfigurierbar)

### IPSMusicCastDevice/module.php & form.json

**Property registriert:**
```php
$this->RegisterPropertyInteger('Port', 80);  // HTTP Control Port
```

**Form-Feld:**
```json
{
  "type": "NumberSpinner",
  "name": "Port",
  "caption": "HTTP Control Port",
  "value": 80,
  "minimum": 1,
  "maximum": 65535
}
```

**Verwendung in Methoden:**
- `PingDevice()` - Nutzt `ReadPropertyInteger('Port')` für Verbindungstests
- `updateSpeakerIP()` - Nutzt konfigurierten Port
- `subscribeDevice()` - Nutzt konfigurierten Port

**Verbesserte Fehlerbehandlung:**
- cURL error 7 = Verbindung verweigert (Port geschlossen)
- cURL error 0 = Erfolg
- HTTP 200-299 = OK

---

## 📡 Teil 3: UDP Notifications auf Port 41100

### IPSMusicCastDevice/module.php

#### Neue Property:
```php
$this->RegisterPropertyInteger('NotificationPort', 41100);  // Default MusicCast Port
```

#### Neue Methode: ListenForNotifications()
- Erstellt **UDP Socket** auf konfigurierbarem Port (Default: 41100)
- Hört kontinuierlich auf Nachrichten
- **Validierung**: Prüft ob Nachricht vom erwarteten Device kommt
- 5 Minuten Timeout (verhindert hängende Verbindungen)

**Notification-Flow:**
```
Device → UDP Port 41100 → {"power": "on", "volume": 25, ...}
         ↓
ListenForNotifications() empfängt Paket
         ↓
ProcessNotification() parse JSON
         ↓
Aktualisiere Variablen (Real-time!)
```

#### Neue Methode: ProcessNotification(string $data)
Parsed JSON und updated automatisch:
- **Power**: `$notification['power']` → Boolean Variable
- **Volume**: `$notification['volume']` → Integer Variable
- **Mute**: `$notification['mute']` → Boolean Variable
- **PlayInfo**: `$notification['play_info_type']` → String Variable

**Beispiel-Notification:**
```json
{
  "power": "on",
  "volume": 35,
  "mute": false,
  "play_info_type": "NET RADIO"
}
```

### IPSMusicCastDevice/form.json

**Neues Feld:**
```json
{
  "type": "NumberSpinner",
  "name": "NotificationPort",
  "caption": "UDP Notification Port",
  "value": 41100,
  "minimum": 1,
  "maximum": 65535
}
```

---

## 🔧 Konfigurationsbeispiele

### Standard-Setup (Empfohlen)
```
Discovery Port:      1900    (Multicast)
API Port:            80      (HTTP Control)
Notification Port:   41100   (UDP Updates)
Timeout:             10s
```

### Für spezielle Netzwerk-Umgebungen
```
Discovery Port:      1900    (Standard SSDP)
API Port:            5005    (MusicCast Extended Control - falls 80 geblockt)
Notification Port:   41100   (Standard)
Timeout:             20s     (langsames Netzwerk)
```

### Mit benutzerdefinierten Ports
```
Discovery Port:      3000    (Custom Multicast)
API Port:            8080    (Custom HTTP)
Notification Port:   50000   (Custom UDP)
Timeout:             15s
```

---

## 📊 Protocol-Vergleich: Vorher vs. Nachher

### Vorher ❌
- Hardcoded Port 5005 (nicht zuverlässig)
- Keine Multicast-Discovery
- Polling-basiert (ineffizient, verzögert)
- Keine Live-Updates

### Nachher ✅
- Konfigurierbare Ports (80, 5005, custom)
- Multicast SSDP Discovery (zuverlässig, schnell)
- UDP Notifications (Echtzeit, effizient)
- Automatische Fallbacks

---

## 🚀 Verwendung der neuen Features

### 1. Discovery testen (Configurator):
```
Öffne Configurator-Instanz
→ DiscoveryPort: 1900, DiscoveryTimeout: 10
→ Klick "Jetzt scannen"
→ Devices sollten in 10 Sekunden gefunden sein
```

### 2. Device verbinden:
```
Device-Instanz erstellen
→ Port: 80 (oder 5005 für Extended Control)
→ NotificationPort: 41100
→ Speichern
```

### 3. Live-Updates aktivieren:
```
Im Device-Modul:
→ MUC_ListenForNotifications() aufrufen
→ Wartet auf UDP-Nachrichten auf Port 41100
→ Variablen aktualisieren sich automatisch
```

---

## 🔐 Sicherheits-Hinweise

### SSDP Multicast (Port 1900):
- ✅ Standard UDP Multicast
- ✅ Kein Authentifizierungserforderniss (Legacy-Protokoll)
- ⚠️ Nur in vertrauenswürdigen Netzwerken nutzen

### HTTP Control (Port 80):
- ✅ Standard HTTP (lokal sicher)
- ⚠️ Keine Verschlüsselung (nicht über Internet)
- 🔒 Firewalled sollte sein

### UDP Notifications (Port 41100):
- ✅ Nur vom konfigurierten Device
- ⚠️ Keine Authentifizierung
- 🔒 Firewalled sollte sein

---

## 📋 Checkliste zur Verifikation

- [ ] Multicast Discovery funktioniert (Port 1900)
- [ ] Devices werden in 10 Sekunden gefunden
- [ ] Device verbindung auf Port 80 funktioniert
- [ ] Fallback zu Port 5005 funktioniert
- [ ] UDP Notifications ankommen (Port 41100)
- [ ] Variablen aktualisieren sich in Echtzeit
- [ ] Logs zeigen Details für jeden Schritt
- [ ] Fehler werden richtig gehandhabt

---

## 📞 Weitere Ressourcen

- **Yamaha MusicCast Protocol**: Offizielle Dokumentation
- **SSDP Multicast**: Universal Plug and Play (UPnP) Standard
- **UDP Notifications**: Device-spezifische Implementierung
- **Symcon IPS**: Custom Module und Socket-Programmierung

---

**Implementiert:** Option C - Multicast Discovery + UDP Notifications ✅
**Datum:** Dezember 2026
**Version:** 2.0
