# IPSMusicCastDevice - Architecture & Diagrams

## 🏗️ Module Architecture

```mermaid
graph TB
    subgraph Core ["Core Module"]
        Create["Create()"]
        Destroy["Destroy()"]
        ApplyChanges["ApplyChanges()"]
    end
    
    subgraph Config ["Configuration"]
        Props["RegisterProperties()"]
        Vars["RegisterVariables()"]
        Timers["RegisterTimers()"]
    end
    
    subgraph Data ["Data Processing"]
        RcvData["ReceiveData()"]
        ProcBuf["ProcessBufferData()"]
        Main["ProcessMainSection()"]
        NetUSB["ProcessNetUSBSection()"]
        Dist["ProcessDistSection()"]
    end
    
    subgraph Action ["Action Handling"]
        ReqAction["RequestAction()"]
        Coord["HandleCoordinatorAction()"]
        Slave["HandleSlaveAction()"]
    end
    
    subgraph Util ["Utilities"]
        Log["Logging"]
        Cache["Cache Mgmt"]
        Files["File Ops"]
    end
    
    Create --> Props
    Create --> Vars
    Create --> Timers
    ApplyChanges --> Props
    
    RcvData --> ProcBuf
    ProcBuf --> Main
    ProcBuf --> NetUSB
    ProcBuf --> Dist
    
    ReqAction --> Coord
    ReqAction --> Slave
    
    Coord --> Log
    Slave --> Log
    RcvData --> Log
    Cache --> Files
```

---

## 🔄 Data Flow Diagram

```mermaid
sequenceDiagram
    participant UDP as UDP Socket
    participant Device as IPSMusicCastDevice
    participant Buffer as SetBuffer()
    participant Var as SetValue()
    participant Logs as Logging
    
    UDP->>Device: ReceiveData(JSON)
    Device->>Device: Validate JSON
    Device->>Buffer: SetBuffer("Buffer", data)
    Device->>Device: ProcessBufferData()
    
    alt Main Section
        Device->>Device: ProcessMainSection()
        Device->>Var: Mute, Volume, Input
        Device->>Var: Power, SignalInfo
    else NetUSB Section
        Device->>Device: ProcessNetUSBSection()
        Device->>Var: PlayTime
        Device->>Var: Favorite/Preset
    else Dist Section
        Device->>Device: ProcessDistSection()
        Device->>Device: updateCoordinatorStatus()
    end
    
    Device->>Logs: LogMessage("...")
    Device->>Device: SetStatus(102)
```

---

## 🎮 Action Flow Diagram

```mermaid
flowchart LR
    User["User Action<br/>SetValue()"]
    ReqAction["RequestAction()"]
    
    User -->|Power| SetPower["SetPower()"]
    User -->|Volume| SetVolume["SetVolume()"]
    User -->|Mute| SetMute["SetMute()"]
    User -->|Play| SetPlayback["SetPlaybackState()"]
    User -->|Input| SetInput["SetInput()"]
    User -->|Next| PlayNext["PlayNext()"]
    User -->|Prev| PlayPrev["PlayPrevious()"]
    User -->|Shuffle| ToggleShuffle["ToggleShuffle()"]
    User -->|Repeat| ToggleRepeat["ToggleRepeat()"]
    User -->|Favorite| PlayFav["PlayFavorite()"]
    
    ReqAction -->|Coordinator| SetPower
    ReqAction -->|Coordinator| SetVolume
    ReqAction -->|Coordinator| SetMute
    ReqAction -->|Coordinator| SetPlayback
    ReqAction -->|Coordinator| SetInput
    ReqAction -->|Coordinator| PlayNext
    ReqAction -->|Coordinator| PlayPrev
    ReqAction -->|Coordinator| ToggleShuffle
    ReqAction -->|Coordinator| ToggleRepeat
    ReqAction -->|Coordinator| PlayFav
    
    ReqAction -->|Slave| SetPower
    ReqAction -->|Slave| SetVolume
    ReqAction -->|Slave| SetMute
    
    SetPower -->|Exception| Catch["Catch Exception"]
    SetVolume -->|Exception| Catch
    SetMute -->|Exception| Catch
    
    Catch -->|Log Error| ErrorLog["LogError()"]
    Catch -->|Set Status| Status201["SetStatus(201)"]
    
    SetPower -->|Success| SetVal["SetValue()"]
    SetVolume -->|Success| SetVal
    SetMute -->|Success| SetVal
    
    SetVal -->|Update| Symcon["Symcon Variable"]
    ErrorLog -->|Continue| Return["Return"]
```

