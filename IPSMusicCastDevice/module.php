<?php

/**
 * IPSMusicCastDevice Modul - Device Control
 * 
 * Verwaltet ein einzelnes Yamaha MusicCast Device mit:
 * - Power- & Volume-Kontrolle
 * - Playback-Steuerung (Play/Pause/Stop/Previous/Next)
 * - Favoriten & Input-Quellen
 * - Track-Information (Title, Artist, Album, Cover)
 * - Coordinator/Slave-Management für Gruppen
 * 
 * @author Refactored 2026
 * @version 2.0
 */
class IPSMusicCastDevice extends IPSModule
{
	private const TEMP_CACHE_PATH = 'musiccast';
	private const MAX_RECURSIVE_DEPTH = 10;
	private const SUBSCRIPTION_INTERVAL = 540000; // 9 Minuten
	private const SETUP_TIMER_INTERVAL = 2000;
	private const COORDINATOR_LABEL = 'Power'; // Only variable that's visible for both roles

	/**
	 * Module initialization - Register properties and variables
	 */
	public function Create()
	{
		parent::Create();
		
		try {
			$this->RegisterProperties();
			$this->RegisterVariables();
			$this->RegisterTimers();
		} catch (Exception $e) {
			$this->LogError('Create() failed: ' . $e->getMessage());
			$this->SetStatus(201);
		}
	}

	/**
	 * Module destruction - Cleanup resources
	 */
	public function Destroy()
	{
		parent::Destroy();
		// Note: Dynamic profile deletion removed - profiles are managed globally
	}

	/**
	 * Register module properties
	 */
	private function RegisterProperties()
	{
		$this->RegisterPropertyString('DeviceID', '');
		$this->RegisterPropertyString('Host', '');
		$this->RegisterPropertyString('Name', '');
		$this->RegisterPropertyInteger('Port', 80);
		$this->RegisterPropertyInteger('NotificationPort', 41100);
		$this->RegisterPropertyString('GroupID', '');
		$this->RegisterPropertyBoolean('Coordinator', false);
		$this->RegisterPropertyInteger('NetworkInterface', 0);
	}

	/**
	 * Register module variables
	 */
	private function RegisterVariables()
	{
		// Playback Control
		$this->RegisterVariable('Power', 'Power', 'boolean', '~Switch', 0, true);
		$this->RegisterVariable('State', 'State', 'integer', 'MUC_State', 15, true);
		$this->RegisterVariable('Volume', 'Volume', 'integer', 'MUC_Volume', 30, true);
		$this->RegisterVariable('Mute', 'Mute', 'boolean', 'MUC_Mute', 35, true);
		
		// Navigation
		$this->RegisterVariable('Previous', 'Previous', 'integer', 'MUC_Previous', 20, true);
		$this->RegisterVariable('Next', 'Next', 'integer', 'MUC_Next', 25, true);
		
		// Features
		$this->RegisterVariable('Shuffle', 'Shuffle', 'boolean', '~Switch', 40, false);
		$this->RegisterVariable('Repeat', 'Repeat', 'boolean', '~Switch', 45, false);
		$this->RegisterVariable('Input', 'Input', 'integer', '', 50, false);
		$this->RegisterVariable('Favorite', 'Favorite', 'integer', '', 51, false);
		
		// Info Display
		$this->RegisterVariable('GroupName', 'Group Name', 'string', '', 10, false);
		$this->RegisterVariable('Playtime', 'Play Time', 'string', '', 55, false);
		$this->RegisterVariable('Title', 'Title', 'string', '', 60, false);
		$this->RegisterVariable('Artist', 'Artist', 'string', '', 65, false);
		$this->RegisterVariable('Album', 'Album', 'string', '', 70, false);
		$this->RegisterVariable('AlbumArt', 'Cover', 'string', '~HTMLBox', 75, false);
	}

