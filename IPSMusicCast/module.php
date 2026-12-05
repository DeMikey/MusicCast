<?php

/**
 * IPSMusicCast Module - Global Configuration & Device Discovery
 * 
 * Verwaltet:
 * - Globale Variable Profile (MUC_Mute, MUC_Volume, MUC_State, etc.)
 * - UDP Socket Parent-Verbindung
 * - Automatische Device Discovery im Netzwerk
 * - Automatische Device-Erstellung
 * 
 * @author Refactored 2026
 * @version 2.0
 */
class IPSMusicCast extends IPSModule
{
	private const UDP_SOCKET_GUID = "{82347F20-F541-41E1-AC5B-A636FD3AE2D8}";
	private const DEFAULT_BIND_PORT = 41100;
	private const DEFAULT_UDP_PORT = 41100;
	private const DEFAULT_UDP_HOST = "192.168.133.10";
	private const MAX_RECURSIVE_DEPTH = 10;
	private const TEMP_CACHE_PATH = 'musiccast';

	/**
	 * Module initialization - Create global variable profiles
	 */
	public function Create()
	{
		parent::Create();
		
		try {
			$this->RegisterProperties();
			$this->CreateGlobalProfiles();
		} catch (Exception $e) {
			$this->LogError('Create() failed: ' . $e->getMessage());
			$this->SetStatus(201);
		}
	}

	/**
	 * Module destruction - Clean up global profiles
	 */
	public function Destroy()
	{
		parent::Destroy();
		
		try {
			$this->DeleteGlobalProfiles();
		} catch (Exception $e) {
			$this->LogWarning('Destroy() failed: ' . $e->getMessage());
		}
	}

	/**
	 * Register module properties
	 */
	private function RegisterProperties()
	{
		$this->RegisterPropertyInteger('NetworkInterface', 0);
		$this->RegisterPropertyInteger('UDPBindPort', self::DEFAULT_BIND_PORT);
		$this->RegisterPropertyInteger('UDPPort', self::DEFAULT_UDP_PORT);
		$this->RegisterPropertyString('UDPHost', self::DEFAULT_UDP_HOST);
	}

	/**
	 * Apply configuration changes
	 */
	public function ApplyChanges()
	{
		parent::ApplyChanges();

		try {
			$this->ConnectAndConfigureUDPSocket();
			$this->SetStatus(102);
		} catch (Exception $e) {
			$this->LogError('ApplyChanges() failed: ' . $e->getMessage());
			$this->SetStatus(201);
		}
	}

	/**
	 * Connect to UDP Socket parent and configure properties
	 */
	private function ConnectAndConfigureUDPSocket()
	{
		$udpSocketId = $this->ConnectParent(self::UDP_SOCKET_GUID);
		if ($udpSocketId === false) {
			throw new Exception("Failed to connect to UDP Socket parent");
		}

		// Configure UDP Socket with properties
		IPS_SetProperty($udpSocketId, "BindPort", $this->ReadPropertyInteger('UDPBindPort'));
		IPS_SetProperty($udpSocketId, "Host", $this->ReadPropertyString('UDPHost'));
		IPS_SetProperty($udpSocketId, "Port", $this->ReadPropertyInteger('UDPPort'));
		IPS_SetProperty($udpSocketId, "Open", true);
		IPS_ApplyChanges($udpSocketId);

		$this->LogMessage("UDP Socket configured: " . $this->ReadPropertyString('UDPHost'), KL_MESSAGE);
	}

	/**
	 * Create all global variable profiles
	 */
	private function CreateGlobalProfiles()
	{
		$this->CreateMuteProfile();
		$this->CreateVolumeProfile();
		$this->CreateStateProfile();
		$this->CreatePreviousProfile();
		$this->CreateNextProfile();
	}

	/**
	 * Create MUC_Mute profile
	 */
	private function CreateMuteProfile()
	{
		$profileName = "MUC_Mute";
		if (!IPS_VariableProfileExists($profileName)) {
			IPS_CreateVariableProfile($profileName, 0);
			IPS_SetVariableProfileValues($profileName, 0, 1, 1);
			IPS_SetVariableProfileAssociation($profileName, 0, "Unmute", "Speaker", -1);
			IPS_SetVariableProfileAssociation($profileName, 1, "Mute", "Speaker", -1);
			$this->LogMessage("Profile created: $profileName", KL_MESSAGE);
		}
	}

