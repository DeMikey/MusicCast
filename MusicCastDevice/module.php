<?php

/**
 * MusicCastDevice Modul - Device Control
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
class MusicCastDevice extends IPSModule
{
	// Alle Netzwerk-Zugriffe laufen über das MusicCast Gateway (Parent)
	private const GATEWAY_MODULE_ID = '{C13D7F88-B8A6-4B75-B426-C0E5B1D8B9C2}';
	private const DATA_ID_TO_GATEWAY = '{D1A21138-9C67-4F56-97F9-A26B53ADCB53}';
	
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
			$this->CreateStaticProfiles();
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
		$this->RegisterPropertyString('GroupID', '');
		$this->RegisterPropertyBoolean('Coordinator', false);
	}

	/**
	 * Create or update a variable profile with the given associations
	 * 
	 * @param array $associations List of [value, label]
	 * @param array|null $range [min, max, step] for profiles without associations
	 */
	private function EnsureProfile(string $name, int $type, array $associations, ?array $range = null)
	{
		if (!IPS_VariableProfileExists($name)) {
			IPS_CreateVariableProfile($name, $type);
		}
		
		// Boolean profiles always keep their two associations (0/1), they can only be renamed
		if ($type !== 0) {
			$newValues = array_column($associations, 0);
			foreach (IPS_GetVariableProfile($name)['Associations'] as $association) {
				if (!in_array($association['Value'], $newValues)) {
					IPS_SetVariableProfileAssociation($name, $association['Value'], '', '', -1);
				}
			}
		}
		
		foreach ($associations as [$value, $label]) {
			IPS_SetVariableProfileAssociation($name, $value, $label, '', -1);
		}
		
		if ($range !== null) {
			IPS_SetVariableProfileValues($name, $range[0], $range[1], $range[2]);
		}
	}

	/**
	 * Profiles that do not depend on the device
	 */
	private function CreateStaticProfiles()
	{
		$this->EnsureProfile('MUC_State', 1, [[0, 'Stop'], [1, 'Pause'], [2, 'Play']]);
		$this->EnsureProfile('MUC_Mute', 0, [[0, 'Unmuted'], [1, 'Muted']]);
		$this->EnsureProfile('MUC_Previous', 1, [[1, 'Previous']]);
		$this->EnsureProfile('MUC_Next', 1, [[1, 'Next']]);
		$this->EnsureProfile('MUC_Volume', 1, [], [0, 100, 1]);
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
			$this->EnsureGatewayParent();
			$this->SetInitialValues();
			$this->SetStatus(102);
		} catch (Exception $e) {
			$this->LogError('ApplyChanges() failed: ' . $e->getMessage());
			$this->SetStatus(201);
		}
	}

	/**
	 * Connect to a MusicCast Gateway; an incompatible parent from an older
	 * version (e.g. a UDP Socket) is disconnected first
	 */
	private function EnsureGatewayParent()
	{
		$parentId = IPS_GetInstance($this->InstanceID)['ConnectionID'];
		
		if ($parentId > 0 && !$this->IsGateway($parentId)) {
			$this->LogWarning("Parent $parentId is not a MusicCast Gateway, reconnecting");
			IPS_DisconnectInstance($this->InstanceID);
		}
		
		$this->ConnectParent(self::GATEWAY_MODULE_ID);
	}

	private function IsGateway(int $instanceId): bool
	{
		return IPS_InstanceExists($instanceId)
			&& IPS_GetInstance($instanceId)['ModuleInfo']['ModuleID'] === self::GATEWAY_MODULE_ID;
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
			$this->ValidateProperties();

			$isCoordinator = $this->ReadPropertyBoolean('Coordinator');
			
			if ($isCoordinator) {
				$this->HandleCoordinatorAction($ident, $value);
			} else {
				$this->HandleSlaveAction($ident, $value);
			}
		} catch (Exception $e) {
			$this->LogError("RequestAction($ident) failed: " . $e->getMessage());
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
	 * Send a control command to the device via the gateway
	 * 
	 * @throws Exception when the device is not reachable or rejects the command
	 */
	private function SendCommand(string $path, array $params = [])
	{
		$result = $this->GatewayRequest($path, $params);
		
		if ($result === null) {
			throw new Exception("Device not reachable ($path)");
		}
		
		if (($result['response_code'] ?? -1) !== 0) {
			throw new Exception("Device rejected $path (response_code " . ($result['response_code'] ?? 'n/a') . ")");
		}
	}

	/**
	 * Device power control
	 */
	private function SetPower($powerOn)
	{
		$this->SendCommand('main/setPower', ['power' => $powerOn ? 'on' : 'standby']);
		$this->LogMessage("Power: " . ($powerOn ? 'on' : 'standby'), KL_MESSAGE);
		$this->UpdatePowerVariable($powerOn ? 'on' : 'standby');
	}

	/**
	 * Mute/Unmute control
	 */
	private function SetMute($mute)
	{
		$this->SendCommand('main/setMute', ['enable' => $mute ? 'true' : 'false']);
		$this->LogMessage("Mute: " . ($mute ? "true" : "false"), KL_MESSAGE);
		$this->SetValue('Mute', $mute);
	}

	/**
	 * Volume control (range comes from the device, see CreateVolumeProfile)
	 */
	private function SetVolume($volume)
	{
		$profile = IPS_GetVariableProfile(IPS_GetVariable($this->GetIDForIdent('Volume'))['VariableCustomProfile']);
		if ($volume < $profile['MinValue'] || $volume > $profile['MaxValue']) {
			throw new Exception("Invalid volume: $volume");
		}
		
		$this->SendCommand('main/setVolume', ['volume' => (int)$volume]);
		$this->LogMessage("Volume: $volume", KL_MESSAGE);
		$this->SetValue('Volume', $volume);
	}

	/**
	 * Playback state control (Stop/Pause/Play)
	 */
	private function SetPlaybackState($state)
	{
		$commands = [0 => 'stop', 1 => 'pause', 2 => 'play'];
		if (!isset($commands[$state])) {
			throw new Exception("Invalid playback state: $state");
		}
		
		$this->SendCommand('netusb/setPlayback', ['playback' => $commands[$state]]);
		$this->LogMessage("Playback State: {$commands[$state]}", KL_MESSAGE);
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
			$this->SendCommand('main/setInput', ['input' => $inputName]);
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
		$this->SendCommand('netusb/setPlayback', ['playback' => 'previous']);
		$this->LogMessage("Playing previous track", KL_MESSAGE);
	}

	/**
	 * Play next track
	 */
	private function PlayNext()
	{
		$this->SendCommand('netusb/setPlayback', ['playback' => 'next']);
		$this->LogMessage("Playing next track", KL_MESSAGE);
	}

	/**
	 * Toggle shuffle mode
	 */
	private function ToggleShuffle()
	{
		$this->SendCommand('netusb/toggleShuffle');
		$current = $this->GetValue('Shuffle');
		$this->LogMessage("Shuffle: " . (!$current ? "on" : "off"), KL_MESSAGE);
		$this->SetValue('Shuffle', !$current);
	}

	/**
	 * Toggle repeat mode
	 */
	private function ToggleRepeat()
	{
		$this->SendCommand('netusb/toggleRepeat');
		$current = $this->GetValue('Repeat');
		$this->LogMessage("Repeat: " . (!$current ? "on" : "off"), KL_MESSAGE);
		$this->SetValue('Repeat', !$current);
	}

	/**
	 * Play favorite/preset (variable is 0-based, the API counts from 1)
	 */
	private function PlayFavorite($favoriteIndex)
	{
		$this->SendCommand('netusb/recallPreset', ['zone' => 'main', 'num' => $favoriteIndex + 1]);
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
			
			// Verify device is still reachable at current IP (via Gateway)
			$this->LogMessage("Checking device via gateway: $currentIP", KL_MESSAGE);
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
	 * Verify device is reachable and is the expected MusicCast device
	 * The gateway also registers itself for the device's UDP notifications with every request
	 */
	private function PingDevice($ip)
	{
		$info = $this->GatewayRequest('system/getDeviceInfo');
		
		if ($info === null) {
			$this->LogWarning("No response from device $ip via gateway");
			return false;
		}
		
		if (($info['response_code'] ?? -1) !== 0) {
			$this->LogWarning("Device $ip returned response_code " . ($info['response_code'] ?? 'n/a'));
			return false;
		}
		
		$expectedId = $this->ReadPropertyString('DeviceID');
		if (isset($info['device_id']) && $info['device_id'] !== $expectedId) {
			$this->LogWarning("Device at $ip has ID {$info['device_id']}, expected $expectedId");
			return false;
		}
		
		return true;
	}

	/**
	 * Send a request to the MusicCast API of this device via the gateway
	 * 
	 * @param string $path API path below /YamahaExtendedControl/v1/, e.g. 'main/getStatus'
	 * @param array $params Query parameters
	 * @return array|null Decoded device response or null when not reachable
	 */
	private function GatewayRequest(string $path, array $params = []): ?array
	{
		if (!$this->HasActiveParent()) {
			$this->LogWarning("No active MusicCast Gateway connected");
			return null;
		}
		
		if (!$this->IsGateway(IPS_GetInstance($this->InstanceID)['ConnectionID'])) {
			$this->LogWarning("The connected parent is not a MusicCast Gateway, please reconnect the device");
			return null;
		}
		
		$result = $this->SendDataToParent(json_encode([
			'DataID' => self::DATA_ID_TO_GATEWAY,
			'Command' => 'Request',
			'Host' => $this->ReadPropertyString('Host'),
			'Path' => $path,
			'Params' => $params
		]));
		
		$response = json_decode((string)$result, true);
		if (!is_array($response) || empty($response['Success'])) {
			return null;
		}
		
		return $response['Data'];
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
			$info = $this->GatewayRequest('netusb/getPlayInfo');
			if ($info === null || ($info['response_code'] ?? -1) !== 0) {
				return;
			}
			
			$this->SetValue("Title", $info['track'] ?? '');
			$this->SetValue("Artist", $info['artist'] ?? '');
			$this->SetValue("Album", $info['album'] ?? '');
			
			$states = ['stop' => 0, 'pause' => 1, 'play' => 2];
			if (isset($states[$info['playback'] ?? ''])) {
				$this->SetValue('State', $states[$info['playback']]);
			}
			
			if (isset($info['shuffle'])) {
				$this->SetValue('Shuffle', $info['shuffle'] !== 'off');
			}
			if (isset($info['repeat'])) {
				$this->SetValue('Repeat', $info['repeat'] !== 'off');
			}
			
			// The cover is served by the device itself (HTTP port 80)
			$artUrl = $info['albumart_url'] ?? '';
			$this->SetValue('AlbumArt', $artUrl === '' ? '' :
				'<img src="http://' . $this->ReadPropertyString('Host') . htmlspecialchars($artUrl) . '" width="150">');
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
			
			$features = $this->GatewayRequest('system/getFeatures');
			if ($features === null) {
				$this->LogWarning("Could not read device features, profiles are not updated");
			} else {
				$this->CreateVolumeProfile($features);
				$this->CreateInputProfile($features);
				$this->CreateFavoriteProfile($features);
			}
			
			$this->updateSpeakerIP();
			$this->signalInfoUpdated();
			$this->updateCoordinatorStatus();
			$this->RefreshStatus();
		} catch (Exception $e) {
			$this->LogError("DeviceSetup failed: " . $e->getMessage());
		}
	}

	/**
	 * Read the current state from the device (power, volume, mute, input, playback)
	 */
	public function RefreshStatus()
	{
		try {
			$status = $this->GatewayRequest('main/getStatus');
			if ($status !== null && ($status['response_code'] ?? -1) === 0) {
				$main = [];
				foreach (['power', 'volume', 'mute', 'input'] as $key) {
					if (isset($status[$key])) {
						$main[$key] = $status[$key];
					}
				}
				$this->ProcessMainSection((object)$main);
			}
			
			$this->playInfoUpdated();
		} catch (Exception $e) {
			$this->LogWarning("RefreshStatus failed: " . $e->getMessage());
		}
	}

	/**
	 * Create dynamic input variable profile
	 */
	private function CreateInputProfile(array $features)
	{
		try {
			$inputs = $this->GetMainZone($features)['input_list'] ?? [];
			if (empty($inputs)) {
				return;
			}
			
			$profileName = "MUC_Input_" . $this->ReadPropertyString('DeviceID');
			
			// The input id is used as name, because the device reports inputs by id
			$associations = [];
			foreach (array_values($inputs) as $index => $input) {
				$associations[] = [$index, $input];
			}
			$this->EnsureProfile($profileName, 1, $associations);
			IPS_SetVariableCustomProfile($this->GetIDForIdent('Input'), $profileName);
			$this->LogMessage("Input profile updated: $profileName (" . count($inputs) . " inputs)", KL_MESSAGE);
		} catch (Exception $e) {
			$this->LogWarning("CreateInputProfile failed: " . $e->getMessage());
		}
	}

	/**
	 * Create dynamic favorite variable profile (number of presets comes from the device)
	 */
	private function CreateFavoriteProfile(array $features)
	{
		try {
			$presetCount = (int)($features['netusb']['preset']['num'] ?? 0);
			if ($presetCount < 1) {
				return;
			}
			
			$profileName = "MUC_Favorite_" . $this->ReadPropertyString('DeviceID');
			
			$associations = [];
			for ($index = 0; $index < $presetCount; $index++) {
				$associations[] = [$index, 'Favorite ' . ($index + 1)];
			}
			$this->EnsureProfile($profileName, 1, $associations);
			IPS_SetVariableCustomProfile($this->GetIDForIdent('Favorite'), $profileName);
			$this->LogMessage("Favorite profile updated: $profileName ($presetCount presets)", KL_MESSAGE);
		} catch (Exception $e) {
			$this->LogWarning("CreateFavoriteProfile failed: " . $e->getMessage());
		}
	}

	/**
	 * Create dynamic volume profile (min/max/step come from the device)
	 */
	private function CreateVolumeProfile(array $features)
	{
		try {
			foreach ($this->GetMainZone($features)['range_step'] ?? [] as $range) {
				if (($range['id'] ?? '') !== 'volume') {
					continue;
				}
				
				$profileName = "MUC_Volume_" . $this->ReadPropertyString('DeviceID');
				$this->EnsureProfile($profileName, 1, [], [$range['min'], $range['max'], $range['step']]);
				IPS_SetVariableCustomProfile($this->GetIDForIdent('Volume'), $profileName);
				$this->LogMessage("Volume profile updated: $profileName ({$range['min']}-{$range['max']})", KL_MESSAGE);
				return;
			}
		} catch (Exception $e) {
			$this->LogWarning("CreateVolumeProfile failed: " . $e->getMessage());
		}
	}

	/**
	 * Features of the main zone from system/getFeatures
	 */
	private function GetMainZone(array $features): array
	{
		foreach ($features['zone'] ?? [] as $zone) {
			if (($zone['id'] ?? '') === 'main') {
				return $zone;
			}
		}
		
		return [];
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
			
			foreach ($profileObj['Associations'] as $association) {
				if ($association['Value'] == $value) {
					return $association['Name'];
				}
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
			
			foreach ($profileObj['Associations'] as $assoc) {
				if ($assoc['Name'] === $name) {
					return $assoc['Value'];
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