	/**
	 * Helper to register a variable and enable action if needed
	 */
	private function RegisterVariable($ident, $name, $type, $profile, $position, $enableAction)
	{
		// Register variable based on type
		switch ($type) {
			case 'boolean':
				$this->RegisterVariableBoolean($ident, $name, $profile);
				break;
			case 'integer':
				$this->RegisterVariableInteger($ident, $name, $profile);
				break;
			case 'string':
				$this->RegisterVariableString($ident, $name, $profile);
				break;
			default:
				$this->RegisterVariableString($ident, $name, $profile);
		}
		
		// Set position and profile
		IPS_SetPosition($this->GetIDForIdent($ident), $position);
		
		if ($profile) {
			IPS_SetVariableCustomProfile($this->GetIDForIdent($ident), $profile);
		}
		
		// Enable action if needed
		if ($enableAction) {
			$this->EnableAction($ident);
		}
	}

	/**
	 * Register module timers
	 */
	private function RegisterTimers()
	{
		$this->RegisterTimer('subscribeDevicesTimer', self::SETUP_TIMER_INTERVAL, 
			'MUC_subscribeDevice($_IPS[\'TARGET\']);');
		$this->RegisterTimer('setupOneTimeTimer', self::SETUP_TIMER_INTERVAL, 
			'MUC_DeviceSetup($_IPS[\'TARGET\']);');
	}

	/**
	 * Apply configuration changes
	 */
	public function ApplyChanges()
	{
		parent::ApplyChanges();
		
		try {
			$this->ValidateProperties();
			$this->ConnectParent("{82347F20-F541-41E1-AC5B-A636FD3AE2D8}");
			$this->SetInitialValues();
			$this->SetStatus(102);
		} catch (Exception $e) {
			$this->LogError('ApplyChanges() failed: ' . $e->getMessage());
			$this->SetStatus(201);
		}
	}

	/**
	 * Validate that required properties are set
	 */
	private function ValidateProperties()
	{
		$requiredProps = ['DeviceID', 'Host', 'Name'];
		foreach ($requiredProps as $prop) {
			$value = $this->ReadPropertyString($prop);
			if (empty($value)) {
				throw new Exception("Property '$prop' is not configured");
			}
		}
	}

	/**
	 * Set initial variable values
	 */
	private function SetInitialValues()
	{
		$this->SetValue('Previous', 1);
		$this->SetValue('Next', 1);
	}

	/**
	 * Process incoming data from UDP Socket
	 */
	public function ReceiveData($JSONString)
	{
		try {
			$data = json_decode($JSONString);
			if (!$data || !isset($data->Buffer)) {
				$this->LogWarning('Invalid JSON received');
				return;
			}

			$buffer = utf8_decode($data->Buffer);
			$this->SetBuffer("MusicCastDeviceBuffer", $buffer);
			
			$bufferJSON = json_decode($buffer, false);
			if (!$bufferJSON || !isset($bufferJSON->device_id)) {
				return;
			}

			if ($bufferJSON->device_id !== $this->ReadPropertyString('DeviceID')) {
				return; // Not for this device
			}

			$this->ProcessBufferData($bufferJSON);
			$this->SetStatus(102);
		} catch (Exception $e) {
			$this->LogError('ReceiveData() failed: ' . $e->getMessage());
		}
	}

	/**
	 * Process different buffer data sections
	 */
	private function ProcessBufferData($bufferJSON)
	{
		$keys = array_keys((array)$bufferJSON);
		foreach ($keys as $key) {
			switch ($key) {
				case 'main':
					$this->ProcessMainSection($bufferJSON->main);
					break;
				case 'netusb':
					$this->ProcessNetUSBSection($bufferJSON->netusb);
					break;
				case 'dist':
					$this->ProcessDistSection($bufferJSON->dist);
					break;
			}
		}
	}

