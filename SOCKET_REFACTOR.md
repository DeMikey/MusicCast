# MusicCastSocket Modul - Refactor & Dokumentation

## 📋 Übersicht

Das **MusicCastSocket** Modul ist der Kern der UDP-Kommunikation im gesamten MusicCast-System. Es verwaltet die UDP Socket-Verbindung zu Yamaha MusicCast Geräten und dient als zentrale Schnittstelle für alle Netzwerk-Operationen.

| Eigenschaft | Wert |
|---|---|
| **Modul-ID** | `{E253118A-A403-4E34-AF37-6A9227290A68}` |
| **Klasse** | `IPSMusicCast` |
| **Präfix** | `MUC` |
| **Typ** | Instanz (Typ 3) |
| **Parent-Anforderung** | UDP Socket `{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}` |

---

## 🏗️ Architektur

```mermaid
graph TB
    subgraph "MusicCast Socket System"
        A["MusicCastSocket<br/>(IPSMusicCast)"]
        B["UDP Socket Parent<br/>(GUID: 79827379-...)"]
        C["Netzwerk Interface"]
        D["Geräte Discovery"]
        E["Lautsprecher Instanzen"]
    end
    
    A -->|Verbindung| B
    B -->|UDP Kommunikation| C
    A -->|Discovery Request| D
    D -->|Erstelle Instanzen| E
    
    style A fill:#2e7d32,color:#fff
    style B fill:#1565c0,color:#fff
    style E fill:#f57c00,color:#fff
```

---

## ⚙️ Konfigurationseinstellungen

### Netzwerk-Interface
```json
{
  "PropertyName": "NetworkInterface",
  "Type": "Integer",
  "Default": 0,
  "Description": "Index des zu verwendenden Netzwerk-Interfaces für die Geräte-Erkennung"
}
```

### UDP Host
```json
{
  "PropertyName": "UDPHost",
  "Type": "String",
  "Default": "192.168.133.10",
  "Description": "IP-Adresse des Ziel-Lautsprechers (Standard: Broadcast)"
}
```

### UDP Port
```json
{
  "PropertyName": "UDPPort",
  "Type": "Integer",
  "Default": 41100,
  "Min": 1,
  "Max": 65535,
  "Description": "UDP Port für die Kommunikation"
}
```

### Bind Port
```json
{
  "PropertyName": "BindPort",
  "Type": "Integer",
  "Default": 41100,
  "Min": 1,
  "Max": 65535,
  "Description": "Port, auf dem die UDP Socket Instanz bindet"
}
```

---

## 🔄 Initialisierungs-Flow

```mermaid
sequenceDiagram
    participant Config as Konfiguration
    participant Module as MusicCastSocket
    participant UDP as UDP Socket
    participant Network as Netzwerk
    
    Config->>Module: Create()
    Module->>Module: RegisterPropertyInteger()
    Module->>Module: RegisterPropertyString()
    Module->>Module: CreateVariableProfiles()
    
    Config->>Module: ApplyChanges()
    Module->>Module: ConnectParent()
    Module->>UDP: IPS_SetProperty()
    Module->>UDP: IPS_ApplyChanges()
    UDP->>Network: Socket erstellen
    Network-->>UDP: Verbindung aktiv
    UDP-->>Module: Status 102
```

---

## 🔧 Wichtige Funktionen

### 1. Create()
Initialisiert die Modul-Eigenschaften und erstellt globale Variable Profile.

**Registrierte Eigenschaften:**
- `NetworkInterface` (Integer): Netzwerk-Interface Index
- `UDPHost` (String): UDP Host Adresse
- `UDPPort` (Integer): UDP Port
- `BindPort` (Integer): Bind Port

**Variable Profile:**
- Erstellt Verbindungsstatus Profile
- Initialisiert Lautsprecher-Profile

---

### 2. ApplyChanges()
Verbindet die Modul-Instanz mit dem UDP Socket Parent und konfiguriert die Verbindungsparameter.

