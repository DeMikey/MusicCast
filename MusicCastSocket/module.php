<?php

// Include Composer autoloader for MusicCast API
require_once __DIR__ . '/../libs/autoload.php';

class IPSMusicCast extends IPSModule
{
	// Konstanten für UDP Socket Konfiguration
	private const UDP_SOCKET_GUID = "{82347F20-F541-41E1-AC5B-A636FD3AE2D8}";
	private const DEFAULT_BIND_PORT = 41100;
	private const DEFAULT_UDP_PORT = 41100;
	private const DEFAULT_UDP_HOST = "192.168.133.10";
	private const DEFAULT_NETWORK_INTERFACE = 0;

	public function Create()
	{
		parent::Create();
		
		// Properties registrieren
		$this->RegisterPropertyInteger('NetworkInterface', self::DEFAULT_NETWORK_INTERFACE);
		$this->RegisterPropertyString('UDPHost', self::DEFAULT_UDP_HOST);
		$this->RegisterPropertyInteger('UDPPort', self::DEFAULT_UDP_PORT);
		$this->RegisterPropertyInteger('BindPort', self::DEFAULT_BIND_PORT);
		
		// Globale Variablen Profile erstellen
		$this->CreateVariableProfiles();
	}

	public function Destroy()
	{
		parent::Destroy();
		$this->DeleteVariableProfiles();
	}

	public function ApplyChanges()
	{
		parent::ApplyChanges();

		try {
			// UDP Socket erstellen oder verbinden
			$this->ConnectParent(self::UDP_SOCKET_GUID);
			$udpSocketId = $this->GetParentId();
			
			if ($udpSocketId === false) {
				$this->LogError('Fehler beim Verbinden mit UDP Socket');
				$this->SetStatus(104);
				return;
			}

			// Properties für das UDP Socket einstellen
			$udpHost = $this->ReadPropertyString('UDPHost');
			$udpPort = $this->ReadPropertyInteger('UDPPort');
			$bindPort = $this->ReadPropertyInteger('BindPort');

			IPS_SetProperty($udpSocketId, "BindPort", $bindPort);
			IPS_SetProperty($udpSocketId, "Host", $udpHost);
			IPS_SetProperty($udpSocketId, "Port", $udpPort);
			IPS_SetProperty($udpSocketId, "Open", true);
			IPS_ApplyChanges($udpSocketId);
			
			$this->SetStatus(102);
		} catch (Exception $e) {
			$this->LogError('Fehler in ApplyChanges: ' . $e->getMessage());
			$this->SetStatus(104);
		}
	}
	public function GetMCSpeakers()
	{
		try {
			// Cache-Verzeichnis löschen
			$tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "musiccast";
			if (!$this->DeleteDirectoryRecursively($tempPath)) {
				$this->LogWarning('Konnte Cache-Verzeichnis nicht löschen: ' . $tempPath);
			}

			// Alle Lautsprecher im aktuellen Netzwerk abrufen
			$musicCastNetworkObj = $this->GetMusicCastNetworkObj();
			$networkInterface = $this->ReadPropertyInteger('NetworkInterface');
			$musicCastNetworkObj->setNetworkInterface($networkInterface);
			$musicCastNetworkObj->getSpeakers();

			$this->SetStatus(102);
			$this->LogMessage('Netzwerk-Scan abgeschlossen', KL_MESSAGE);

			// Verfügbare Lautsprecher verarbeiten
			$this->ProcessDiscoveredSpeakers($musicCastNetworkObj);

		} catch (Exception $e) {
			$this->LogError('Fehler beim Abrufen der Lautsprecher: ' . $e->getMessage());
			$this->SetStatus(104);
		}
	}