---

## 📊 Module State Machine

```mermaid
stateDiagram-v2
    [*] --> Created: Create()
    
    Created --> Configured: ApplyChanges()
    
    Configured --> Online: Device Ping OK
    Configured --> Offline: Device Unreachable
    
    Online --> Processing: ReceiveData()
    Online --> Offline: Timeout/No Response
    
    Processing --> Online: Data Processed
    Processing --> Error: Exception
    
    Offline --> Online: Device Response
    Offline --> CheckingIP: updateSpeakerIP()
    
    CheckingIP --> Online: IP Valid
    CheckingIP --> Offline: IP Invalid
    
    Error --> Online: Recovery Attempt
    Error --> Offline: Too Many Errors
    
    note right of Online
        Status Code: 102
        Variables Updating
    end note
    
    note right of Offline
        Status Code: 104
        No Variable Updates
    end note
    
    note right of Error
        Status Code: 201
        Check Logs
    end note
```

---

## 🎯 Module Lifecycle

```mermaid
graph TD
    A["Module Created<br/>new IPSMusicCastDevice"]
    
    A --> B["Create()"]
    B --> B1["RegisterProperties()"]
    B --> B2["RegisterVariables()"]
    B --> B3["RegisterTimers()"]
    
    B1 --> C["ApplyChanges()"]
    B2 --> C
    B3 --> C
    
    C --> C1["ValidateProperties()"]
    C --> C2["ConnectParent()"]
    C --> C3["SetInitialValues()"]
    C --> C4["SetStatus102"]
    
    C1 -.->|Error| C5["SetStatus201"]
    
    C4 --> D["Timer Runs<br/>every 2s"]
    
    D --> D1["subscribeDevice()"]
    D --> D2["DeviceSetup()"]
    
    D2 --> D3["CreateInputProfile()"]
    D2 --> D4["CreateFavoriteProfile()"]
    D2 --> D5["updateSpeakerIP()"]
    D2 --> D6["updateCoordinatorStatus()"]
    
    D1 --> E["Running"]
    D2 --> E
    
    E --> F["ReceiveData<br/>from UDP"]
    E --> G["User Action<br/>RequestAction"]
    
    F --> H["Process & Update"]
    G --> I["Control Device"]
    
    H --> E
    I --> E
    
    E --> J["Destroy()"]
    J --> K["Module Stopped"]
```

---

## 🏪 Buffer Processing Structure

```mermaid
graph TD
    A["ReceiveData<br/>JSON String"]
    
    A --> B["Parse JSON"]
    B --> C{Valid?}
    
    C -->|No| C1["LogWarning"]
    C1 --> C2["Return"]
    
    C -->|Yes| D["SetBuffer"]
    D --> E["ProcessBufferData"]
    
    E --> F{Check<br/>device_id}
    F -->|No Match| G["Return"]
    F -->|Match| H["Determine Section"]
    
    H --> I1["key == main?"]
    H --> I2["key == netusb?"]
    H --> I3["key == dist?"]
    
    I1 -->|Yes| J1["ProcessMainSection"]
    I1 -->|No| H2["Next"]
    
    I2 -->|Yes| J2["ProcessNetUSBSection"]
    I2 -->|No| H2
    
    I3 -->|Yes| J3["ProcessDistSection"]
    I3 -->|No| H2
    
    J1 --> K["Update Variables"]
    J2 --> K
    J3 --> K
    
    K --> L["SetStatus102"]
    
    H2 --> M["Return"]
```

