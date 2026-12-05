<?php

// Include Composer autoloader for MusicCast API
require_once __DIR__ . '/../libs/autoload.php';

/**
 * MusicCast Gateway Modul
 * 
 * Zentrale Netzwerk-Schnittstelle für alle MusicCast Module:
 * - Erkennt Yamaha MusicCast Devices (SSDP auf UDP 1900, Prüfung per HTTP)
 *   und stellt sie dem MusicCast Configurator zur Verfügung (Push und Pull)
 * - Führt HTTP-Requests der MusicCast Device Instanzen aus (ForwardData 'Request')
 * - Empfängt die UDP-Notifications der Geräte (Port 41100) über den UDP Socket
 *   als Parent und leitet sie an die Device Instanzen weiter
 * - Manuelle IP-Eingabe als Fallback
 */
class MusicCastGateway extends IPSModule
{
	// Daten-GUIDs für die Kommunikation mit Configurator und Devices
	private const DATA_ID_TO_GATEWAY = '{D1A21138-9C67-4F56-97F9-A26B53ADCB53}';
	private const DATA_ID_TO_CONFIGURATOR = '{23F47FCE-845E-409A-BDA7-81E031560A26}';
	private const DATA_ID_TO_DEVICES = '{6FC7D3C4-3846-4C03-9F23-51F78DA5CD65}';
	
	// UDP Socket I/O, über den die Notifications der Geräte empfangen werden
	private const UDP_SOCKET_MODULE_ID = '{82347F20-F541-41E1-AC5B-A636FD3AE2D8}';
	
	private const DISCOVERY_INTERVAL_MS = 60000;
	
	// Konstanten für MusicCast API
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
		
		// Legt bei Bedarf automatisch den UDP Socket für die Notifications an
		$this->ConnectParent(self::UDP_SOCKET_MODULE_ID);
		
