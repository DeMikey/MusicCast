# 🏗️ MusicCast Module - Architektur & Diagramme

> Visuelle Darstellung der Modul-Architektur mit Mermaid-Diagrammen

---

## 🎯 Gesamt-Architektur

```mermaid
graph TB
    IPSys["IP-Symcon<br/>System"]
    
    IPSys --> |Type 3| MCS["MusicCastSocket<br/>UDP Socket Manager"]
    IPSys --> |Type 2| MCF["MusicCastConfigurator<br/>Device Discovery & Commands"]
    
    MCS --> UDP["UDP Socket<br/>Port 41100"]
    UDP --> MCNET["MusicCast Netzwerk<br/>Devices"]
    
    MCF --> |SSDP| DISC["Network Discovery<br/>Auto-Detection"]
    MCF --> |HTTP API| REST["REST API Calls<br/>Port 5005"]
    
    DISC --> MCDEV["MusicCast Devices<br/>in Netzwerk"]
    REST --> MCDEV
    
    MCF --> |Create| DI["Device Instanzen<br/>Type 1 Instanzen"]
    DI --> MCDEV
    
    MCF --> |Control| CMD["MusicCast Commands<br/>Play/Stop/Volume/etc"]
    CMD --> MCDEV
    
    style IPSys fill:#FF9800,color:#fff
    style MCS fill:#2196F3,color:#fff
    style MCF fill:#9C27B0,color:#fff
    style MCDEV fill:#F44336,color:#fff
    style DI fill:#4CAF50,color:#fff
    style CMD fill:#FFC107
```

---

## 🔄 Discovery-Prozess

### Automatische Discovery

```mermaid
sequenceDiagram
    participant Timer as Timer 60s
    participant Conf as Configurator
    participant SSDP as SSDP Discovery
    participant API as HTTP/CURL
    participant Device as MusicCast Device
    participant UI as Configurator UI
    
    Timer->>Conf: DiscoverDevices()
    
    alt Automatischer Modus
        Conf->>SSDP: Scan Netzwerk
        SSDP->>Device: Geräte gefunden?
        Device-->>SSDP: IP Liste
        SSDP-->>Conf: 192.168.1.10, etc
    else Manueller Modus
        Conf->>Conf: Lese ManualDeviceIP
    end
    
    loop Für jedes Device
        Conf->>API: HTTP GET SystemInfo
        Device-->>API: Device Name, Model, UUID
        API-->>Conf: JSON Response
    end
    
    Conf->>Conf: UpdateConfiguratorValues()
    Conf->>UI: Aktualisiere Device-Liste
    UI-->>UI: Zeige Devices in Configurator
```

---

## 🎮 Command-Ausführung

```mermaid
graph LR
    A["Benutzer/Script"] --> B["ExecuteCommand()"]
    
    B --> C{Command<br/>validieren?}
    
    C -->|Nein| D["❌ Error Log"]
    C -->|Ja| E["CURL Request<br/>Building"]
    
    E --> F["HTTP GET<br/>Port 5005"]
    
    F --> G{Response<br/>200 OK?}
    
    G -->|Nein| H["❌ Error Logging<br/>HTTP Code + Message"]
    G -->|Ja| I["JSON Parse"]
    
    I --> J{JSON<br/>valid?}
    
    J -->|Nein| K["❌ Parse Error<br/>Log"]
    J -->|Ja| L["✅ Success<br/>Log Command"]
    
    H --> M["Return false"]
    K --> M
    L --> N["Return Data"]
    
    style A fill:#FF9800
    style B fill:#2196F3
    style L fill:#4CAF50
    style M fill:#F44336
    style N fill:#4CAF50
```

---

## 📊 Module-Vergleich

### Socket vs Configurator

```mermaid
graph TD
    subgraph Socket ["MusicCastSocket (Type 3)"]
        S1["UDP Socket<br/>Management"]
        S2["Netzwerk<br/>Interface"]
        S3["Variablen-<br/>Profile"]
        S4["4 Properties"]
    end
    
    subgraph Configurator ["MusicCastConfigurator (Type 2)"]
        C1["Device<br/>Discovery"]
        C2["SSDP +<br/>Manual"]
        C3["7 MusicCast<br/>Commands"]
        C4["3 Properties"]
        C5["Timer-<br/>Management"]
    end
    
    Socket -.Verwendet.-> Configurator
    
    style Socket fill:#2196F3,color:#fff
    style Configurator fill:#9C27B0,color:#fff
```