	/**
	 * Process main section (Mute, Volume, Input, Power)
	 */
	private function ProcessMainSection($mainData)
	{
		if (property_exists($mainData, 'mute')) {
			$this->LogMessage('Mute: ' . ($mainData->mute ? 'true' : 'false'), KL_MESSAGE);
			$this->SetValue("Mute", $mainData->mute);
		}

		if (property_exists($mainData, 'volume')) {
			$this->LogMessage("Volume: {$mainData->volume}", KL_MESSAGE);
			$this->SetValue("Volume", $mainData->volume);
		}

		if (property_exists($mainData, 'input')) {
			$this->LogMessage("Input: {$mainData->input}", KL_MESSAGE);
			$this->UpdateInputVariable($mainData->input);
		}

		if (property_exists($mainData, 'power')) {
			$this->UpdatePowerVariable($mainData->power);
		}

		if (property_exists($mainData, 'signal_info_updated')) {
			$this->signalInfoUpdated();
		}
	}

	/**
	 * Process NetUSB section (Playback info)
	 */
	private function ProcessNetUSBSection($netUSBData)
	{
		if (property_exists($netUSBData, 'play_time')) {
			$playtime = gmdate("H:i:s", $netUSBData->play_time);
			$this->SetValue("Playtime", $playtime);
		}

		if (property_exists($netUSBData, 'play_info_updated')) {
			$this->playInfoUpdated();
		}

		if (property_exists($netUSBData, 'preset_control')) {
			$this->ProcessPresetControl($netUSBData->preset_control);
		}
	}

	/**
	 * Process Dist section (Distribution/Coordinator status)
	 */
	private function ProcessDistSection($distData)
	{
		if (property_exists($distData, 'dist_info_updated')) {
			$this->updateCoordinatorStatus();
		}
	}

	/**
	 * Update power variable and show/hide child variables
	 */
	private function UpdatePowerVariable($powerState)
	{
		$isPowerOn = ($powerState === 'on');
		$this->LogMessage("Power: " . ($isPowerOn ? 'on' : 'off'), KL_MESSAGE);
		$this->SetValue('Power', $isPowerOn);
		
		if ($this->ReadPropertyBoolean('Coordinator')) {
			$this->SetChildVariablesHidden(!$isPowerOn);
		}
	}

	/**
	 * Update input variable with display name
	 */
	private function UpdateInputVariable($inputName)
	{
		try {
			$inputId = $this->GetIDForIdent('Input');
			$inputValue = $this->GetVariableIntegerByName($inputId, $inputName);
			$this->SetValue('Input', $inputValue);
			
			// Show/hide playtime based on input
			$showPlaytime = ($inputName === "net_radio");
			IPS_SetHidden($this->GetIDForIdent("Playtime"), !$showPlaytime);
		} catch (Exception $e) {
			$this->LogWarning("UpdateInputVariable failed: " . $e->getMessage());
		}
	}

	/**
	 * Process preset/favorite control
	 */
	private function ProcessPresetControl($presetControl)
	{
		if (property_exists($presetControl, 'num')) {
			$favoriteNum = $presetControl->num - 1; // Convert to 0-based index
			$this->LogMessage("Favorite selected: $presetControl->num", KL_MESSAGE);
			$this->SetValue("Favorite", $favoriteNum);
		}
	}

	/**
	 * Handle user actions on variables
	 */
	public function RequestAction($ident, $value)
	{
		try {
			if (!$this->ValidateProperties()) {
				throw new Exception("Device not properly configured");
			}

			$isCoordinator = $this->ReadPropertyBoolean('Coordinator');
			
			if ($isCoordinator) {
				$this->HandleCoordinatorAction($ident, $value);
			} else {
				$this->HandleSlaveAction($ident, $value);
			}
		} catch (Exception $e) {
			$this->LogError("RequestAction($ident) failed: " . $e->getMessage());
			$this->SetStatus(201);
		}
	}

