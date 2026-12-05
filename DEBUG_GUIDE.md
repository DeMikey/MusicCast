# Debug & Testing Guide - MusicCast Modules

## 🧪 Schritt-für-Schritt Testing

### Phase 1: Multicast Discovery (Port 1900)

#### Test 1.1: Socket erstellen
```php
// Prüfe ob socket_create() funktioniert
$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
if (!$socket) {
    echo "FEHLER: Socket konnte nicht erstellt werden";
} else {
    echo "OK: Socket erstellt";
    socket_close($socket);
}
```

#### Test 1.2: Multicast-Beitritt
```php
$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);

// Versuche Multicast-Gruppe beizutreten
$mreq = inet_pton('239.255.255.250') . pack('N', 0);
$result = socket_set_option($socket, IPPROTO_IP, IP_ADD_MEMBERSHIP, $mreq);

if (!$result) {
    echo "FEHLER: Multicast-Beitritt fehlgeschlagen";
    echo "    → Firewall blockiert Multicast?";
    echo "    → Netzwerk-Interface nicht aktiv?";
} else {
    echo "OK: Multicast-Gruppe beigetreten";
}
socket_close($socket);
```

#### Test 1.3: Netzwerk-Verbindung prüfen
```bash
# Windows (PowerShell):
ping 239.255.255.250

# Linux:
ping -c 1 239.255.255.250

# Mit tcpdump lauschen:
sudo tcpdump -i any -n host 239.255.255.250 and port 1900
```

#### Test 1.4: SSDP M-SEARCH manuell
```bash
# Linux:
echo -e "M-SEARCH * HTTP/1.1\r\nHOST: 239.255.255.250:1900\r\nMAN: \"ssdp:discover\"\r\nMX: 10\r\nST: ssdp:all\r\n\r\n" | nc -u -w3 239.255.255.250 1900

# Windows (PowerShell):
$socket = New-Object System.Net.Sockets.UdpClient
$socket.Send([byte[]][char[]]"M-SEARCH * HTTP/1.1`r`nHOST: 239.255.255.250:1900`r`nMAN: `"ssdp:discover`"`r`nMX: 10`r`nST: ssdp:all`r`n`r`n", (("M-SEARCH * HTTP/1.1`r`nHOST: 239.255.255.250:1900`r`nMAN: `"ssdp:discover`"`r`nMX: 10`r`nST: ssdp:all`r`n`r`n").Length), "239.255.255.250", 1900)
```

#### Erwartete Ausgabe:
```
HTTP/1.1 200 OK
CACHE-CONTROL: max-age = 1800
EXT:
LOCATION: http://192.168.128.132:5005/...
SERVER: Linux/2.x.x UPnP/1.0 Yamaha UPnP/1.0
...
```

---

### Phase 2: HTTP Control (Port 80 & 5005)

#### Test 2.1: Port 5005 erreichbar?
```bash
curl -v http://192.168.128.132:5005/YamahaExtendedControl/v1/system/getSystemInformation
```

**Erfolgreiche Antwort (HTTP 200):**
```json
{
  "friendly_name": "My Device",
  "model_name": "RX-V3900",
  "device_id": "00A0DEXXXXXX",
  "api_version": "1.20"
}
```

**Fehlgeschlagen (cURL error 7):**
```
FEHLER: Failed to connect to 192.168.128.132 port 5005
```

#### Test 2.2: Port 80 erreichbar?
```bash
curl -v http://192.168.128.132:80/YamahaExtendedControl/v1/system/getSystemInformation
```

#### Test 2.3: Welcher Port antwortet?
```bash
# Teste beide Ports parallel
timeout 5 bash -c '</dev/tcp/192.168.128.132/5005' && echo "Port 5005: OK" || echo "Port 5005: FEHLER"
timeout 5 bash -c '</dev/tcp/192.168.128.132/80' && echo "Port 80: OK" || echo "Port 80: FEHLER"
```

#### Test 2.4: Device-Info Struktur prüfen
```php
$url = "http://192.168.128.132:80/YamahaExtendedControl/v1/system/getSystemInformation";
$response = json_decode(file_get_contents($url), true);

// Prüfe notwendige Felder
$required = ['friendly_name', 'model_name', 'device_id', 'api_version'];
foreach ($required as $field) {
    if (!isset($response[$field])) {
        echo "WARNUNG: Feld '$field' fehlt";
    }
}
```

---

### Phase 3: UDP Notifications (Port 41100)

#### Test 3.1: UDP Socket erstellen
```php
$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);