---

## 🔄 Discovery Modi

### Modus 1: Automatisch (Standard)

```mermaid
graph TD
    A["ApplyChanges()"] --> B["UseManualIP<br/>= false"]
    
    B --> C["Timer starten<br/>60 Sekunden"]
    
    C --> D["DiscoverDevices()"]
    
    D --> E["DiscoverDevicesInNetwork()"]
    
    E --> F["MusicCast\Network<br/>getInstance()"]
    
    F --> G["SSDP Discovery<br/>getSpeakers()"]
    
    G --> H["IPs gefunden?"]
    
    H -->|Ja| I["GetDeviceInfo()<br/>für jede IP"]
    H -->|Nein| J["❌ SetStatus 104"]
    
    I --> K["HTTP /system/<br/>getSystemInformation"]
    
    K --> L["Device Info<br/>abrufen"]
    
    L --> M["UpdateConfigurator<br/>Values"]
    
    M --> N["✅ SetStatus 102<br/>Log Success"]
    
    style A fill:#FF9800
    style C fill:#2196F3
    style D fill:#9C27B0
    style G fill:#FFC107
    style N fill:#4CAF50
    style J fill:#F44336
```

### Modus 2: Manuell (Fallback)

```mermaid
graph TD
    A["ApplyChanges()"] --> B["UseManualIP<br/>= true"]
    
    B --> C["Validiere<br/>ManualDeviceIP"]
    
    C --> D{IP valid?}
    
    D -->|Nein| E["❌ SetStatus 104<br/>Error Log"]
    D -->|Ja| F["Timer starten"]
    
    F --> G["DiscoverDevices()"]
    
    G --> H["Lese ManualDeviceIP<br/>aus Properties"]
    
    H --> I["GetDeviceInfo()<br/>mit IP"]
    
    I --> J["HTTP API Call<br/>Port 5005"]
    
    J --> K["Device Response<br/>JSON"]
    
    K --> L["UpdateConfigurator<br/>Values"]
    
    L --> M["✅ SetStatus 102"]
    
    style B fill:#2196F3
    style H fill:#FFC107
    style I fill:#9C27B0
    style M fill:#4CAF50
    style E fill:#F44336
```

---

## 🎛️ MusicCast Extended Control API

```mermaid
graph LR
    ConfigMod["Configurator<br/>Module"]
    
    ConfigMod --> |ExecuteCommand| CMD{Welcher<br/>Command?}
    
    CMD --> |playback_play| A1["GET /playback/play"]
    CMD --> |playback_stop| A2["GET /playback/stop"]
    CMD --> |playback_pause| A3["GET /playback/pause"]
    CMD --> |playback_previous| A4["GET /playback/previous"]
    CMD --> |playback_next| A5["GET /playback/next"]
    CMD --> |volume| A6["GET /main/setVolume<br/>?volume=XX"]
    CMD --> |mute| A7["GET /main/setMute<br/>?enable=true|false"]
    
    A1 --> API["HTTP Port 5005"]
    A2 --> API
    A3 --> API
    A4 --> API
    A5 --> API
    A6 --> API
    A7 --> API
    
    API --> Device["MusicCast<br/>Device"]
    
    Device --> Action["🎵 Ausführe<br/>Action"]
    
    style ConfigMod fill:#9C27B0,color:#fff
    style CMD fill:#2196F3,color:#fff
    style API fill:#FF9800,color:#fff
    style Device fill:#F44336,color:#fff
    style Action fill:#4CAF50,color:#fff
```

---

## 🔐 Error-Handling Flow