	/**
	 * Verarbeitet die gefundenen Lautsprecher und erstellt fehlende Instanzen
	 *
	 * @param $musicCastNetworkObj MusicCast Network Objekt
	 * @return void
	 */
	private function ProcessDiscoveredSpeakers($musicCastNetworkObj)
	{
		try {
			$speakers = $this->GetObjectProperty($musicCastNetworkObj, "speakers");
			$speakerIps = array_keys($speakers);

			if (empty($speakerIps)) {
				$this->LogWarning('Keine Lautsprecher gefunden');
				echo "Keine Lautsprecher gefunden";
				return;
			}

			// Bestehende MusicCast Geräte auslesen
			$musicCastInstances = IPS_GetInstanceListByModuleID('{332C2875-7503-4054-95BE-250081AF03DF}');
			$existingDeviceIds = [];
			
			foreach ($musicCastInstances as $instance) {
				$deviceId = IPS_GetProperty($instance, "DeviceID");
				if ($deviceId !== false) {
					$existingDeviceIds[] = $deviceId;
				}
			}

			// Neue Lautsprecher-Instanzen erstellen
			$addedDevices = 0;
			foreach ($speakerIps as $speakerIp) {
				try {
					$musicCastDevice = new MusicCast\Device($speakerIp);
					$musicCastSpeaker = new MusicCast\Speaker($musicCastDevice);
					
					$speakerName = $musicCastSpeaker->getName();
					$speakerId = $musicCastSpeaker->getUuid();
					$isCoordinator = $musicCastSpeaker->isCoordinator();

					// Prüfe ob Instanz bereits vorhanden ist
					if (!in_array($speakerId, $existingDeviceIds)) {
						$this->CreateSpeakerInstance($speakerName, $speakerId, $speakerIp, $isCoordinator);
						$addedDevices++;
					} else {
						$this->LogMessage("Lautsprecher/Controller '$speakerName' existiert bereits. → übersprungen", KL_MESSAGE);
					}
				} catch (Exception $e) {
					$this->LogError("Fehler bei der Verarbeitung von Lautsprecher $speakerIp: " . $e->getMessage());
				}
			}

			echo "Scan abgeschlossen. $addedDevices neue Geräte hinzugefügt. Siehe Nachrichtenprotokoll für weitere Informationen.";

		} catch (Exception $e) {
			$this->LogError('Fehler bei der Verarbeitung gefundener Lautsprecher: ' . $e->getMessage());
			throw $e;
		}
	}

	/**
	 * Erstellt eine neue Lautsprecher-Instanz
	 *
	 * @param string $name Lautsprechername
	 * @param string $id Eindeutige Lautsprecher-ID
	 * @param string $ip IP-Adresse des Lautsprechers
	 * @param bool $isCoordinator Ist dies ein Koordinator?
	 * @return void
	 */
	private function CreateSpeakerInstance(string $name, string $id, string $ip, bool $isCoordinator)
	{
		try {
			$newInstance = IPS_CreateInstance('{332C2875-7503-4054-95BE-250081AF03DF}');
			IPS_SetName($newInstance, $name);
			IPS_SetProperty($newInstance, "DeviceID", $id);
			IPS_SetProperty($newInstance, "Host", $ip);
			IPS_SetProperty($newInstance, "Name", $name);
			IPS_SetProperty($newInstance, "Coordinator", $isCoordinator);
			IPS_ApplyChanges($newInstance);

			$this->LogMessage("Neuer Lautsprecher/Controller hinzugefügt: $name (IP: $ip)", KL_MESSAGE);
		} catch (Exception $e) {
			$this->LogError("Fehler beim Erstellen der Instanz für '$name': " . $e->getMessage());
			throw $e;
		}
	}

	/**
	 * Ruft das MusicCast Network Objekt ab
	 *
	 * @return MusicCast\Network
	 */
	protected function GetMusicCastNetworkObj()
	{
		return new MusicCast\Network();
	}
	