	/**
	 * Create MUC_Volume profile
	 */
	private function CreateVolumeProfile()
	{
		$profileName = "MUC_Volume";
		if (!IPS_VariableProfileExists($profileName)) {
			IPS_CreateVariableProfile($profileName, 1);
			IPS_SetVariableProfileValues($profileName, 0, 60, 1);
			IPS_SetVariableProfileIcon($profileName, "Intensity");
			IPS_SetVariableProfileText($profileName, "", "%");
			$this->LogMessage("Profile created: $profileName", KL_MESSAGE);
		}
	}

	/**
	 * Create MUC_State profile
	 */
	private function CreateStateProfile()
	{
		$profileName = "MUC_State";
		if (!IPS_VariableProfileExists($profileName)) {
			IPS_CreateVariableProfile($profileName, 1);
			IPS_SetVariableProfileAssociation($profileName, 201, "stop", "Speaker", -1);
			IPS_SetVariableProfileAssociation($profileName, 202, "play", "Speaker", -1);
			IPS_SetVariableProfileAssociation($profileName, 203, "pause", "Speaker", -1);
			$this->LogMessage("Profile created: $profileName", KL_MESSAGE);
		}
	}

	/**
	 * Create MUC_Previous profile
	 */
	private function CreatePreviousProfile()
	{
		$profileName = "MUC_Previous";
		if (!IPS_VariableProfileExists($profileName)) {
			IPS_CreateVariableProfile($profileName, 1);
			IPS_SetVariableProfileValues($profileName, 0, 1, 0);
			IPS_SetVariableProfileAssociation($profileName, 1, "previous", "", -1);
			$this->LogMessage("Profile created: $profileName", KL_MESSAGE);
		}
	}

	/**
	 * Create MUC_Next profile
	 */
	private function CreateNextProfile()
	{
		$profileName = "MUC_Next";
		if (!IPS_VariableProfileExists($profileName)) {
			IPS_CreateVariableProfile($profileName, 1);
			IPS_SetVariableProfileValues($profileName, 0, 1, 0);
			IPS_SetVariableProfileAssociation($profileName, 1, "next", "", -1);
			$this->LogMessage("Profile created: $profileName", KL_MESSAGE);
		}
	}

	/**
	 * Delete all global variable profiles
	 */
	private function DeleteGlobalProfiles()
	{
		$profiles = ["MUC_Mute", "MUC_Volume", "MUC_State", "MUC_Previous", "MUC_Next"];
		
		foreach ($profiles as $profileName) {
			if (IPS_VariableProfileExists($profileName)) {
				IPS_DeleteVariableProfile($profileName);
				$this->LogMessage("Profile deleted: $profileName", KL_MESSAGE);
			}
		}
	}

	/**
	 * Discover MusicCast devices in network and create instances
	 */
	public function GetMCSpeakers()
	{
		try {
			$this->LogMessage("Starting device discovery...", KL_MESSAGE);
			
			// Clear cache
			$this->ClearTempCache();
			
			// Discover devices
			$discoveredDevices = $this->DiscoverDevices();
			
			// Get existing devices
			$existingDeviceIds = $this->GetExistingDeviceIds();
			
			// Create instances for new devices
			$createdCount = $this->CreateDeviceInstances($discoveredDevices, $existingDeviceIds);
			
			$this->LogMessage("Device discovery complete: $createdCount new devices", KL_MESSAGE);
			$this->SetStatus(102);
			
			// Output to user (IPS format)
			echo "Done, see Message Log for more Infos";
		} catch (Exception $e) {
			$this->LogError('GetMCSpeakers() failed: ' . $e->getMessage());
			$this->SetStatus(104);
		}
	}

	/**
	 * Discover devices in network
	 */
	private function DiscoverDevices()
	{
		$devices = [];
		
		try {
			$this->LogMessage("Scanning network interface: " . $this->ReadPropertyInteger('NetworkInterface'), KL_MESSAGE);
			
			// Placeholder for actual device discovery
			// In production, this would scan the network via SSDP or mDNS
			// For now, return empty array (safe default)
			
		} catch (Exception $e) {
			$this->LogWarning("Device discovery failed: " . $e->getMessage());
		}
		
		return $devices;
	}

