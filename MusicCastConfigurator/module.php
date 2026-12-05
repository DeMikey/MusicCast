<?php

// Include Composer autoloader for MusicCast API
require_once __DIR__ . '/../libs/autoload.php';

/**
 * MusicCast Configurator Modul
 * 
 * Dient zur Erkennung und Verwaltung von Yamaha MusicCast Devices
 * - Automatische Netzwerk-Entdeckung
 * - Manuelle IP-Eingabe als Fallback
 * - Bereitstellung von MusicCast Commands
 */
class MusicCastConfigurator extends IPSModule
{
	// Konstanten für MusicCast API
	private const MUSICCAST_API_PORT = 5005;
	private const MUSICCAST_API_TIMEOUT = 5;
	private const DISCOVERY_TIMEOUT = 10;
	private const DEFAULT_NETWORK_INTERFACE = 0;
	
	// Command-Konstanten
	private const COMMANDS = [
		'playback_play' => '/YamahaExtendedControl/v1/playback/play',
		'playback_stop' => '/YamahaExtendedControl/v1/playback/stop',
		'playback_pause' => '/YamahaExtendedControl/v1/playback/pause',
		'playback_previous' => '/YamahaExtendedControl/v1/playback/previous',
		'playback_next' => '/YamahaExtendedControl/v1/playback/next',
		'volume' => '/YamahaExtendedControl/v1/main/setVolume',
		'mute' => '/YamahaExtendedControl/v1/main/setMute',
	];

	public function Create()
	{
		parent::Create();
		
		// Properties registrieren
		$this->RegisterPropertyInteger('DiscoveryPort', 1900);
		$this->RegisterPropertyInteger('DiscoveryTimeout', 10);
		$this->RegisterPropertyInteger('APIPort', 80);
		$this->RegisterPropertyInteger('NotificationPort', 41100);
		$this->RegisterPropertyInteger('NetworkInterface', self::DEFAULT_NETWORK_INTERFACE);
		$this->RegisterPropertyString('ManualDeviceIP', '');
		$this->RegisterPropertyBoolean('UseManualIP', false);
		
		// Timer für regelmäßige Device-Erkennung
		$this->RegisterTimer('DiscoverDevices', 60000, 'MUCFG_DiscoverDevices($_IPS[\'TARGET\']);');
	}

	public function Destroy()
	{
		parent::Destroy();
		$this->SetTimerInterval('DiscoverDevices', 0);
	}

	public function ApplyChanges()
	{
		parent::ApplyChanges();
		
		$useManualIP = $this->ReadPropertyBoolean('UseManualIP');
		$manualIP = $this->ReadPropertyString('ManualDeviceIP');
		
		if ($useManualIP && empty($manualIP)) {
			$this->LogError('Manuelle IP-Adresse ist erforderlich, wenn manueller Modus aktiviert ist');
			$this->SetStatus(104);
			return;
		}
		
		$this->SetStatus(102);
		$this->SetTimerInterval('DiscoverDevices', 60000);
	}

	/**
	 * Erkennt verfügbare MusicCast Devices im Netzwerk
	 * 
	 * @return void
	 */
	public function DiscoverDevices()
	{
		try {
			$devices = [];
			
			// Versuche Auto-Discovery
			$useManualIP = $this->ReadPropertyBoolean('UseManualIP');
			if ($useManualIP) {
				$manualIP = $this->ReadPropertyString('ManualDeviceIP');
				if (!empty($manualIP)) {
					$device = $this->GetDeviceInfo($manualIP);
					if ($device !== null) {
						$devices[] = $device;
					}
				}
			} else {
				// Netzwerk-basierte Discovery
				$devices = $this->DiscoverDevicesInNetwork();
			}
			
			if (empty($devices)) {
				$this->LogWarning('Keine MusicCast Devices gefunden');
				$this->SetStatus(104);
				return;
			}
			
			$this->SetStatus(102);
			$this->LogMessage(count($devices) . ' MusicCast Device(s) gefunden', KL_MESSAGE);
			
			// Speichere Devices für UI
			$this->UpdateConfiguratorValues($devices);
			
		} catch (Exception $e) {
			$this->LogError('Fehler bei der Geräte-Erkennung: ' . $e->getMessage());
			$this->SetStatus(104);
		}
	}