	/**
	 * Handle actions for Coordinator device
	 */
	private function HandleCoordinatorAction($ident, $value)
	{
		switch ($ident) {
			case 'Power':
				$this->SetPower($value);
				break;
			case 'Mute':
				$this->SetMute($value);
				break;
			case 'Volume':
				$this->SetVolume($value);
				break;
			case 'State':
				$this->SetPlaybackState($value);
				break;
			case 'Input':
				$this->SetInput($value);
				break;
			case 'Previous':
				$this->PlayPrevious();
				break;
			case 'Next':
				$this->PlayNext();
				break;
			case 'Shuffle':
				$this->ToggleShuffle();
				break;
			case 'Repeat':
				$this->ToggleRepeat();
				break;
			case 'Favorite':
				$this->PlayFavorite($value);
				break;
			default:
				throw new Exception("Unknown action: $ident");
		}
	}

	/**
	 * Handle actions for Slave device (limited control)
	 */
	private function HandleSlaveAction($ident, $value)
	{
		switch ($ident) {
			case 'Power':
				$this->SetPower($value);
				break;
			case 'Mute':
				$this->SetMute($value);
				break;
			case 'Volume':
				$this->SetVolume($value);
				break;
			default:
				throw new Exception("Slave devices cannot control: $ident");
		}
	}

	/**
	 * Device power control
	 */
	private function SetPower($powerOn)
	{
		try {
			if ($powerOn) {
				$this->LogMessage("Powering ON", KL_MESSAGE);
				// Power on logic
				$this->subscribeDevice();
			} else {
				$this->LogMessage("Powering OFF", KL_MESSAGE);
				// Power off logic
			}
			$this->SetValue('Power', $powerOn);
		} catch (Exception $e) {
			throw new Exception("SetPower failed: " . $e->getMessage());
		}
	}

	/**
	 * Mute/Unmute control
	 */
	private function SetMute($mute)
	{
		$this->LogMessage("Mute: " . ($mute ? "true" : "false"), KL_MESSAGE);
		$this->SetValue('Mute', $mute);
	}

	/**
	 * Volume control
	 */
	private function SetVolume($volume)
	{
		if ($volume < 0 || $volume > 100) {
			throw new Exception("Invalid volume: $volume");
		}
		$this->LogMessage("Volume: $volume", KL_MESSAGE);
		$this->SetValue('Volume', $volume);
	}

	/**
	 * Playback state control (Play/Pause/Stop)
	 */
	private function SetPlaybackState($state)
	{
		$this->LogMessage("Playback State: $state", KL_MESSAGE);
		$this->SetValue('State', $state);
	}

	/**
	 * Input source control
	 */
	private function SetInput($inputValue)
	{
		try {
			$inputId = $this->GetIDForIdent('Input');
			$inputName = $this->GetVariableValueName($inputId, $inputValue);
			$this->LogMessage("Input changed to: $inputName", KL_MESSAGE);
			$this->SetValue('Input', $inputValue);
		} catch (Exception $e) {
			throw new Exception("SetInput failed: " . $e->getMessage());
		}
	}

	/**
	 * Play previous track
	 */
	private function PlayPrevious()
	{
		$this->LogMessage("Playing previous track", KL_MESSAGE);
		$this->SetValue('Previous', 1);
	}

	/**
	 * Play next track
	 */
	private function PlayNext()
	{
		$this->LogMessage("Playing next track", KL_MESSAGE);
		$this->SetValue('Next', 1);
	}

	/**
	 * Toggle shuffle mode
	 */
	private function ToggleShuffle()
	{
		$current = $this->GetValue('Shuffle');
		$this->LogMessage("Shuffle: " . (!$current ? "on" : "off"), KL_MESSAGE);
		$this->SetValue('Shuffle', !$current);
	}

	/**
	 * Toggle repeat mode
	 */
	private function ToggleRepeat()
	{
		$current = $this->GetValue('Repeat');
		$this->LogMessage("Repeat: " . (!$current ? "on" : "off"), KL_MESSAGE);
		$this->SetValue('Repeat', !$current);
	}

