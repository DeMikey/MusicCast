# MusicCast Configurator - Quick Reference Guide

## 🚀 Schnelleinstieg

### 1. Installation

```mermaid
graph LR
    A["Modul<br/>installieren"] --> B["Instanz<br/>erstellen"]
    B --> C["Netzwerk<br/>konfigurieren"]
    C --> D["Scan<br/>starten"]
    D --> E["✅ Fertig"]
    
    style A fill:#FF9800,color:#fff
    style E fill:#4CAF50,color:#fff
```

### 2. Automatische Erkennung (Standard)

```mermaid
graph TD
    A["UseManualIP = false"] --> B["SSDP Network<br/>Discovery"]
    B --> C["Devices im<br/>Netzwerk gefunden"]
    C --> D["Geräte-Liste<br/>angezeigt"]
    D --> E["Klick auf Gerät<br/>→ Instanz erstellen"]
    
    style A fill:#2196F3,color:#fff
    style E fill:#4CAF50,color:#fff
```

### 3. Manuelle IP (Fallback)

```mermaid
graph TD
    A["UseManualIP = true"] --> B["ManualDeviceIP<br/>eingeben"]
    B --> C["Direktverbindung<br/>zu IP"]
    C --> D["Gerät in Liste<br/>angezeigt"]
    
    style A fill:#9C27B0,color:#fff
    style D fill:#4CAF50,color:#fff
```

---

## 🎛️ MusicCast Commands

### Verfügbare Commands

```php
ExecuteCommand($ip, $command, $params)
```

| Command | Beschreibung | Parameter |
|---------|------------|-----------|
| `playback_play` | Wiedergabe starten | keine |
| `playback_stop` | Wiedergabe stoppen | keine |
| `playback_pause` | Pausieren | keine |
| `playback_previous` | Zurück | keine |
| `playback_next` | Weiter | keine |
| `volume` | Lautstärke setzen | `volume` (0-100) |
| `mute` | Stummschalten | `enable` (true/false) |

### Beispiele

```php
// Play
ExecuteCommand('192.168.1.10', 'playback_play');

// Stop
ExecuteCommand('192.168.1.10', 'playback_stop');

// Volume 75%
ExecuteCommand('192.168.1.10', 'volume', ['volume' => 75]);

// Mute
ExecuteCommand('192.168.1.10', 'mute', ['enable' => true]);

// Unmute
ExecuteCommand('192.168.1.10', 'mute', ['enable' => false]);
```

---

## 📊 Properties

| Property | Typ | Standard | Bereich |
|----------|-----|---------|--------|
| NetworkInterface | Int | 0 | 0+ |
| ManualDeviceIP | String | "" | Valid IP |
| UseManualIP | Bool | false | true/false |

---

## 🔄 Discovery-Timer

**Interval:** 60 Sekunden (konfigurierbar)  
**Automatisch:** Nach ApplyChanges gestartet  
**Manuell:** über UI-Button "Jetzt scannen"

---

## 📝 Logging

### Log-Präfixe

```
[INFO]     - Normale Informationen
[WARNUNG]  - Probleme, aber funktioniert noch
[ERROR]    - Fehler, Funktionalität beeinträchtigt
```

### Wichtige Log-Meldungen

```
[INFO] Netzwerk-Scan abgeschlossen
[INFO] X MusicCast Device(s) gefunden
[WARNING] Keine MusicCast Devices gefunden
[ERROR] Fehler bei der Geräte-Erkennung: ...
[INFO] Command XXX ausgeführt auf 192.168.1.10
[ERROR] Command XXX fehlgeschlagen (HTTP YYY)
```

---

## 🔍 Troubleshooting

### Keine Geräte gefunden

**1. Automatische Discovery:**
- ✓ Devices im gleichen Netzwerk?
- ✓ Netzwerk-Interface korrekt?
- ✓ MusicCast Extended Control aktiviert?
- ✓ Port 5005 offen?

**2. Manuelle IP:**
- ✓ IP-Adresse korrekt?
- ✓ Gerät online?
- ✓ Netzwerk erreichbar?

### Commands funktionieren nicht

- ✓ IP-Adresse korrekt?
- ✓ Command-Name korrekt?
- ✓ Parameter im richtigen Format?
- ✓ Nachrichtenprotokoll überprüfen

### Verbindungs-Timeout

- ✓ Netzwerk stabil?
- ✓ Firewall Port 5005 blockiert?
- ✓ Gerät antwortet nicht schnell genug?
- ✓ Netzwerk-Last zu hoch?

---

## 📋 Status-Codes

| Code | Status | Bedeutung |
|------|--------|-----------|
| 102 | ✅ aktiv | Geräte verfügbar |
| 104 | ❌ inaktiv | Keine Geräte/Fehler |

---

## ⚙️ Konfiguration für Device-Instanzen

Devices, die über den Configurator hinzugefügt werden, bekommen automatisch:

- **IP-Adresse** des Geräts
- **Device-Name** von der API
- **UUID** für eindeutige Identifizierung
- **Model-Info** für Kompatibilität

---

## 🔐 Sicherheit

- API-Zugriffe erfolgen über HTTP (kein HTTPS)
- Keine Authentifizierung erforderlich (Standard MusicCast)
- Timeouts verhindern Hängen
- Fehlerbehandlung verhindert Abstürze

---

## 💡 Best Practices

1. **Regelmäßig scannen** - Timer läuft automatisch
2. **Fallback konfigurieren** - Falls Discovery fehlschlägt
3. **Logs überwachen** - Für Probleme
4. **Commands testen** - Nach jedem Setup
5. **Netzwerk stabil halten** - Für zuverlässige Verbindungen

---

## 📞 Support-Tipps

- Nachrichtenprotokoll (Message Log) ist dein bester Freund
- Verifikation mit `curl` von der Kommandozeile:
  ```bash
  curl http://192.168.1.10:5005/YamahaExtendedControl/v1/system/getSystemInformation
  ```
- Port-Erreichbarkeit testen:
  ```bash
  nc -zv 192.168.1.10 5005
  ```

---

**Version:** 2.0  
**Letztes Update:** 4. Dezember 2026