		// Timer für regelmäßige Device-Erkennung (wird in ApplyChanges gestartet)
		$this->RegisterTimer('DiscoverDevices', 0, 'MUGW_DiscoverDevices($_IPS[\'TARGET\']);');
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
			$this->SetTimerInterval('DiscoverDevices', 0);
			return;
		}
		
		$this->ConfigureNotificationSocket();
		$this->SetStatus(102);
		
		// Erste Discovery kurz nach dem Start, danach im regulären Intervall
		$this->SetTimerInterval('DiscoverDevices', 2000);
	}

	/**
	 * Stellt den UDP Socket (Parent) als reinen Listener ein: Notification-Port,
	 * gewähltes Interface. Gesendet wird nicht über den Socket, sondern per HTTP.
	 */
	private function ConfigureNotificationSocket()
	{
		$parentId = IPS_GetInstance($this->InstanceID)['ConnectionID'];
		if ($parentId === 0) {
			$this->LogWarning('Kein UDP Socket als Parent verbunden, Notifications der Geräte werden nicht empfangen');
			return;
		}
		
		if (IPS_GetName($parentId) === 'UDP Socket') {
			IPS_SetName($parentId, 'MusicCast UDP Notifications');
		}
		
		$port = $this->ReadPropertyInteger('NotificationPort');
		$bindIp = $this->GetSelectedInterfaceIP();
		
		if (IPS_GetProperty($parentId, 'BindPort') !== $port
			|| IPS_GetProperty($parentId, 'BindIP') !== $bindIp
			|| !IPS_GetProperty($parentId, 'EnableReuseAddress')
			|| !IPS_GetProperty($parentId, 'Open')) {
			IPS_SetProperty($parentId, 'BindPort', $port);
			IPS_SetProperty($parentId, 'BindIP', $bindIp);
			IPS_SetProperty($parentId, 'EnableReuseAddress', true);
			IPS_SetProperty($parentId, 'Open', true);
			IPS_ApplyChanges($parentId);
		}
	}

	/**
	 * IP-Adresse des gewählten Netzwerk-Interfaces, '0.0.0.0' wenn nicht ermittelbar
	 */
	private function GetSelectedInterfaceIP(): string
	{
		$networkInfo = Sys_GetNetworkInfo();
		$index = $this->ReadPropertyInteger('NetworkInterface');
		$ip = is_array($networkInfo) ? ($networkInfo[$index]['IP'] ?? '') : '';
		
		return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : '0.0.0.0';
	}

	/**
	 * Verarbeitet Anfragen von Configurator und Devices
	 * 
	 * Commands: 'GetDevices', 'Discover' (Configurator),
	 * 'Request' mit 'Host', 'Path' und optional 'Params' (Device)
	 * 
	 * @param string $JSONString Anfrage
	 * @return string JSON-Antwort
	 */
	public function ForwardData($JSONString)
	{
		$data = json_decode($JSONString, true);
		$command = $data['Command'] ?? '';
		
		if ($command === 'Request') {
			return $this->HandleDeviceRequest($data);
		}
		
		if ($command === 'Discover') {
			$this->RunDiscovery(false);
		}
		
		return $this->GetDevicePayload();
	}

	/**
	 * Empfängt die UDP-Notifications der Geräte vom UDP Socket und leitet sie an die Devices weiter
	 */
	public function ReceiveData($JSONString)
	{
		$data = json_decode($JSONString, true);
		if (!isset($data['Buffer'])) {
			return;
		}
		
		$this->SendDataToChildren(json_encode([
			'DataID' => self::DATA_ID_TO_DEVICES,
			'Host' => $data['ClientIP'] ?? '',
			'Buffer' => $data['Buffer']
		]));
	}

	/**
	 * Führt einen HTTP-Request einer Device Instanz an die MusicCast API aus
	 * 
	 * @param array $data 'Host' (IP), 'Path' (z.B. 'system/getDeviceInfo'), optional 'Params'
	 * @return string JSON mit 'Success' und 'Data' (dekodierte Antwort des Geräts)
	 */
	private function HandleDeviceRequest(array $data): string
	{
		$host = $data['Host'] ?? '';
		$path = $data['Path'] ?? '';
		$params = is_array($data['Params'] ?? null) ? $data['Params'] : [];
		
		if (!filter_var($host, FILTER_VALIDATE_IP) || !preg_match('#^[A-Za-z0-9_/]+$#', $path)) {
			return json_encode(['Success' => false, 'Data' => null]);
		}
		
		// Jeder Request meldet das Gateway für die UDP-Notifications des Geräts an
		$response = $this->YxcRequest($host, $this->ReadPropertyInteger('APIPort'), $path, $params, true);
		
		return json_encode(['Success' => $response !== null, 'Data' => $response]);
	}

	/**
	 * Erkennt verfügbare MusicCast Devices im Netzwerk
	 * und sendet die gefundenen Geräte an den Configurator
	 * 
	 * @return void
	 */
	public function DiscoverDevices()
	{
		$this->RunDiscovery(true);
	}

	/**
	 * @param bool $notifyChildren Gefundene Geräte an die Kinder senden (nicht bei synchroner Anfrage des Configurators)
	 */
	private function RunDiscovery(bool $notifyChildren)
	{
		$this->SetTimerInterval('DiscoverDevices', self::DISCOVERY_INTERVAL_MS);
		
		try {
			$devices = [];
			
			// Versuche Auto-Discovery
			$useManualIP = $this->ReadPropertyBoolean('UseManualIP');
			if ($useManualIP) {
				$manualIP = $this->ReadPropertyString('ManualDeviceIP');
				if (!empty($manualIP)) {
					$device = $this->GetDeviceInfo($manualIP, $this->ReadPropertyInteger('APIPort'));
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
			} else {
				$this->LogMessage(count($devices) . ' MusicCast Device(s) gefunden', KL_MESSAGE);
			}
			
			$this->SetBuffer('Devices', json_encode($devices));
			
			if ($notifyChildren) {
				$this->SendDevicesToChildren();
			}
			
		} catch (Exception $e) {
			$this->LogError('Fehler bei der Geräte-Erkennung: ' . $e->getMessage());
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
			
			// Tritt Multicast-Gruppe bei (239.255.255.250)
			$joinOption = defined('MCAST_JOIN_GROUP') ? MCAST_JOIN_GROUP : 42;
			$setOptResult = @socket_set_option($socket, IPPROTO_IP, $joinOption, ['group' => '239.255.255.250', 'interface' => 0]);
			if ($setOptResult === false) {
				$lastError = socket_last_error($socket);
				$this->LogWarning("Multicast-Join fehlgeschlagen (Fehler: $lastError), nur direkte Antworten werden empfangen");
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
			
			// Sammle die IPs aller Teilnehmer, die auf dem Discovery-Port antworten
			$foundIPs = [];
			$startTime = time();
			$receivedCount = 0;
			
			$this->LogMessage("Warte auf Antworten für ${discoveryTimeout}s...", KL_MESSAGE);
			
			while ((time() - $startTime) < $discoveryTimeout) {
				$buffer = '';
				$from = '';
				$port = 0;
				
				$result = @socket_recvfrom($socket, $buffer, 2048, 0, $from, $port);
				
				if ($result === false) {
					// Timeout erreicht oder Fehler
					continue;
				}
				
				$receivedCount++;
				
				if ($from !== '' && !isset($foundIPs[$from])) {
					$foundIPs[$from] = true;
					$this->LogMessage("Antwort von neuer IP: $from", KL_MESSAGE);
				}
			}
			
			socket_close($socket);
			$this->LogMessage("Socket geschlossen. $receivedCount Antworten von " . count($foundIPs) . " IP(s).", KL_MESSAGE);
			
			// Jede antwortende IP per HTTP prüfen, ob es ein MusicCast Device ist
			$apiPort = $this->ReadPropertyInteger('APIPort');
			
			foreach (array_keys($foundIPs) as $ip) {
				$device = $this->GetDeviceInfo($ip, $apiPort);
				if ($device !== null) {
					$this->LogMessage("MusicCast Device erkannt: {$device['name']} ({$device['model']}) bei $ip", KL_MESSAGE);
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
	 * Prüft per HTTP, ob unter der IP ein MusicCast Device antwortet
	 * 
	 * @param string $ip IP-Adresse des Geräts
	 * @param int $apiPort HTTP Control Port (Standard: 80)
	 * @return array|null Device-Informationen oder null, wenn kein MusicCast Device
	 */
	private function GetDeviceInfo(string $ip, int $apiPort = 80): ?array
	{
		$info = $this->YxcRequest($ip, $apiPort, 'system/getDeviceInfo');
		if ($info === null || ($info['response_code'] ?? -1) !== 0) {
			return null;
		}
		
		$network = $this->YxcRequest($ip, $apiPort, 'network/getNetworkStatus');
		
		return [
			'ip' => $ip,
			'name' => $network['network_name'] ?? ($info['model_name'] ?? 'MusicCast Device'),
			'model' => $info['model_name'] ?? 'Unknown',
			'uuid' => $info['device_id'] ?? '',
			'api_version' => $info['api_version'] ?? '1.0'
		];
	}

	/**
	 * Sendet einen GET-Request an die Yamaha Extended Control API
	 * 
	 * @param array $params Query-Parameter
	 * @param bool $subscribe Meldet das Gateway für die UDP-Notifications des Geräts an
	 *                        (Header X-AppName / X-AppPort, gilt für ca. 10 Minuten)
	 * @return array|null Dekodierte JSON-Antwort oder null bei Fehler
	 */
	private function YxcRequest(string $ip, int $port, string $path, array $params = [], bool $subscribe = false): ?array
	{
		$url = "http://$ip:$port/YamahaExtendedControl/v1/$path";
		if (!empty($params)) {
			$url .= '?' . http_build_query($params);
		}
		
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
		curl_setopt($ch, CURLOPT_TIMEOUT, self::MUSICCAST_API_TIMEOUT);
		
		if ($subscribe) {
			curl_setopt($ch, CURLOPT_HTTPHEADER, [
				'X-AppName: MusicCast/1.0',
				'X-AppPort: ' . $this->ReadPropertyInteger('NotificationPort')
			]);
		}
		
		$response = curl_exec($ch);
		$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		
		if ($response === false || $httpCode !== 200) {
			return null;
		}
		
		$data = json_decode($response, true);
		return is_array($data) ? $data : null;
	}

	/**
	 * Sendet die erkannten Devices an den Configurator
	 * 
	 * @return void
	 */
	private function SendDevicesToChildren()
	{
		$payload = json_decode($this->GetDevicePayload(), true);
		$payload['DataID'] = self::DATA_ID_TO_CONFIGURATOR;
		$payload['Command'] = 'Devices';
		$this->SendDataToChildren(json_encode($payload));
	}

	/**
	 * Liefert die erkannten Devices
	 * 
	 * @return string JSON
	 */
	private function GetDevicePayload(): string
	{
		$devices = json_decode($this->GetBuffer('Devices'), true);
		
		return json_encode(['Devices' => is_array($devices) ? $devices : []]);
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
			$url = "http://$ip:" . $this->ReadPropertyInteger('APIPort') . $endpoint;
			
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
	 * Liefert das Konfigurationsformular mit den vorhandenen Netzwerk-Interfaces
	 * (IP-Adressen) als Auswahlliste.
	 */
	public function GetConfigurationForm()
	{
		$form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
		$options = $this->GetNetworkInterfaceOptions();
		
		foreach ($form['elements'] as &$element) {
			if (($element['name'] ?? '') === 'NetworkInterface') {
				$element['options'] = $options;
			}
		}
		unset($element);
		
		return json_encode($form);
	}

	/**
	 * Baut die Auswahlliste "IP-Adresse (Name)" aus Sys_GetNetworkInfo()
	 * Der Wert entspricht dem Index in der Liste von Sys_GetNetworkInfo().
	 */
	private function GetNetworkInterfaceOptions(): array
	{
		$options = [];
		$networkInfo = Sys_GetNetworkInfo();
		
		if (is_array($networkInfo)) {
			foreach ($networkInfo as $index => $interface) {
				$ip = $interface['IP'] ?? '';
				if ($ip === '') {
					continue;
				}
				$name = $interface['Description'] ?? ($interface['Name'] ?? ($interface['Interface'] ?? ('Interface ' . $index)));
				$options[] = [
					'caption' => "$ip ($name)",
					'value' => (int)$index
				];
			}
		}
		
		if (empty($options)) {
			$options[] = ['caption' => 'Interface 0', 'value' => 0];
		}
		
		return $options;
	}
}
?>