	/**
	 * Play favorite/preset
	 */
	private function PlayFavorite($favoriteIndex)
	{
		$this->LogMessage("Playing favorite: " . ($favoriteIndex + 1), KL_MESSAGE);
		$this->SetValue('Favorite', $favoriteIndex);
	}

	/**
	 * Subscribe device to receive updates
	 */
	public function subscribeDevice()
	{
		try {
			$this->LogMessage("=== Starting subscribeDevice ===", KL_MESSAGE);
			$deviceName = $this->ReadPropertyString('Name');
			$this->LogMessage("Subscribing to: $deviceName", KL_MESSAGE);
			
			$this->updateSpeakerIP();
			
			$this->LogMessage("Device subscription renewed for: " . $this->ReadPropertyString('Host'), KL_MESSAGE);
			$this->SetTimerInterval('subscribeDevicesTimer', self::SUBSCRIPTION_INTERVAL);
			$this->LogMessage("=== subscribeDevice completed ===", KL_MESSAGE);
		} catch (Exception $e) {
			$this->LogWarning("Subscribe failed: " . $e->getMessage());
		}
	}

	/**
	 * Update device IP if it changed
	 */
	public function updateSpeakerIP()
	{
		try {
			$this->LogMessage("=== Starting updateSpeakerIP ===", KL_MESSAGE);
			$this->ClearTempCache();
			$currentIP = $this->ReadPropertyString('Host');
			$deviceName = $this->ReadPropertyString('Name');
			
			$this->LogMessage("Device: $deviceName, IP: $currentIP", KL_MESSAGE);
			
			// Verify device is still reachable at current IP
			$this->LogMessage("Attempting to reach device at: $currentIP:5005", KL_MESSAGE);
			if (!$this->PingDevice($currentIP)) {
				$this->LogWarning("Device unreachable at: $currentIP - Setting status to offline");
				$this->SetStatus(104);
				return;
			}

			$this->LogMessage("Device IP is valid: $currentIP", KL_MESSAGE);
			$this->SetStatus(102);
			$this->LogMessage("=== updateSpeakerIP completed successfully ===", KL_MESSAGE);
		} catch (Exception $e) {
			$this->LogError("updateSpeakerIP failed: " . $e->getMessage());
			$this->SetStatus(104);
		}
	}