---

## 🎮 Coordinator vs Slave Actions

```mermaid
graph TD
    A["RequestAction<br/>Ident, Value"]
    
    A --> B{IsCoordinator?}
    
    B -->|Yes| C["HandleCoordinatorAction"]
    B -->|No| D["HandleSlaveAction"]
    
    C --> C1["case Power"]
    C --> C2["case Volume"]
    C --> C3["case Mute"]
    C --> C4["case State"]
    C --> C5["case Input"]
    C --> C6["case Previous"]
    C --> C7["case Next"]
    C --> C8["case Shuffle"]
    C --> C9["case Repeat"]
    C --> C10["case Favorite"]
    
    D --> D1["case Power"]
    D --> D2["case Volume"]
    D --> D3["case Mute"]
    D --> D4["case default<br/>Exception"]
    
    C1 --> E["SetPower"]
    C2 --> F["SetVolume"]
    C3 --> G["SetMute"]
    C4 --> H["SetPlaybackState"]
    C5 --> I["SetInput"]
    C6 --> J["PlayPrevious"]
    C7 --> K["PlayNext"]
    C8 --> L["ToggleShuffle"]
    C9 --> M["ToggleRepeat"]
    C10 --> N["PlayFavorite"]
    
    D1 --> E
    D2 --> F
    D3 --> G
    D4 --> X["Exception"]
    
    E --> Y["Try-Catch"]
    F --> Y
    G --> Y
    H --> Y
    I --> Y
    J --> Y
    K --> Y
    L --> Y
    M --> Y
    N --> Y
    X --> Y
    
    Y -->|Success| Z1["SetValue"]
    Y -->|Error| Z2["LogError<br/>SetStatus201"]
```

---

## 🔐 Error Handling Flow

```mermaid
graph TD
    A["Any Method Call"]
    
    A --> B["try"]
    B --> C["Execute Logic"]
    
    C -->|Success| D["SetStatus102"]
    C -->|Exception| E["catch Exception"]
    
    E --> F["$e->getMessage()"]
    F --> G["LogError<br/>+ Full Details"]
    
    G --> H["SetStatus201"]
    H --> I["Return/Continue"]
    
    I --> J["System Stable<br/>No Crash!"]
    
    style B fill:#90EE90
    style E fill:#FFB6C6
    style J fill:#87CEEB
```

---

## 📱 Variable Hierarchy

```mermaid
graph TD
    A["IPSMusicCastDevice<br/>Instance"]
    
    A --> P1["Control Variables"]
    A --> P2["Info Variables"]
    
    P1 --> P1A["Power<br/>boolean"]
    P1 --> P1B["Volume<br/>integer 0-60"]
    P1 --> P1C["Mute<br/>boolean"]
    P1 --> P1D["State<br/>integer 201/202/203"]
    P1 --> P1E["Previous<br/>button"]
    P1 --> P1F["Next<br/>button"]
    P1 --> P1G["Input<br/>dropdown"]
    P1 --> P1H["Favorite<br/>dropdown"]
    P1 --> P1I["Shuffle<br/>boolean"]
    P1 --> P1J["Repeat<br/>boolean"]
    
    P2 --> P2A["GroupName<br/>string"]
    P2 --> P2B["Playtime<br/>string HH:MM:SS"]
    P2 --> P2C["Title<br/>string"]
    P2 --> P2D["Artist<br/>string"]
    P2 --> P2E["Album<br/>string"]
    P2 --> P2F["AlbumArt<br/>HTML"]
```

---

## 🔄 Timer-Based Operations