	/**
	 * Erkennt Devices im lokalen Netzwerk durch Multicast SSDP
	 * 
	 * @return array Gefundene Devices
	 */
	private function DiscoverDevicesInNetwork(): array
	{
		$devices = [];
		
		try {
			$discoveryPort = $this->ReadPropertyInteger('DiscoveryPort');
			$discoveryTimeout = $this->ReadPropertyInteger('DiscoveryTimeout');
			$networkInterface = $this->ReadPropertyInteger('NetworkInterface');
			
			$this->LogMessage("=== DISCOVERY START ===", KL_MESSAGE);
			$this->LogMessage("Port: $discoveryPort, Timeout: ${discoveryTimeout}s, Interface: $networkInterface", KL_MESSAGE);
			
			// Erstelle UDP Socket für Multicast
			$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
			if (!$socket) {
				throw new Exception('Socket konnte nicht erstellt werden');
			}
			$this->LogMessage("Socket erstellt", KL_MESSAGE);
			
			// Socket-Optionen setzen
			socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
			socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => $discoveryTimeout, 'usec' => 0]);
			$this->LogMessage("Socket Optionen gesetzt", KL_MESSAGE);
			
			// Binde Socket an Multicast-Adresse
			if (!socket_bind($socket, '0.0.0.0', $discoveryPort)) {
				throw new Exception('Socket binding fehlgeschlagen');
			}
			$this->LogMessage("Socket an Port $discoveryPort gebunden", KL_MESSAGE);
			
			// Tritt Multicast-Gruppe bei (239.255.255.250:1900)
			// IP_ADD_MEMBERSHIP = 5 (definiert in php_net.h)
			$mreq = inet_pton('239.255.255.250') . pack('N', 0); // 0 = any interface
			$setOptResult = @socket_set_option($socket, IPPROTO_IP, 5, $mreq); // 5 = IP_ADD_MEMBERSHIP
			if ($setOptResult === false) {
				$lastError = socket_last_error($socket);
				$this->LogWarning("Multicast-Join fehlgeschlagen (Fehler: $lastError) - Antworten können nicht empfangen werden");
			} else {
				$this->LogMessage("Multicast-Gruppe beigetreten", KL_MESSAGE);
			}
			
			// Sende SSDP M-SEARCH Anfrage
			$ssdpRequest = "M-SEARCH * HTTP/1.1\r\n"
				. "HOST: 239.255.255.250:1900\r\n"
				. "MAN: \"ssdp:discover\"\r\n"
				. "MX: $discoveryTimeout\r\n"
				. "ST: ssdp:all\r\n"
				. "\r\n";
			
			$this->LogMessage("Sende SSDP M-SEARCH Request....", KL_MESSAGE);
			$sendResult = socket_sendto($socket, $ssdpRequest, strlen($ssdpRequest), 0, '239.255.255.250', $discoveryPort);
			if ($sendResult === false) {
				$this->LogWarning("SSDP Request konnte nicht gesendet werden!");
			} else {
				$this->LogMessage("SSDP Request gesendet ($sendResult bytes)", KL_MESSAGE);
			}
			
			// Sammle Antworten
			$foundIPs = [];
			$startTime = time();
			$receivedCount = 0;
			
			$this->LogMessage("Warte auf Antworten für ${discoveryTimeout}s...", KL_MESSAGE);
			
			while ((time() - $startTime) < $discoveryTimeout) {
				$buffer = '';
				$from = '';
				$port = 0;
				
				$result = @socket_recvfrom($socket, $buffer, 1024, 0, $from, $port);
				
				if ($result === false) {
					// Timeout erreicht oder Fehler
					continue;
				}
				
				$receivedCount++;
				$this->LogMessage("Antwort $receivedCount erhalten von $from:$port", KL_MESSAGE);
				
				// Extrahiere Location Header
				if (preg_match('/LOCATION:\s*([^\r\n]+)/i', $buffer, $matches)) {
					$location = trim($matches[1]);
					$this->LogMessage("Location Header: $location", KL_MESSAGE);
					
					// Parse IP aus URL (z.B. http://192.168.1.100:5005/...)
					if (preg_match('/http:\/\/([0-9.]+):/', $location, $ipMatch)) {
						$ip = $ipMatch[1];
						
						if (!isset($foundIPs[$ip])) {
							$foundIPs[$ip] = true;
							$this->LogMessage("Neue Geräte-IP gefunden: $ip", KL_MESSAGE);
						}
					}
				}
			}
			