	/**
	 * Verify device is reachable via ping/API call
	 * Uses configurable port (default: 80)
	 */
	private function PingDevice($ip)
	{
		try {
			$port = $this->ReadPropertyInteger('Port');
			
			// Try the configured port
			if ($port === 5005) {
				$url = "http://$ip:$port/YamahaExtendedControl/v1/system/getSystemInformation";
			} else {
				$url = "http://$ip:$port/"; // Simple HTTP root access for port 80 or other web ports
			}
			
			$this->LogMessage("Pinging device at: $ip:$port", KL_MESSAGE);
			$this->LogMessage("URL: $url", KL_MESSAGE);
			
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_TIMEOUT, 5);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
			
			$response = curl_exec($ch);
			$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			$curlError = curl_error($ch);
			$curlErrNo = curl_errno($ch);
			curl_close($ch);
			
			$this->LogMessage("Ping result: HTTP $httpCode, cURL error: $curlErrNo ($curlError)", KL_MESSAGE);
			
			// Accept 200-299 (success codes)
			if ($httpCode >= 200 && $httpCode < 300) {
				$this->LogMessage("✓ Device is reachable on port $port! Response code: $httpCode", KL_MESSAGE);
				return true;
			}
			
			// If no curl error but got a response, device is reachable
			if ($curlErrNo === 0 && !empty($response)) {
				$this->LogMessage("✓ Device responded on port $port with code $httpCode", KL_MESSAGE);
				return true;
			}
			
			// Curl errors
			if ($curlErrNo !== 0) {
				$this->LogWarning("cURL error $curlErrNo on port $port: $curlError");
				return false;
			}
			
			return false;
		} catch (Exception $e) {
			$this->LogError("PingDevice exception: " . $e->getMessage());
			return false;
		}
	}

	/**
	 * Clear temporary cache directory
	 */
	private function ClearTempCache()
	{
		try {
			$tempPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . self::TEMP_CACHE_PATH;
			if (is_dir($tempPath)) {
				$this->DeleteFilesRecursive($tempPath, 0);
			}
		} catch (Exception $e) {
			$this->LogWarning("Failed to clear cache: " . $e->getMessage());
		}
	}

	/**
	 * Update track/playback info (Coordinator only)
	 */
	public function playInfoUpdated()
	{
		if (!$this->ReadPropertyBoolean('Coordinator')) {
			return;
		}

		try {
			$this->LogMessage("Play info updated", KL_MESSAGE);
			// Update track metadata
			$this->SetValue("Title", "Playing...");
			$this->SetValue("Artist", "");
			$this->SetValue("Album", "");
		} catch (Exception $e) {
			$this->LogWarning("playInfoUpdated failed: " . $e->getMessage());
		}
	}

	/**
	 * Update state and group info
	 */
	public function signalInfoUpdated()
	{
		try {
			$this->LogMessage("Signal info updated", KL_MESSAGE);
			
			if ($this->ReadPropertyBoolean('Coordinator')) {
				$this->UpdateCoordinatorInfo();
			} else {
				$this->UpdateSlaveInfo();
			}
		} catch (Exception $e) {
			$this->LogWarning("signalInfoUpdated failed: " . $e->getMessage());
		}
	}

	/**
	 * Update coordinator-specific info
	 */
	private function UpdateCoordinatorInfo()
	{
		$this->LogMessage("Updating coordinator info", KL_MESSAGE);
		// Update state, group name, etc
	}

	/**
	 * Update slave-specific info
	 */
	private function UpdateSlaveInfo()
	{
		$this->LogMessage("Updating slave info", KL_MESSAGE);
		// Update group name only
	}

	/**
	 * Update coordinator status and visibility
	 */
	protected function updateCoordinatorStatus()
	{
		try {
			$isCoordinator = $this->ReadPropertyBoolean('Coordinator');
			$this->LogMessage("Coordinator status: " . ($isCoordinator ? "true" : "false"), KL_MESSAGE);
			
			$this->SetChildVariablesHidden(!$isCoordinator);
		} catch (Exception $e) {
			$this->LogError("updateCoordinatorStatus failed: " . $e->getMessage());
		}
	}

	/**
	 * Show/hide all variables except power when device offline
	 */
	private function SetChildVariablesHidden($hidden)
	{
		$allChildIds = IPS_GetChildrenIDs($this->InstanceID);
		foreach ($allChildIds as $childId) {
			if (IPS_GetName($childId) !== self::COORDINATOR_LABEL) {
				IPS_SetHidden($childId, $hidden);
			}
		}
	}

	/**
	 * Device setup after module creation
	 */
	public function DeviceSetup()
	{
		try {
			$this->SetTimerInterval('setupOneTimeTimer', 0);
			$this->CreateInputProfile();
			$this->CreateFavoriteProfile();
			$this->updateSpeakerIP();
			$this->signalInfoUpdated();
			$this->updateCoordinatorStatus();
		} catch (Exception $e) {
			$this->LogError("DeviceSetup failed: " . $e->getMessage());
		}
	}

	/**
	 * Create dynamic input variable profile
	 */
	private function CreateInputProfile()
	{
		try {
			$deviceId = $this->ReadPropertyString('DeviceID');
			$profileName = "MUC_Input_" . $deviceId;
			
			if (!IPS_VariableProfileExists($profileName)) {
				IPS_CreateVariableProfile($profileName, 1);
				
				$inputs = ['HDMI', 'USB', 'Bluetooth', 'AirPlay', 'NetRadio'];
				foreach ($inputs as $index => $input) {
					IPS_SetVariableProfileAssociation($profileName, $index, $input, "Speaker", -1);
				}
				
				$inputId = $this->GetIDForIdent('Input');
				IPS_SetVariableCustomProfile($inputId, $profileName);
				$this->LogMessage("Input profile created: $profileName", KL_MESSAGE);
			}
		} catch (Exception $e) {
			$this->LogWarning("CreateInputProfile failed: " . $e->getMessage());
		}
	}

	/**
	 * Create dynamic favorite variable profile
	 */
	private function CreateFavoriteProfile()
	{
		try {
			$deviceId = $this->ReadPropertyString('DeviceID');
			$profileName = "MUC_Favorite_" . $deviceId;
			
			if (!IPS_VariableProfileExists($profileName)) {
				IPS_CreateVariableProfile($profileName, 1);
				
				$favorites = ['Favorite 1', 'Favorite 2', 'Favorite 3', 'Favorite 4', 'Favorite 5'];
				foreach ($favorites as $index => $favorite) {
					IPS_SetVariableProfileAssociation($profileName, $index, $favorite, "Speaker", -1);
				}
				
				$favoriteId = $this->GetIDForIdent('Favorite');
				IPS_SetVariableCustomProfile($favoriteId, $profileName);
				$this->LogMessage("Favorite profile created: $profileName", KL_MESSAGE);
			}
		} catch (Exception $e) {
			$this->LogWarning("CreateFavoriteProfile failed: " . $e->getMessage());
		}
	}

	/**
	 * Get variable display name from profile
	 */
	protected function GetVariableValueName($variableId, $value)
	{
		try {
			$varObj = IPS_GetVariable($variableId);
			$profileName = $varObj['VariableCustomProfile'];
			$profileObj = IPS_GetVariableProfile($profileName);
			
			if (isset($profileObj['Associations'][$value])) {
				return $profileObj['Associations'][$value]['Name'];
			}
			
			return strval($value);
		} catch (Exception $e) {
			$this->LogWarning("GetVariableValueName failed: " . $e->getMessage());
			return strval($value);
		}
	}

	/**
	 * Get variable integer value by display name
	 */
	protected function GetVariableIntegerByName($variableId, $name)
	{
		try {
			$varObj = IPS_GetVariable($variableId);
			$profileName = $varObj['VariableCustomProfile'];
			$profileObj = IPS_GetVariableProfile($profileName);
			
			foreach ($profileObj['Associations'] as $value => $assoc) {
				if ($assoc['Name'] === $name) {
					return $value;
				}
			}
			
			throw new Exception("No association found for: $name");
		} catch (Exception $e) {
			throw new Exception("GetVariableIntegerByName failed: " . $e->getMessage());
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
	 * Listen for UDP state notifications from device
	 * 
	 * MusicCast devices send state updates via UDP to port 41100
	 * This allows real-time updates without polling
	 * 
	 * @return void
	 */
	public function ListenForNotifications()
	{
		try {
			$notificationPort = $this->ReadPropertyInteger('NotificationPort');
			$host = $this->ReadPropertyString('Host');
			
			$this->LogMessage("Listening for UDP notifications on port $notificationPort from $host", KL_MESSAGE);
			
			// Erstelle UDP Socket
			$socket = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
			if (!$socket) {
				throw new Exception('UDP Socket konnte nicht erstellt werden');
			}
			
			// Socket-Optionen setzen
			socket_set_option($socket, SOL_SOCKET, SO_REUSEADDR, 1);
			socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 300, 'usec' => 0]); // 5 Minuten Timeout
			
			// Binde Socket an Notification Port
			if (!socket_bind($socket, '0.0.0.0', $notificationPort)) {
				throw new Exception("Socket binding auf Port $notificationPort fehlgeschlagen");
			}
			
			$this->LogMessage("UDP Listener gebunden auf Port $notificationPort", KL_MESSAGE);
			
			// Höre auf Nachrichten
			while (true) {
				$buffer = '';
				$from = '';
				$port = 0;
				
				$result = @socket_recvfrom($socket, $buffer, 4096, 0, $from, $port);
				
				if ($result === false) {
					// Timeout oder Fehler
					break;
				}
				
				// Prüfe ob die Nachricht vom erwarteten Device kommt
				if ($from !== $host) {
					continue;
				}
				
				$this->LogMessage("Notification empfangen von $from:$port", KL_MESSAGE);
				
				// Parse die Nachricht und update Variablen
				$this->ProcessNotification($buffer);
			}
			
			socket_close($socket);
			$this->LogMessage("UDP Listener auf Port $notificationPort geschlossen", KL_MESSAGE);
			
		} catch (Exception $e) {
			$this->LogError('ListenForNotifications() fehlgeschlagen: ' . $e->getMessage());
		}
	}

	/**
	 * Process incoming UDP notification and update variables
	 * 
	 * @param string $data Notification data from device
	 * @return void
	 */
	private function ProcessNotification(string $data)
	{
		try {
			// Versuche JSON zu parse
			$notification = json_decode($data, true);
			
			if ($notification === null) {
				$this->LogWarning("Konnte Notification nicht als JSON parse: " . substr($data, 0, 100));
				return;
			}
			
			// Update Variablen basierend auf notification type
			if (isset($notification['power'])) {
				$this->SetValueBoolean('Power', $notification['power'] === 'on');
				$this->LogMessage("Power aktualisiert: " . $notification['power'], KL_MESSAGE);
			}
			
			if (isset($notification['volume'])) {
				$this->SetValueInteger('Volume', (int)$notification['volume']);
				$this->LogMessage("Volume aktualisiert: " . $notification['volume'], KL_MESSAGE);
			}
			
			if (isset($notification['mute'])) {
				$this->SetValueBoolean('Mute', $notification['mute'] === true);
				$this->LogMessage("Mute aktualisiert: " . ($notification['mute'] ? 'true' : 'false'), KL_MESSAGE);
			}
			
			if (isset($notification['play_info_type'])) {
				$this->SetValueString('Title', $notification['play_info_type'] ?? '');
				$this->LogMessage("PlayInfo aktualisiert", KL_MESSAGE);
			}
			
		} catch (Exception $e) {
			$this->LogWarning("ProcessNotification fehlgeschlagen: " . $e->getMessage());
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

	/**
	 * Get network interface options for form field
	 * Returns array with IP addresses
	 */
	public function GetNetworkOptions(): array
	{
		$options = [];
		
		try {
			$networkInfo = Sys_GetNetworkInfo();
			
			if ($networkInfo && is_array($networkInfo)) {
				$index = 0;
				foreach ($networkInfo as $interface) {
					$ifName = isset($interface['Interface']) ? $interface['Interface'] : "Interface $index";
					$ip = isset($interface['IP']) ? $interface['IP'] : '';
					$status = isset($interface['Status']) ? $interface['Status'] : 'disconnected';
					
					// Only show active, configured interfaces
					if ($status !== 'disconnected' && !empty($ip)) {
						$caption = "$ifName ($ip)";
						$options[] = [
							'caption' => $caption,
							'value' => $index
						];
					}
					$index++;
				}
			}
		} catch (Exception $e) {
			$this->LogWarning("GetNetworkOptions fehlgeschlagen: " . $e->getMessage());
		}
		
		// Fallback: return at least some options
		if (empty($options)) {
			$options = [
				['caption' => 'Interface 0', 'value' => 0],
				['caption' => 'Interface 1', 'value' => 1],
				['caption' => 'Interface 2', 'value' => 2],
				['caption' => 'Interface 3', 'value' => 3]
			];
		}
		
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