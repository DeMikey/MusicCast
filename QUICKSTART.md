# Quick Start Guide - MusicCast Modules Option C

## 🚀 Schnell-Anleitung (5 Minuten)

### Schritt 1: Module hochladen
```
1. IPSMusicCastDevice/module.php ← Updated
2. IPSMusicCastDevice/form.json ← Updated  
3. MusicCastConfigurator/module.php ← Updated
4. MusicCastConfigurator/form.json ← Updated
5. Symcon neu laden/neustarten
```

### Schritt 2: Discovery testen
```
1. Öffne Configurator-Instanz
2. Prüfe Einstellungen:
   - DiscoveryPort: 1900 ✅
   - DiscoveryTimeout: 10 Sekunden ✅
   - APIPort: 80 ✅
3. Klick "Jetzt scannen"
4. Warte 10-15 Sekunden
5. Prüfe Log auf "X Device(s) gefunden"
```

### Schritt 3: Device verbinden
```
1. Erstelle neue Device-Instanz
2. Setze Eigenschaften:
   - DeviceID: (von Discovery)
   - Host: 192.168.X.X (von Discovery)
   - Name: Mein Device
   - Port: 80 (oder 5005)
   - NotificationPort: 41100
3. Speichern
4. Prüfe Status: 102 = Online ✅
```

### Schritt 4: Notifications aktivieren
```
1. Im Device-Modul:
   MUC_ListenForNotifications()
2. Oder im Script:
   MusicCastDevice_ListenForNotifications(12345);
3. Prüfe Log auf "Listening for UDP..."
4. Ändere Device-Einstellung (Volume, etc.)
5. Prüfe Log auf "Notification empfangen"
```

---

## 🔧 Troubleshooting (30 Sekunden)

| Problem | Lösung |
|---------|--------|
| **Keine Devices gefunden** | Multicast blockiert? Port 1900 offen? |
| **Port 5005 Fehler** | Das ist OK! Fallback zu Port 80 aktiviert |
| **UDP Timeout** | Device sendet keine Notifications? Prüfe Firmware |
| **Verbindung verweigert** | Prüfe IP-Adresse, prüfe Device online |

---

## 📊 Log-Prüfung

### ✅ Erfolg
```
MusicCast Discovery gestartet...
Multicast Response von: 192.168.128.132
1 MusicCast Device(s) gefunden
Device online
```

### ⚠️ Warnung (aber OK)
```
Port 5005 nicht erreichbar bei 192.168.128.132
versuche Port 80
```

### ❌ Fehler
```
Multicast-Beitritt fehlgeschlagen → Firewall!
Socket konnte nicht erstellt werden → Berechtigung!
Keine Devices gefunden → Netzwerk-Problem!
```

---

## 💡 Tipps

- **Erste Discovery:** Kann bis zu 20 Sekunden dauern
- **Port 80 vs 5005:** 80 ist zuverlässiger (immer verfügbar)
- **UDP 41100:** Optional, aber für Live-Updates notwendig
- **Firewall:** Prüfe UDP Ports 1900 und 41100

---

## 📱 Variablen-Überwachung

```
Device-Instanz öffnen
→ Variablen anschauen:
  - Power (Boolean) → an/aus
  - Volume (Integer) → 0-100
  - Mute (Boolean) → stumm ja/nein
  - State (Integer) → Status
  - Title (String) → Lied-Titel
```

---

**Fragen? Siehe [DEBUG_GUIDE.md](DEBUG_GUIDE.md) für detaillierte Hilfe!** ❓

**Alles funktioniert? Herzlichen Glückwunsch!** 🎉