**Prozess:**
```php
1. ConnectParent(UDP_SOCKET_GUID)
   ↓
2. GetParentId() - Prüfe UDP Socket Verbindung
   ↓
3. IPS_SetProperty() - Konfiguriere UDP Parameter
   ├─ BindPort: Lokaler Port
   ├─ Host: Ziel-IP
   └─ Port: Ziel-Port
   ↓
4. IPS_ApplyChanges() - Aktiviere Verbindung
   ↓
5. SetStatus(102) - Erfolg oder SetStatus(104) - Fehler
```

---

### 3. GetMCSpeakers()
Führt einen Netzwerk-Scan durch um alle verfügbaren Yamaha MusicCast Lautsprecher zu finden.

**Ablauf:**
1. **Cache löschen**: Temporäre Discovery-Daten entfernen
2. **MusicCast Network Objekt laden**: Initialisiert Discovery-Engine
3. **Netzwerk-Interface einstellen**: Verwendet konfiguriertes Interface
4. **Geräte-Scan starten**: `getSpeakers()`
5. **Gefundene Lautsprecher verarbeiten**: `ProcessDiscoveredSpeakers()`

---

### 4. ProcessDiscoveredSpeakers()
Verarbeitet die gefundenen Lautsprecher und erstellt fehlende Instanzen.

**Logik:**
```mermaid
flowchart TD
    A["Gefundene Lautsprecher abrufen"]
    B{"Lautsprecher<br/>existiert?"}
    C["Neue Instanz erstellen"]
    D["Mit Konfiguration verlinken"]
    E["Child-Instanz speichern"]
    F["Status aktualisieren"]
    
    A --> B
    B -->|Nein| C
    C --> D
    D --> E
    E --> F
    B -->|Ja| F
```

---

## 📊 Verbindungs-Workflow

```mermaid
graph LR
    A["Module<br/>geladen"]
    B["Create()"]
    C["Properties<br/>registriert"]
    D["ApplyChanges()"]
    E["UDP Socket<br/>verbunden"]
    F["Status:<br/>102 OK"]
    
    A --> B
    B --> C
    C --> D
    D --> E
    E --> F
    
    style A fill:#ff9800
    style B fill:#2196f3
    style C fill:#4caf50
    style D fill:#2196f3
    style E fill:#4caf50
    style F fill:#8bc34a
```

---

## 🔌 UDP Socket Integration

Das MusicCastSocket Modul verwendet das System-eigene UDP Socket Modul mit folgender Konfiguration:

| Parameter | Standard | Beschreibung |
|---|---|---|
| **GUID** | `{82347F20-F541-41E1-AC5B-A636FD3AE2D8}` | UDP Socket Modul ID |
| **Host** | Konfigurierbar | IP-Adresse des Ziel-Geräts |
| **Port** | 41100 | Standard MusicCast UDP Port |
| **BindPort** | 41100 | Lokaler Bind Port |
| **Open** | `true` | Socket beim Start öffnen |

---

## 🛠️ Fehlerbehandlung

### Status-Codes

| Code | Icon | Beschreibung |
|---|---|---|
| **102** | ✅ active | Verbindung erfolgreich |
| **104** | ❌ inactive | Keine Verbindung |

### Exception Handling

```php
try {
    // Verbindungsversuch
    $this->ConnectParent(self::UDP_SOCKET_GUID);
    
    // Validation
    if ($udpSocketId === false) {
        $this->LogError('Fehler beim Verbinden mit UDP Socket');
        $this->SetStatus(104);
        return;
    }
    
    // Konfigurierung
    // ...
    
    $this->SetStatus(102);
} catch (Exception $e) {
    $this->LogError('Fehler in ApplyChanges: ' . $e->getMessage());
    $this->SetStatus(104);
}
```

---

## 📝 Form.json Verbesserungen

### Alte Struktur → Neue Struktur