```mermaid
timeline
    title Device Update Cycle (2 Seconds)
    
    section Timer
        T=0s : subscribeDevicesTimer fires
        T=0s : subscribeDevice() called
        T=0s : updateSpeakerIP() verifies IP
        
    section Processing
        T=100ms : PingDevice() checks connectivity
        T=200ms : Device responds OK
        T=300ms : Cache cleared
        
    section Setup (Once)
        T=0s : setupOneTimeTimer fires
        T=0s : DeviceSetup() runs
        T=100ms : CreateInputProfile()
        T=200ms : CreateFavoriteProfile()
        T=300ms : updateCoordinatorStatus()
        T=400ms : signalInfoUpdated()
        
    section Result
        T=2s : Both timers stopped/rescheduled
        T=2s : Wait for next cycle or ReceiveData()
```

---

## 🎯 Troubleshooting Decision Tree

```mermaid
graph TD
    A["Device Not Responding"]
    
    A --> B{Status Code?}
    
    B -->|102| B1["Check Logs"]
    B1 --> B1A{Error<br/>Messages?}
    B1A -->|Yes| B1B["Check Details"]
    B1A -->|No| B1C["Variable Update OK"]
    
    B -->|104| B2["Device Offline"]
    B2 --> B2A["Check IP Address"]
    B2A --> B2B{IP<br/>Valid?}
    B2B -->|Yes| B2B1["Check Network"]
    B2B -->|No| B2B2["Update Property<br/>Host"]
    
    B -->|201| B3["Module Error"]
    B3 --> B3A["Check Logs<br/>for [ERROR]"]
    B3A --> B3B{Found?}
    B3B -->|Yes| B3B1["Fix Issue"]
    B3B -->|No| B3B2["Restart Module"]
    
    B1C --> C["Variables<br/>Updating"]
    B2B1 --> D{Reachable<br/>Now?}
    D -->|Yes| E["Update IP<br/>MUC_updateSpeakerIP"]
    D -->|No| F["Check Device<br/>Power/Network"]
    
    B3B1 --> G["ApplyChanges"]
    B3B2 --> G
    
    B2B2 --> G
    E --> G
    
    G --> H["Wait 2s"]
    H --> B
```

---

## 📊 Memory & Performance

```mermaid
graph LR
    A["Module Loaded"]
    A --> B["Properties<br/>~50 bytes"]
    B --> C["Variables<br/>~500 bytes"]
    C --> D["Buffers<br/>~10 KB"]
    D --> E["Total<br/>~11 KB"]
    
    E --> F["Per Timer Cycle"]
    F --> F1["ProcessData<br/>+1 KB"]
    F --> F2["Logging<br/>+0.1 KB"]
    F --> F3["Cache Clear<br/>0 KB"]
    
    F1 --> G["Minimal<br/>Footprint"]
    F2 --> G
    F3 --> G
    
    style E fill:#90EE90
    style G fill:#87CEEB
```

---

## 🔗 Dependency Chain

```mermaid
graph TD
    A["IPSMusicCastDevice<br/>Module"]
    
    A --> B["UDP Socket<br/>Parent"]
    A --> C["Variable Profiles"]
    A --> D["IPS Functions"]
    
    B --> B1["{82347F20-...}"]
    
    C --> C1["MUC_Mute"]
    C --> C2["MUC_Volume"]
    C --> C3["MUC_State"]
    C --> C4["MUC_Previous"]
    C --> C5["MUC_Next"]
    C --> C6["MUC_Input_[ID]<br/>Dynamic"]
    C --> C7["MUC_Favorite_[ID]<br/>Dynamic"]
    
    D --> D1["IPS_LogMessage"]
    D --> D2["IPS_GetVariable"]
    D --> D3["IPS_SetPosition"]
    D --> D4["IPS_CreateVariableProfile"]
    D --> D5["SetValue"]
    D --> D6["GetValue"]
```

---

**Last Updated:** 2026-12-04  
**Architecture Version:** 2.0  
**Diagrams:** 12 Mermaid Visualizations