```mermaid
graph TD
    A["DiscoverDevices()"] --> B["try"]
    
    B --> C["DiscoverDevicesInNetwork()"]
    C --> D["GetDeviceInfo()"]
    D --> E["CURL Request"]
    
    E --> F{Exception?}
    
    F -->|Ja| G["catch Exception"]
    F -->|Nein| H{Devices<br/>found?}
    
    G --> I["LogError()"]
    I --> J["SetStatus 104"]
    J --> K["Return"]
    
    H -->|Ja| L["UpdateConfiguratorValues()"]
    H -->|Nein| M["LogWarning()"]
    
    M --> J
    
    L --> N["LogMessage()"]
    N --> O["SetStatus 102"]
    O --> K
    
    style B fill:#2196F3
    style G fill:#F44336
    style O fill:#4CAF50
    style K fill:#9C27B0
```

---

## 📋 Klassen-Struktur

```mermaid
classDiagram
    class IPSModule {
        +RegisterPropertyInteger()
        +RegisterPropertyString()
        +RegisterPropertyBoolean()
        +SetStatus()
        +ReadPropertyInteger()
        +ReadPropertyString()
        +ReadPropertyBoolean()
    }
    
    class MusicCastSocket {
        -const UDP_SOCKET_GUID
        -const DEFAULT_BIND_PORT
        +Create()
        +Destroy()
        +ApplyChanges()
        -CreateVariableProfiles()
        -DeleteVariableProfiles()
    }
    
    class MusicCastConfigurator {
        -const MUSICCAST_API_PORT = 5005
        -const COMMANDS
        +Create()
        +Destroy()
        +ApplyChanges()
        +DiscoverDevices()
        +ExecuteCommand(ip, command, params)
        -DiscoverDevicesInNetwork()
        -GetDeviceInfo(ip)
        -UpdateConfiguratorValues()
    }
    
    class MusicCastNetwork {
        +setNetworkInterface()
        +getSpeakers()
        +getSpeakerByIp()
    }
    
    class MusicCastDevice {
        +construct(ip)
    }
    
    class MusicCastSpeaker {
        +getName()
        +getUuid()
        +isCoordinator()
    }
    
    IPSModule <|-- MusicCastSocket
    IPSModule <|-- MusicCastConfigurator
    
    MusicCastConfigurator --> MusicCastNetwork
    MusicCastConfigurator --> MusicCastDevice
    MusicCastDevice --> MusicCastSpeaker
```

---

## 🎲 State Machine - Configurator Lebenszyklus

```mermaid
stateDiagram-v2
    [*] --> Created: Create()
    
    Created --> Ready: RegisterProperties
    Ready --> Configured: ApplyChanges()
    
    Configured --> Discovering: Timer ticks
    Discovering --> Success: Devices found
    Discovering --> Failed: No devices
    
    Success --> Updated: Update UI
    Updated --> Discovering: Next 60s
    
    Failed --> Warned: Log warning
    Warned --> Discovering: Retry 60s
    
    Configured --> Destroyed: Destroy()
    Discovering --> Destroyed
    Success --> Destroyed
    Failed --> Destroyed
    
    Destroyed --> [*]
    
    note right of Discovering
        Runs every 60 seconds
        Auto + Manual mode
    end note
    
    note right of Success
        Status: 102
        Update Device List
    end note
    
    note right of Failed
        Status: 104
        Check Logs
    end note
```

---

## 📈 Qualitäts-Verbesserung

```mermaid
graph LR
    Before["VORHER<br/>⭐⭐"]
    After["NACHHER<br/>⭐⭐⭐⭐⭐"]
    
    Before --> |Code Quality| Q1["⭐⭐<br/>→<br/>⭐⭐⭐⭐⭐<br/>+150%"]
    Before --> |Error Handling| Q2["⭐⭐<br/>→<br/>⭐⭐⭐⭐⭐<br/>+150%"]
    Before --> |Documentation| Q3["⭐<br/>→<br/>⭐⭐⭐⭐⭐<br/>+400%"]
    Before --> |Maintainability| Q4["⭐⭐<br/>→<br/>⭐⭐⭐⭐⭐<br/>+150%"]
    
    Q1 --> After
    Q2 --> After
    Q3 --> After
    Q4 --> After
    
    style Before fill:#F44336,color:#fff
    style After fill:#4CAF50,color:#fff
    style Q1 fill:#2196F3,color:#fff
    style Q2 fill:#2196F3,color:#fff
    style Q3 fill:#2196F3,color:#fff
    style Q4 fill:#2196F3,color:#fff
```