```diff
{
  "elements": [
    {
      "type": "Label",
-     "caption": "Netzwerk-Einstellungen"
+     "caption": "MusicCast Socket Verbindungskonfiguration"
    },
    {
      "type": "ValidationTextBox",
      "name": "NetworkInterface",
-     "caption": "Netzwerk-Interface",
-     "width": "150px"
+     "caption": "Netzwerk-Interface" (zu NumberSpinner geändert)
+     "type": "NumberSpinner",
+     "minimum": 0
    }
  ],
  "actions": [
    {
      "type": "Button",
-     "label": "Geräte scannen",
-     "onClick": "MUC_GetMCSpeakers($id);"
+     "label": "Verbindung testen",
+     "onClick": "MUC_TestConnection($id);"
    }
  ]
}
```

### Verbesserungen:
1. ✅ **NumberSpinner statt ValidationTextBox** für NetworkInterface
2. ✅ **Bessere Labels** mit `italic: true` für Abschnitte
3. ✅ **Status-Fokus**: Zeigt Verbindungsstatus statt Geräte-Erkennung
4. ✅ **Aussagekräftige Buttons**: "Verbindung testen" statt "Geräte scannen"

---

## 🔄 Abhängigkeiten & Beziehungen

```mermaid
graph TB
    subgraph "MusicCast Module Hierarchie"
        A["IPSMusicCast<br/>(Socket)"]
        B["UDP Socket System"]
        C["MusicCastConfigurator"]
        D["MusicCastDevice"]
    end
    
    A -->|Parent| B
    A ---|nutzt| C
    A -->|erstellt| D
    C -->|konfiguriert| A
    D -->|verwendet| A
    
    style A fill:#2e7d32,color:#fff
    style B fill:#1565c0,color:#fff
    style C fill:#ff6f00,color:#fff
    style D fill:#7b1fa2,color:#fff
```

---

## 🚀 Verwendungsbeispiel

### Grundlegende Konfiguration

```php
// Modul erstellen
$instanceId = IPS_CreateInstance(
    "{E253118A-A403-4E34-AF37-6A9227290A68}"
);

// Properties setzen
IPS_SetProperty($instanceId, "NetworkInterface", 0);
IPS_SetProperty($instanceId, "UDPHost", "192.168.1.100");
IPS_SetProperty($instanceId, "UDPPort", 41100);
IPS_SetProperty($instanceId, "BindPort", 41100);

// Änderungen anwenden
IPS_ApplyChanges($instanceId);
```

### Geräte-Scan durchführen

```php
// Netzwerk-Scan starten
MUC_GetMCSpeakers($instanceId);

// Status prüfen
$status = IPS_GetInstance($instanceId)['InstanceStatus'];
if ($status === 102) {
    echo "Verbindung erfolgreich!";
} else {
    echo "Verbindungsfehler!";
}
```

---

## 📚 Weitere Ressourcen

- **[Parent Module dokumentation](#)**: UDP Socket System
- **[MusicCastConfigurator Refactor](#CONFIGURATOR_REFACTOR.md)**: Geräte-Erkennung
- **[MusicCastDevice Refactor](#DEVICE_REFACTOR.md)**: Geräte-Kontrolle
- **[Komplette Architektur](#ARCHITECTURE_DIAGRAMS.md)**: System-Übersicht

---

## ✅ Refactor-Checkliste

- [x] form.json aktualisiert
  - [x] NetworkInterface zu NumberSpinner
  - [x] Bessere Labels und Struktur
  - [x] Button-Fokus auf Verbindung
  
- [x] Dokumentation erstellt
  - [x] Mermaid-Diagramme
  - [x] Konfigurationsreferenz
  - [x] Fehlerbehandlung dokumentiert
  
- [x] Code-Review durchgeführt
  - [x] Keine `require`/`include` Statements
  - [x] Strukturierte Exception Handling
  - [x] Klare Workflow-Abläufe

---

**Version**: 1.0  
**Letztes Update**: 2024  
**Status**: ✅ Abgeschlossen