$result = socket_bind($socket, '0.0.0.0', 41100);
if (!$result) {
    echo "FEHLER: Kann nicht auf Port 41100 binden";
    echo "    → Port bereits in Verwendung?";
    echo "    → Keine Berechtigung (Root erforderlich)?";
} else {
    echo "OK: Gebunden auf Port 41100";
}
socket_close($socket);
```

#### Test 3.2: Notifications empfangen (5 Sekunden warten)
```php
$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 5, 'usec' => 0]);
socket_bind($socket, '0.0.0.0', 41100);

echo "Höre auf Port 41100 (5 Sekunden)...\n";

$buffer = '';
$from = '';
$port = 0;

$result = @socket_recvfrom($socket, $buffer, 4096, 0, $from, $port);

if ($result === false) {
    echo "TIMEOUT: Keine Notifications empfangen\n";
    echo "    → Device sendet keine Notifications?";
    echo "    → Falsche Port-Nummer?";
    echo "    → Firewall blockiert UDP 41100?";
} else {
    echo "OK: Notification von $from:$port\n";
    echo "Daten:\n";
    var_dump(json_decode($buffer, true));
}

socket_close($socket);
```

#### Test 3.3: Mit netcat lauschen
```bash
# Linux:
nc -u -l 0.0.0.0 41100

# Windows (PowerShell):
$listener = New-Object System.Net.Sockets.UdpClient(41100)
while ($true) {
    $endpoint = New-Object System.Net.IPEndPoint([System.Net.IPAddress]::Any, 0)
    $data = $listener.Receive([ref]$endpoint)
    [System.Text.Encoding]::UTF8.GetString($data)
}
```

#### Test 3.4: Notification-Format prüfen
```php
$notification = json_decode($buffer, true);

// Prüfe auf wichtige Felder
$fields = ['power', 'volume', 'mute', 'play_info_type'];
foreach ($fields as $field) {
    if (isset($notification[$field])) {
        echo "✓ $field: " . json_encode($notification[$field]) . "\n";
    } else {
        echo "⚠ $field: FEHLT\n";
    }
}
```

---

## 🔍 Häufige Fehler & Lösungen

### Fehler: "Socket konnte nicht erstellt werden"
```
URSACHE: socket_* Funktionen nicht verfügbar
LÖSUNG:
- Prüfe php.ini: extension=sockets
- Starte PHP-FPM neu
- Prüfe ob PHP im CLI-Mode läuft
```

### Fehler: "Multicast-Beitritt fehlgeschlagen"
```
URSACHE: Firewall blockiert UDP 1900
LÖSUNG:
- Prüfe Firewall-Regeln:
  sudo ufw allow 1900/udp
  
- Oder IP-Tabellen (Linux):
  sudo iptables -A INPUT -p udp --dport 1900 -j ACCEPT
  
- Oder Windows Firewall:
  "Eingangsregeln" → "Neue Regel" → UDP Port 1900
```

### Fehler: "Port 5005 nicht erreichbar, versuche Port 80"
```
URSACHE: Device hat Extended Control API deaktiviert
LÖSUNG:
- Das ist OK! Fallback zu Port 80 aktiviert
- Port 80 ist Standard-HTTP Interface
- Sollte auf jedem Device funktionieren
```

### Fehler: "Kann nicht auf Port 41100 binden"
```
URSACHE: Port bereits in Verwendung
LÖSUNG:
1. Finde Prozess der Port nutzt:
   # Linux:
   sudo lsof -i :41100
   
   # Windows:
   netstat -ano | findstr :41100

2. Beende Prozess oder nutze anderen Port:
   RegisterPropertyInteger('NotificationPort', 41101);

3. Oder erhöhe Verbindungen:
   socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
```

### Fehler: "cURL error 7: Failed to connect"
```
URSACHE: Device nicht erreichbar auf diesem Port
LÖSUNG:
1. Prüfe Device-IP:
   ping 192.168.128.132
   
2. Prüfe ob Port offen ist:
   nmap -p 80,5005 192.168.128.132
   
3. Prüfe Device-Einstellungen:
   - Web-Interface: http://192.168.128.132:80/
   - Falls Port 80 nicht funktioniert, nutze 5005
   