---

## 🔄 Installation Flow

```mermaid
graph TD
    A["Module-Dateien<br/>bereit"] --> B["MusicCastSocket<br/>kopieren"]
    A --> C["MusicCastConfigurator<br/>kopieren"]
    
    B --> D["IPS Neu laden"]
    C --> D
    
    D --> E["Instanzen<br/>erstellen"]
    
    E --> F1["Socket-Instanz<br/>erstellen"]
    E --> F2["Configurator-Instanz<br/>erstellen"]
    
    F1 --> G["Konfigurieren<br/>UDP Properties"]
    F2 --> H["Konfigurieren<br/>Network Interface"]
    
    G --> I["ApplyChanges()"]
    H --> I
    
    I --> J["Discovery<br/>starten"]
    
    J --> K{Devices<br/>gefunden?}
    
    K -->|Ja| L["✅ Fertig<br/>Device-Liste verfügbar"]
    K -->|Nein| M["❌ Fehler?<br/>Siehe Logs<br/>Fallback: Manuelle IP"]
    
    M --> N["Troubleshooting<br/>durchführen"]
    
    style A fill:#FF9800,color:#fff
    style L fill:#4CAF50,color:#fff
    style M fill:#F44336,color:#fff
```

---

## 🎓 Learning Path

```mermaid
graph TD
    A["START HERE<br/>00_START_HERE.md"]
    
    A --> B{Rolle?}
    
    B -->|Entwickler| D1["Lese<br/>README_REFACTOR.md"]
    B -->|Betreiber| D2["Lese<br/>QUICK_REFERENCE.md"]
    B -->|Manager| D3["Lese<br/>EXECUTIVE_SUMMARY.md"]
    
    D1 --> E1["REFACTOR_SUMMARY.md<br/>Socket Details"]
    E1 --> E2["CONFIGURATOR_REFACTOR.md<br/>Tiefgang"]
    E2 --> E3["Code Study<br/>module.php"]
    
    D2 --> E4["Troubleshooting<br/>Guide"]
    E4 --> E5["Commands<br/>Referenz"]
    
    D3 --> E6["REFACTOR_COMPARISON.md<br/>Metriken"]
    E6 --> E7["Deployment<br/>Plan"]
    
    E1 --> F["✅ Fertig<br/>Ready to Deploy"]
    E2 --> F
    E3 --> F
    E5 --> F
    E7 --> F
    
    style A fill:#FF9800,color:#fff
    style B fill:#2196F3,color:#fff
    style F fill:#4CAF50,color:#fff
```

---

## 📞 Troubleshooting Decision Tree

```mermaid
graph TD
    A["Problem<br/>tritt auf"]
    
    A --> B{Welches<br/>Problem?}
    
    B -->|Keine Devices| C1["Network Discovery<br/>fehlgeschlagen"]
    B -->|Commands nicht| C2["API Call<br/>fehlgeschlagen"]
    B -->|Timeout| C3["Verbindung<br/>Timeout"]
    B -->|Logs unklar| C4["Logging nicht<br/>aussagekräftig"]
    
    C1 --> D1{SSDP<br/>aktiv?}
    D1 -->|Ja| E1["Fallback:<br/>UseManualIP=true"]
    D1 -->|Nein| E2["Netzwerk<br/>prüfen"]
    
    C2 --> D2{Command<br/>valid?}
    D2 -->|Ja| E3["IP erreichbar?"]
    D2 -->|Nein| E4["QUICK_REFERENCE.md<br/>Commands"]
    
    C3 --> E5["Firewall<br/>Port 5005"]
    
    C4 --> E6["CONFIGURATOR_REFACTOR.md<br/>Logging"]
    
    E1 --> F["✅ Problembehebung<br/>erfolgreich"]
    E2 --> F
    E3 --> F
    E4 --> F
    E5 --> F
    E6 --> F
    
    style A fill:#FF9800,color:#fff
    style F fill:#4CAF50,color:#fff
```

---

**Navigation:** Zurück zu [00_START_HERE.md](./00_START_HERE.md)
