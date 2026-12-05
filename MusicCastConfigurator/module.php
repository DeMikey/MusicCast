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
		$this->RegisterPropertyInteger('NetworkInterface', self::DEFAULT_NETWORK_INTERFACE);
		$this->RegisterPropertyString('ManualDeviceIP', '');
		$this->RegisterPropertyBoolean('UseManualIP', false);
		
		// Timer für regelmäßige Device-Erkennung
		$this->RegisterTimer('DiscoverDevices', 60000, 'MUCFG_DiscoverDevices($_IPS[\'TARGET\']);');
	}

	public function Destroy()
	{
		parent::Destroy();
		$this->KillTimer('DiscoverDevices');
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
	 * Erkennt Devices im lokalen Netzwerk durch SSDP
	 * 
	 * @return array Gefundene Devices
	 */
	private function DiscoverDevicesInNetwork(): array
	{
		$devices = [];
		$networkInterface = $this->ReadPropertyInteger('NetworkInterface');
		
		try {
			$musicCastNetwork = new MusicCast\Network();
			$musicCastNetwork->setNetworkInterface($networkInterface);
			$musicCastNetwork->getSpeakers();
			
			$speakers = $this->GetObjectProperty($musicCastNetwork, "speakers");
			$speakerIPs = array_keys($speakers);
			
			foreach ($speakerIPs as $ip) {
				$device = $this->GetDeviceInfo($ip);
				if ($device !== null) {
					$devices[] = $device;
				}
			}
		} catch (Exception $e) {
			$this->LogWarning('SSDP Discovery fehlgeschlagen: ' . $e->getMessage());
		}
		
		return $devices;
	}

	/**
	 * Ruft Device-Informationen von einer IP-Adresse ab
	 * 
	 * @param string $ip IP-Adresse des Geräts
	 * @return array|null Device-Informationen oder null bei Fehler
	 */
	private function GetDeviceInfo(string $ip): ?array
	{
		try {
			$url = "http://$ip:" . self::MUSICCAST_API_PORT . "/YamahaExtendedControl/v1/system/getSystemInformation";
			
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_TIMEOUT, self::MUSICCAST_API_TIMEOUT);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::MUSICCAST_API_TIMEOUT);
			
			$response = curl_exec($ch);
			$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			
			if ($httpCode !== 200) {
				return null;
			}
			
			$data = json_decode($response, true);
			if ($data === null) {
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
		$values = [];
		
		foreach ($devices as $device) {
			$instanceID = $this->FindInstanceByIP($device['ip']);
			
			$values[] = [
				'InstanceID' => $instanceID ?? 0,
				'IP' => $device['ip'],
				'Name' => $device['name'],
				'Model' => $device['model'],
				'UUID' => $device['uuid'] ?? '',
				'APIVersion' => $device['api_version'] ?? '1.0'
			];
		}
		
		// Setze Werte für Configurator-Liste
		IPS_SetConfigurationValues($this->InstanceID, $values);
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
		IPS_LogMessage("MusicCast", "[ERROR] " . $message);
	}

	/**
	 * Protokolliert eine Warnmeldung
	 * 
	 * @param string $message Nachricht
	 * @return void
	 */
	private function LogWarning(string $message)
	{
		IPS_LogMessage("MusicCast", "[WARNUNG] " . $message);
	}

	/**
	 * Get available network interfaces
	 * Returns options for form field
	 */
	public function GetNetworkInterfaces(): array
	{
		$interfaces = [];
		
		try {
			// Try to get network interfaces from system
			$ifconfig = shell_exec('ip addr show 2>/dev/null || ifconfig 2>/dev/null');
			
			if ($ifconfig) {
				$lines = explode("\n", $ifconfig);
				$index = 0;
				
				foreach ($lines as $line) {
					// Look for interface names (lines starting with number or "eth", "wlan", etc)
					if (preg_match('/^(\d+):\s+([a-zA-Z0-9]+)/', $line, $matches)) {
						$ifName = $matches[2];
						
						// Extract IP from inet line
						$ip = "unknown";
						foreach ($lines as $checkLine) {
							if (strpos($checkLine, "inet ") !== false && strpos($checkLine, $ifName) === false) {
								if (preg_match('/inet\s+([0-9.]+)/', $checkLine, $ipMatch)) {
									$ip = $ipMatch[1];
									break;
								}
							}
						}
						
						$interfaces[] = [
							'caption' => "$ifName ($ip)",
							'value' => $index
						];
						$index++;
					}
				}
			}
			
			// Fallback: provide default options if interface detection fails
			if (empty($interfaces)) {
				$interfaces = [
					['caption' => 'Interface 0 (default)', 'value' => 0],
					['caption' => 'Interface 1', 'value' => 1],
					['caption' => 'Interface 2', 'value' => 2],
					['caption' => 'Interface 3', 'value' => 3]
				];
			}
		} catch (Exception $e) {
			$this->LogWarning("Failed to get network interfaces: " . $e->getMessage());
		}
		
		return $interfaces;
	}
}
?>