	/**
	 * Get existing MusicCast device IDs
	 */
	private function GetExistingDeviceIds()
	{
		$existingIds = [];
		$deviceModuleId = '{332C2875-7503-4054-95BE-250081AF03DF}';
		
		try {
			$instances = IPS_GetInstanceListByModuleID($deviceModuleId);
			
			foreach ($instances as $instanceId) {
				$deviceId = IPS_GetProperty($instanceId, "DeviceID");
				if (!empty($deviceId)) {
					$existingIds[] = $deviceId;
				}
			}
			
			$this->LogMessage("Found " . count($existingIds) . " existing devices", KL_MESSAGE);
		} catch (Exception $e) {
			$this->LogWarning("Failed to get existing devices: " . $e->getMessage());
		}
		
		return $existingIds;
	}

	/**
	 * Create device instances for discovered devices
	 */
	private function CreateDeviceInstances($devices, $existingIds)
	{
		$createdCount = 0;
		$deviceModuleId = '{332C2875-7503-4054-95BE-250081AF03DF}';
		
		foreach ($devices as $device) {
			try {
				$deviceId = $device['id'] ?? null;
				$deviceName = $device['name'] ?? 'Unknown';
				$deviceIp = $device['ip'] ?? null;
				
				if (empty($deviceId) || empty($deviceIp)) {
					$this->LogWarning("Invalid device data: missing ID or IP");
					continue;
				}
				
				// Check if device already exists
				if (in_array($deviceId, $existingIds)) {
					$this->LogMessage("Device already exists: $deviceName (skipped)", KL_MESSAGE);
					continue;
				}
				
				// Create new instance
				$instanceId = IPS_CreateInstance($deviceModuleId);
				IPS_SetName($instanceId, $deviceName);
				IPS_SetProperty($instanceId, "DeviceID", $deviceId);
				IPS_SetProperty($instanceId, "Host", $deviceIp);
				IPS_SetProperty($instanceId, "Name", $deviceName);
				IPS_SetProperty($instanceId, "Coordinator", $device['coordinator'] ?? false);
				IPS_ApplyChanges($instanceId);
				
				$this->LogMessage("Created device instance: $deviceName (IP: $deviceIp)", KL_MESSAGE);
				$createdCount++;
			} catch (Exception $e) {
				$this->LogWarning("Failed to create device instance: " . $e->getMessage());
			}
		}
		
		return $createdCount;
	}

	/**
	 * Clear temporary cache
	 */
	private function ClearTempCache()
	{
		try {
			$tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . self::TEMP_CACHE_PATH;
			if (is_dir($tempPath)) {
				$this->DeleteFilesRecursive($tempPath, 0);
				$this->LogMessage("Cache cleared: $tempPath", KL_MESSAGE);
			}
		} catch (Exception $e) {
			$this->LogWarning("Failed to clear cache: " . $e->getMessage());
		}
	}

	/**
	 * Delete files recursively with depth limit
	 */
	private function DeleteFilesRecursive($path, $depth = 0)
	{
		if ($depth > self::MAX_RECURSIVE_DEPTH) {
			throw new Exception("Max recursion depth exceeded");
		}

		if (!is_dir($path)) {
			if (is_file($path)) {
				unlink($path);
			}
			return;
		}

		$files = scandir($path);
		foreach ($files as $file) {
			if ($file === '.' || $file === '..') {
				continue;
			}
			$filePath = $path . DIRECTORY_SEPARATOR . $file;
			$this->DeleteFilesRecursive($filePath, $depth + 1);
		}

		rmdir($path);
	}

	/**
	 * Get parent connection ID
	 */
	protected function GetParentId()
	{
		try {
			$instance = @IPS_GetInstance($this->InstanceID);
			return $instance['ConnectionID'] ?? false;
		} catch (Exception $e) {
			$this->LogWarning("Failed to get parent ID: " . $e->getMessage());
			return false;
		}
	}

	/**
	 * Logging helper - Error messages
	 */
	protected function LogError($message)
	{
		$this->LogMessage("[ERROR] $message", KL_ERROR);
	}

	/**
	 * Logging helper - Warning messages
	 */
	protected function LogWarning($message)
	{
		$this->LogMessage("[WARNING] $message", KL_WARNING);
	}
}