	/**
	 * Ruft die verbundene Parent-Instanz-ID ab
	 *
	 * @return int|false Die UDP Socket Instanz-ID oder false bei Fehler
	 */
	protected function GetParentId()
	{
		try {
			$instance = IPS_GetInstance($this->InstanceID);
			return $instance['ConnectionID'] ?? false;
		} catch (Exception $e) {
			$this->LogError('Fehler beim Abrufen der Parent-ID: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Löscht ein Verzeichnis rekursiv mit Sicherheitschecks
	 *
	 * @param string $path Pfad zum Verzeichnis
	 * @param int $maxDepth Maximale Rekursionstiefe (Sicherheitsmaßnahme)
	 * @return bool Erfolgreich gelöscht
	 */
	private function DeleteDirectoryRecursively(string $path, int $maxDepth = 10): bool
	{
		if ($maxDepth <= 0) {
			$this->LogWarning("Maximale Rekursionstiefe beim Löschen erreicht: $path");
			return false;
		}

		if (!is_dir($path) && !is_file($path)) {
			return true; // Existiert nicht, daher "erfolgreich"
		}

		if (is_file($path)) {
			return @unlink($path);
		}

		if (is_dir($path)) {
			$files = glob($path . DIRECTORY_SEPARATOR . '*', GLOB_MARK);
			
			if ($files === false) {
				$this->LogWarning("Konnte Verzeichnis nicht lesen: $path");
				return false;
			}

			foreach ($files as $file) {
				if (!$this->DeleteDirectoryRecursively($file, $maxDepth - 1)) {
					return false;
				}
			}

			return @rmdir($path);
		}

		return false;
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
	 * Erstellt alle erforderlichen Variablenprofile
	 *
	 * @return void
	 */
	private function CreateVariableProfiles()
	{
		$this->CreateMuteProfile();
		$this->CreateVolumeProfile();
		$this->CreateStateProfile();
		$this->CreatePreviousProfile();
		$this->CreateNextProfile();
	}

	/**
	 * Löscht alle Variablenprofile
	 *
	 * @return void
	 */
	private function DeleteVariableProfiles()
	{
		$profiles = ["MUC_Mute", "MUC_Volume", "MUC_State", "MUC_Previous", "MUC_Next"];
		
		foreach ($profiles as $profile) {
			if (IPS_VariableProfileExists($profile)) {
				IPS_DeleteVariableProfile($profile);
			}
		}
	}

	/**
	 * Erstellt das "Mute" Profil
	 *
	 * @return void
	 */
	private function CreateMuteProfile()
	{
		if (!IPS_VariableProfileExists("MUC_Mute")) {
			IPS_CreateVariableProfile("MUC_Mute", 0);
			IPS_SetVariableProfileValues("MUC_Mute", 0, 1, 1);
			IPS_SetVariableProfileAssociation("MUC_Mute", 0, "Unmute", "Speaker", -1);
			IPS_SetVariableProfileAssociation("MUC_Mute", 1, "Mute", "Speaker", -1);
		}
	}

	/**
	 * Erstellt das "Volume" Profil
	 *
	 * @return void
	 */
	private function CreateVolumeProfile()
	{
		if (!IPS_VariableProfileExists("MUC_Volume")) {
			IPS_CreateVariableProfile("MUC_Volume", 1);
			IPS_SetVariableProfileValues("MUC_Volume", 0, 60, 1);
			IPS_SetVariableProfileIcon("MUC_Volume", "Intensity");
			IPS_SetVariableProfileText("MUC_Volume", "", "%");
		}
	}

	/**
	 * Erstellt das "State" Profil
	 *
	 * @return void
	 */
	private function CreateStateProfile()
	{
		if (!IPS_VariableProfileExists("MUC_State")) {
			IPS_CreateVariableProfile("MUC_State", 1);
			IPS_SetVariableProfileAssociation("MUC_State", 201, "stop", "Speaker", -1);
			IPS_SetVariableProfileAssociation("MUC_State", 202, "play", "Speaker", -1);
			IPS_SetVariableProfileAssociation("MUC_State", 203, "pause", "Speaker", -1);
		}
	}

	/**
	 * Erstellt das "Previous" Profil
	 *
	 * @return void
	 */
	private function CreatePreviousProfile()
	{
		if (!IPS_VariableProfileExists("MUC_Previous")) {
			IPS_CreateVariableProfile("MUC_Previous", 1);
			IPS_SetVariableProfileValues("MUC_Previous", 0, 1, 0);
			IPS_SetVariableProfileAssociation("MUC_Previous", 1, "previous", "", -1);
		}
	}

	/**
	 * Erstellt das "Next" Profil
	 *
	 * @return void
	 */
	private function CreateNextProfile()
	{
		if (!IPS_VariableProfileExists("MUC_Next")) {
			IPS_CreateVariableProfile("MUC_Next", 1);
			IPS_SetVariableProfileValues("MUC_Next", 0, 1, 0);
			IPS_SetVariableProfileAssociation("MUC_Next", 1, "next", "", -1);
		}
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
	 * Protokolliert eine normale Nachricht
	 *
	 * @param string $message Nachricht
	 * @return void
	 */
}
?>