4. Firewall auf Device:
   - Manche Devices haben interne Firewall
   - Prüfe Device-Einstellungen
```

### Fehler: "Timeout bei UDP-Notifications"
```
URSACHE: Device sendet keine Notifications
LÖSUNG:
1. Prüfe ob Device neue Notifications unterstützt:
   - Manche alte Modelle haben keine UDP-Updates
   - Dann nur HTTP-Polling möglich
   
2. Prüfe Subscriptions:
   - Muss explizit angefordert werden
   - Siehe subscribeDevice() Methode
   
3. Erhöhe Timeout:
   socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 300, 'usec' => 0]);
```

---

## 📊 Log-Interpretation

### Erfolgreiche Discovery
```
05.12.2026 12:30:00 | INFO  | Starte Multicast Discovery auf Port 1900 mit Timeout 10s
05.12.2026 12:30:00 | INFO  | Sende SSDP M-SEARCH Anfrage
05.12.2026 12:30:01 | INFO  | Multicast Response von: 192.168.128.132
05.12.2026 12:30:02 | INFO  | Found 1 unique device(s)
05.12.2026 12:30:02 | INFO  | 1 MusicCast Device(s) gefunden
```

### Fallback Port 80
```
05.12.2026 12:30:02 | INFO  | Port 5005 nicht erreichbar bei 192.168.128.132, versuche Port 80
05.12.2026 12:30:03 | INFO  | Device-Info erfolgreich abgerufen
```

### Notifications aktiv
```
05.12.2026 12:30:30 | INFO  | Listening for UDP notifications on port 41100
05.12.2026 12:30:30 | INFO  | UDP Listener gebunden auf Port 41100
05.12.2026 12:30:35 | INFO  | Notification empfangen von 192.168.128.132:40000
05.12.2026 12:30:35 | INFO  | Volume aktualisiert: 35
05.12.2026 12:30:36 | INFO  | Power aktualisiert: on
```

### Fehlerhafte Discovery
```
05.12.2026 12:30:00 | WARN  | Multicast Discovery fehlgeschlagen: Multicast-Beitritt fehlgeschlagen
05.12.2026 12:31:00 | WARN  | Keine MusicCast Devices gefunden
```

---

## 🛠️ Debugging-Tipps

### 1. Verbose Logging aktivieren
```php
// In module.php:
private function DiscoverDevicesInNetwork(): array {
    // Vor jeder wichtigen Operation:
    $this->LogMessage("DEBUG: Variable_name = " . json_encode($var), KL_MESSAGE);
}
```

### 2. Netzwerk-Traffic sniffend
```bash
# Linux (tcpdump):
sudo tcpdump -i any -n port 1900 or port 80 or port 41100

# Mit Filtering:
sudo tcpdump -i any -n host 192.168.128.132 -w capture.pcap
wireshark capture.pcap
```

### 3. PHP CLI testen
```php
// script.php
<?php
require_once __DIR__ . '/libs/autoload.php';

$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
var_dump($socket);

$mreq = inet_pton('239.255.255.250') . pack('N', 0);
$result = socket_set_option($socket, IPPROTO_IP, IP_ADD_MEMBERSHIP, $mreq);
var_dump($result);

// ... weitere Tests ...
?>
```

```bash
php script.php
```

### 4. Device-Response formatieren
```php
$response = file_get_contents('http://192.168.128.132:80/...');
echo json_encode(json_decode($response), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
```

---

## ✅ Verification Checklist

### Discovery-Test
- [ ] Socket erstellt OK
- [ ] Multicast-Gruppe beigetreten OK
- [ ] SSDP M-SEARCH gesendet OK
- [ ] Responses empfangen OK
- [ ] IPs extrahiert OK
- [ ] Device-Info abgerufen OK
- [ ] Log zeigt "X Device(s) gefunden"

### Control-Test
- [ ] Port 5005 erreichbar ODER
- [ ] Port 80 erreichbar
- [ ] JSON-Response gültig
- [ ] friendly_name vorhanden
- [ ] device_id vorhanden

### Notification-Test
- [ ] Socket auf Port 41100 gebunden
- [ ] Daten empfangen nach ~5 Sekunden
- [ ] JSON parsbar
- [ ] Mindestens 1 Feld vorhanden (power, volume, etc.)
- [ ] Variablen aktualisiert sich

---

**Version:** 1.0  
**Letztes Update:** Dezember 2026
