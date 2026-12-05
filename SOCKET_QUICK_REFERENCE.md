# MusicCastSocket - Quick Reference

## 🎯 Essentials

**Modul**: IPSMusicCast (MusicCastSocket)  
**Präfix**: `MUC`  
**Parent**: UDP Socket System  
**Status**: 102 = OK, 104 = Fehler

---

## ⚙️ Konfiguration

```
NetworkInterface: 0           (Netzwerk-Interface Index)
UDPHost: 192.168.133.10      (Ziel IP-Adresse)
UDPPort: 41100               (Ziel Port)
BindPort: 41100              (Lokaler Bind Port)
```

---

## 🔧 Wichtigste Funktionen

| Funktion | Beschreibung |
|----------|-------------|
| `Create()` | Initialisiert Properties & Profile |
| `ApplyChanges()` | Verbindet UDP Socket |
| `GetMCSpeakers()` | Startet Netzwerk-Scan |
| `ProcessDiscoveredSpeakers()` | Erstellt Geräte-Instanzen |

---

## 🚀 Schnellstart

```php
// 1. Modul erstellen
$id = IPS_CreateInstance("{E253118A-A403-4E34-AF37-6A9227290A68}");

// 2. Konfigurieren
IPS_SetProperty($id, "NetworkInterface", 0);
IPS_SetProperty($id, "UDPHost", "192.168.1.100");
IPS_ApplyChanges($id);

// 3. Scan starten
MUC_GetMCSpeakers($id);
```

---

## 📊 Verbindungsfluss

```
Create() → Properties registrieren
   ↓
ApplyChanges() → UDP Socket verbinden
   ↓
SetStatus(102) → Bereit für Geräte-Scan
   ↓
GetMCSpeakers() → Netzwerk-Scan
   ↓
ProcessDiscoveredSpeakers() → Instanzen erstellen
```

---

## 🔌 UDP Socket Integration

| Eigenschaft | Wert |
|---|---|
| UDP Socket GUID | `{82347F20-F541-41E1-AC5B-A636FD3AE2D8}` |
| Standard Port | 41100 |
| Protokoll | UDP Broadcast |
| Verschlüsselung | Keine |

---

## 📝 Form.json Struktur

```json
{
  "elements": [
    {
      "type": "Label",
      "caption": "MusicCast Socket Verbindungskonfiguration"
    },
    {
      "type": "NumberSpinner",
      "name": "NetworkInterface",
      "caption": "Netzwerk-Interface"
    },
    {
      "type": "ValidationTextBox",
      "name": "UDPHost",
      "caption": "UDP Host"
    },
    {
      "type": "NumberSpinner",
      "name": "UDPPort",
      "caption": "UDP Port",
      "minimum": 1,
      "maximum": 65535
    },
    {
      "type": "NumberSpinner",
      "name": "BindPort",
      "caption": "Bind Port",
      "minimum": 1,
      "maximum": 65535
    }
  ],
  "actions": [
    {
      "type": "Button",
      "label": "Verbindung testen",
      "onClick": "MUC_TestConnection($id);"
    }
  ]
}
```

---

## 🎓 Wichtige Konzepte

### UDP Socket
- Verbindung zu Yamaha MusicCast Geräten
- Port 41100 ist Standard
- Ermöglicht Broadcast-Discovery

### Network Interface
- Index des Netzwerk-Interfaces
- Wichtig für Multi-NIC Systeme
- 0 = Standard-Interface

### Device Discovery
- Automatische Erkennung via UDP
- Erstellt Child-Instanzen
- Fallback: Manuelle IP-Eingabe

---

## ⚠️ Häufige Probleme

| Problem | Lösung |
|---------|--------|
| Status 104 | Prüfe UDP Socket Verbindung |
| Keine Geräte | Prüfe NetworkInterface & Host IP |
| Port belegt | Ändere BindPort |
| Netzwerk-Fehler | Prüfe Firewall-Regeln |

---

## 🔗 Verknüpfungen

- **MusicCastConfigurator**: Nutzt Socket zum Discovery
- **MusicCastDevice**: Kommuniziert über Socket
- **UDP Socket**: Parent-Modul