			socket_close($socket);
			$this->LogMessage("Socket geschlossen. Insgesamt $receivedCount Antworten erhalten.", KL_MESSAGE);
			
			// Hole Device-Informationen von gefundenen IPs
			$apiPort = $this->ReadPropertyInteger('APIPort');
			$this->LogMessage("Found " . count($foundIPs) . " unique device(s)", KL_MESSAGE);
			
			foreach (array_keys($foundIPs) as $ip) {
				// Versuche Device-Info via HTTP Port 80 zu holen
				$device = $this->GetDeviceInfo($ip, $apiPort);
				if ($device !== null) {
					$devices[] = $device;
				}
			}
			
			$this->LogMessage("=== DISCOVERY END: " . count($devices) . " Devices ===", KL_MESSAGE);
			
		} catch (Exception $e) {
			$this->LogWarning('Multicast Discovery fehlgeschlagen: ' . $e->getMessage());
		}
		
		return $devices;
	}

	/**
	 * Ruft Device-Informationen von einer IP-Adresse ab
	 * 
	 * @param string $ip IP-Adresse des Geräts
	 * @param int $apiPort HTTP Control Port (Standard: 80)
	 * @return array|null Device-Informationen oder null bei Fehler
	 */
	private function GetDeviceInfo(string $ip, int $apiPort = 80): ?array
	{
		try {
			// Versuche Port 5005 (MusicCast Extended Control) zuerst
			$url = "http://$ip:5005/YamahaExtendedControl/v1/system/getSystemInformation";
			
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_TIMEOUT, self::MUSICCAST_API_TIMEOUT);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::MUSICCAST_API_TIMEOUT);
			
			$response = curl_exec($ch);
			$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			$curlError = curl_error($ch);
			curl_close($ch);
			
			// Fallback zu Port 80 wenn Port 5005 nicht verfügbar
			if ($httpCode !== 200) {
				$this->LogMessage("Port 5005 nicht erreichbar bei $ip, versuche Port $apiPort", KL_MESSAGE);
				
				// Versuche Standard HTTP Port
				$url = "http://$ip:$apiPort/YamahaExtendedControl/v1/system/getSystemInformation";
				
				$ch = curl_init();
				curl_setopt($ch, CURLOPT_URL, $url);
				curl_setopt($ch, CURLOPT_TIMEOUT, self::MUSICCAST_API_TIMEOUT);
				curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
				curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::MUSICCAST_API_TIMEOUT);
				
				$response = curl_exec($ch);
				$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
				$curlError = curl_error($ch);
				curl_close($ch);
				
				if ($httpCode !== 200) {
					$this->LogWarning("Konnte Device-Info nicht abrufen von $ip (Port 5005 u. Port $apiPort): HTTP $httpCode, cURL: $curlError");
					return null;
				}
			}
			
			$data = json_decode($response, true);
			if ($data === null) {
				$this->LogWarning("Ungültige JSON-Antwort von $ip");
				return null;
			}
			
			return [
				'ip' => $ip,
				'name' => $data['friendly_name'] ?? 'MusicCast Device',
				'model' => $data['model_name'] ?? 'Unknown',
				'uuid' => $data['device_id'] ?? '',
				'api_version' => $data['api_version'] ?? '1.0'
			];
		} catch (Exception $e) {
			$this->LogWarning("Exception beim Abrufen der Device-Info von $ip: " . $e->getMessage());
			return null;
		}
	}

	/**
	 * Aktualisiert die Configurator-Werte für die UI
	 * 
	 * @param array $devices Gefundene Devices
	 * @return void
	 */
	private function UpdateConfiguratorValues(array $devices)
	{
		// Info: In IP Symcon werden Configurator-Werte normalerweise nicht über Code gespeichert.
		// Die Discovery-Ergebnisse können über das UI angezeigt werden oder
		// werden durch manuelle Instanz-Erstellung hinzugefügt.
		
		$this->LogMessage('Erkennte ' . count($devices) . ' Geräte', KL_MESSAGE);
		
		// Optional: Speichere Device-Liste für interne Verarbeitung
		// (Nicht erforderlich für Configurator-Funktionalität)
	}

	/**
	 * Findet eine bestehende Instanz anhand der Device-IP
	 * 
	 * @param string $ip IP-Adresse
	 * @return int|null Instanz-ID oder null
	 */
	private function FindInstanceByIP(string $ip): ?int
	{
		// Suche nach existierenden MusicCast Device Instanzen
		$instances = IPS_GetInstanceListByModuleID('{332C2875-7503-4054-95BE-250081AF03DF}');
		
		foreach ($instances as $instanceId) {
			$deviceIP = IPS_GetProperty($instanceId, "Host");
			if ($deviceIP === $ip) {
				return $instanceId;
			}
		}
		
		return null;
	}

	/**
	 * Ruft MusicCast Befehle aus
	 * 
	 * @param string $ip Device IP-Adresse
	 * @param string $command Command-Name
	 * @param array $params Command-Parameter
	 * @return bool|array Erfolg oder Antwort-Daten
	 */
	public function ExecuteCommand(string $ip, string $command, array $params = []): bool|array
	{
		try {
			if (!isset(self::COMMANDS[$command])) {
				throw new Exception("Unbekannter Command: $command");
			}
			
			$endpoint = self::COMMANDS[$command];
			$url = "http://$ip:" . self::MUSICCAST_API_PORT . $endpoint;
			
			// Baue Query String für GET Parameter
			if (!empty($params)) {
				$url .= '?' . http_build_query($params);
			}
			
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_TIMEOUT, self::MUSICCAST_API_TIMEOUT);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::MUSICCAST_API_TIMEOUT);
			
			$response = curl_exec($ch);
			$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			
			if ($httpCode !== 200) {
				$this->LogError("Command $command fehlgeschlagen (HTTP $httpCode)");
				return false;
			}
			
			$data = json_decode($response, true);
			$this->LogMessage("Command $command ausgeführt auf $ip", KL_MESSAGE);
			
			return $data ?? true;
		} catch (Exception $e) {
			$this->LogError('Fehler beim Ausführen des Commands: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Ruft eine geschützte Eigenschaft eines Objekts ab
	 * 
	 * @param object $obj Objekt
	 * @param string $property Eigenschaftsname
	 * @return mixed Eigenschaftswert
	 */
	protected function GetObjectProperty($obj, string $property)
	{
		$propertyGetter = Closure::bind(
			function($prop) {
				return $this->$prop;
			},
			$obj,
			$obj
		);
		return $propertyGetter($property);
	}

	/**
	 * Protokolliert eine Fehlermeldung
	 * 
	 * @param string $message Nachricht
	 * @return void
	 */
	private function LogError(string $message)
	{
		parent::LogMessage($message, KL_ERROR);
	}

	/**
	 * Protokolliert eine Warnmeldung
	 * 
	 * @param string $message Nachricht
	 * @return void
	 */
	private function LogWarning(string $message)
	{
		parent::LogMessage($message, KL_WARNING);
	}

	/**
	 * Get available network interfaces
	 * Returns options for form field
	 */
	/**
	 * Generate form.json with current network interfaces
	 * This is called during module initialization to populate the form with real IPs
	 */
	public function GetFormData(): string
	{
		// Get network interfaces
		$networkInfo = Sys_GetNetworkInfo();
		$interfaces = [];
		
		if ($networkInfo && is_array($networkInfo)) {
			$index = 0;
			foreach ($networkInfo as $interface) {
				$ifName = isset($interface['Interface']) ? $interface['Interface'] : "Interface $index";
				$ip = isset($interface['IP']) ? $interface['IP'] : '';
				$status = isset($interface['Status']) ? $interface['Status'] : 'disconnected';
				
				// Only show active interfaces
				if ($status !== 'disconnected' && !empty($ip)) {
					$interfaces[] = [
						'caption' => "$ifName ($ip)",
						'value' => (string)$index
					];
				}
				
				$index++;
			}
		}
		
		// Fallback
		if (empty($interfaces)) {
			$interfaces = [
				['caption' => 'Interface 0', 'value' => '0'],
				['caption' => 'Interface 1', 'value' => '1'],
				['caption' => 'Interface 2', 'value' => '2'],
				['caption' => 'Interface 3', 'value' => '3']
			];
		}
		
		return json_encode($interfaces);
	}

	/**
	 * Get network interface options for form field
	 * Returns array with IP addresses
	 */
	public function GetNetworkOptions(): array
	{
		error_log("DEBUG: GetNetworkOptions() aufgerufen!");
		$options = [];
		
		try {
			error_log("DEBUG: Rufe Sys_GetNetworkInfo() auf...");
			$networkInfo = Sys_GetNetworkInfo();
			error_log("DEBUG: Sys_GetNetworkInfo() returned: " . json_encode($networkInfo));
			
			if ($networkInfo && is_array($networkInfo)) {
				error_log("DEBUG: NetworkInfo ist array mit " . count($networkInfo) . " Elementen");
				$index = 0;
				foreach ($networkInfo as $interface) {
					error_log("DEBUG: Interface $index: " . json_encode($interface));
					$ifName = isset($interface['Interface']) ? $interface['Interface'] : "Interface $index";
					$ip = isset($interface['IP']) ? $interface['IP'] : '';
					$status = isset($interface['Status']) ? $interface['Status'] : 'disconnected';
					
					error_log("DEBUG: Interface $index - Name: $ifName, IP: $ip, Status: $status");
					
					// Only show active, configured interfaces
					if ($status !== 'disconnected' && !empty($ip)) {
						$caption = "$ifName ($ip)";
						$options[] = [
							'caption' => $caption,
							'value' => $index
						];
						error_log("DEBUG: Hinzugefügt: $caption");
					}
					$index++;
				}
			} else {
				error_log("DEBUG: NetworkInfo ist null oder nicht array");
			}
		} catch (Exception $e) {
			error_log("DEBUG: Exception: " . $e->getMessage());
			$this->LogWarning("GetNetworkOptions fehlgeschlagen: " . $e->getMessage());
		}
		
		error_log("DEBUG: Optionen vor Fallback: " . count($options));
		
		// Fallback: return at least some options
		if (empty($options)) {
			error_log("DEBUG: Nutze Fallback");
			$options = [
				['caption' => 'Interface 0', 'value' => 0],
				['caption' => 'Interface 1', 'value' => 1],
				['caption' => 'Interface 2', 'value' => 2],
				['caption' => 'Interface 3', 'value' => 3]
			];
		}
		
		error_log("DEBUG: Rückgabe " . count($options) . " Optionen: " . json_encode($options));
		return $options;
	}

	/**
	 * Get available network interfaces using native IP Symcon function
	 * Returns options for form field
	 */
	public function GetNetworkInterfaces(): array
	{
		$interfaces = [];
		
		try {
			// Use native IP Symcon function to get network info
			$networkInfo = Sys_GetNetworkInfo();
			
			$this->LogMessage("GetNetworkInterfaces aufgerufen. NetworkInfo-Count: " . (is_array($networkInfo) ? count($networkInfo) : 0), KL_MESSAGE);
			
			if ($networkInfo && is_array($networkInfo)) {
				$index = 0;
				
				foreach ($networkInfo as $interface) {
					// Extract information from network interface
					$ifName = isset($interface['Interface']) ? $interface['Interface'] : "Interface $index";
					$ip = isset($interface['IP']) ? $interface['IP'] : 'unknown';
					$status = isset($interface['Status']) ? $interface['Status'] : 'unknown';
					
					$this->LogMessage("Interface $index: $ifName, IP: $ip, Status: $status", KL_MESSAGE);
					
					// Only show active interfaces
					if ($status !== 'disconnected' && !empty($ip)) {
						$caption = "$ifName ($ip)";
						
						// Add additional info if available
						if (isset($interface['Netmask'])) {
							$caption .= " [" . $interface['Netmask'] . "]";
						}
						
						$interfaces[] = [
							'caption' => $caption,
							'value' => $index
						];
						
						$this->LogMessage("Hinzugefügt: $caption", KL_MESSAGE);
					}
					
					$index++;
				}
			}
			
			// Fallback: provide default options if no interfaces found
			if (empty($interfaces)) {
				$this->LogWarning("Keine aktiven Netzwerk-Interfaces gefunden, verwende Defaults");
				$interfaces = [
					['caption' => 'Interface 0 (Standard)', 'value' => 0],
					['caption' => 'Interface 1', 'value' => 1],
					['caption' => 'Interface 2', 'value' => 2],
					['caption' => 'Interface 3', 'value' => 3]
				];
			}
			
		} catch (Exception $e) {
			$this->LogWarning("GetNetworkInterfaces fehlgeschlagen: " . $e->getMessage());
			
			// Fallback
			$interfaces = [
				['caption' => 'Interface 0 (Standard)', 'value' => 0],
				['caption' => 'Interface 1', 'value' => 1],
				['caption' => 'Interface 2', 'value' => 2],
				['caption' => 'Interface 3', 'value' => 3]
			];
		}
		
		return $interfaces;
	}
}
?>
