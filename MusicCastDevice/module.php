<?php

require_once __DIR__ . '/../libs/YxcApi.php';

/**
 * MusicCastDevice Modul - Device Control
 * 
 * Verwaltet ein einzelnes Yamaha MusicCast Device mit:
 * - Power- & Volume-Kontrolle (Main und weitere Zonen)
 * - Sound-Einstellungen (Sound Program, Bass/Treble, Balance, Subwoofer, Direct, ...)
 * - Playback-Steuerung (Play/Pause/Stop/Previous/Next)
 * - Tuner (Band, Preset, Frequenz)
 * - Favoriten & Input-Quellen
 * - Track-Information (Title, Artist, Album, Cover)
 * - Coordinator/Slave-Management für Gruppen
 * - Alle weiteren Befehle der Yamaha Extended Control API über MUC_SendRequest()
 * 
 * @author Refactored 2026
 * @version 2.0
 */
class MusicCastDevice extends IPSModule
{
	/**
	 * Zonen-Funktionen, die als Variablen abgebildet werden.
	 * kind: power | switch | range | list | sleep
	 * func: Eintrag in zone.func_list (null = nur Liste prüfen)
	 * status: Schlüssel in getStatus bzw. im Event, [Objekt, Schlüssel] für verschachtelte Werte
	 */
	private const ZONE_FEATURES = [
		'Power' => ['name' => 'Power', 'kind' => 'power', 'func' => 'power', 'status' => 'power', 'cmd' => 'setPower'],
		'Volume' => ['name' => 'Volume', 'kind' => 'range', 'func' => 'volume', 'range' => 'volume', 'status' => 'volume', 'cmd' => 'setVolume', 'param' => 'volume'],
		'Mute' => ['name' => 'Mute', 'kind' => 'switch', 'func' => 'mute', 'status' => 'mute', 'cmd' => 'setMute', 'profile' => 'MUC_Mute'],
		'Input' => ['name' => 'Input', 'kind' => 'list', 'func' => null, 'list' => 'input_list', 'status' => 'input', 'cmd' => 'setInput', 'param' => 'input'],
		'SoundProgram' => ['name' => 'Sound Program', 'kind' => 'list', 'func' => 'sound_program', 'list' => 'sound_program_list', 'status' => 'sound_program', 'cmd' => 'setSoundProgram', 'param' => 'program'],
		'Sleep' => ['name' => 'Sleep Timer', 'kind' => 'sleep', 'func' => 'sleep', 'status' => 'sleep', 'cmd' => 'setSleep', 'param' => 'sleep'],
		'Bass' => ['name' => 'Bass', 'kind' => 'range', 'func' => 'tone_control', 'range' => 'tone_control', 'status' => ['tone_control', 'bass'], 'cmd' => 'setToneControl', 'param' => 'bass'],
		'Treble' => ['name' => 'Treble', 'kind' => 'range', 'func' => 'tone_control', 'range' => 'tone_control', 'status' => ['tone_control', 'treble'], 'cmd' => 'setToneControl', 'param' => 'treble'],
		'Balance' => ['name' => 'Balance', 'kind' => 'range', 'func' => 'balance', 'range' => 'balance', 'status' => 'balance', 'cmd' => 'setBalance', 'param' => 'value'],
		'SubwooferVolume' => ['name' => 'Subwoofer Volume', 'kind' => 'range', 'func' => 'subwoofer_volume', 'range' => 'subwoofer_volume', 'status' => 'subwoofer_volume', 'cmd' => 'setSubwooferVolume', 'param' => 'volume'],
		'DialogueLevel' => ['name' => 'Dialogue Level', 'kind' => 'range', 'func' => 'dialogue_level', 'range' => 'dialogue_level', 'status' => 'dialogue_level', 'cmd' => 'setDialogueLevel', 'param' => 'value'],
		'DialogueLift' => ['name' => 'Dialogue Lift', 'kind' => 'range', 'func' => 'dialogue_lift', 'range' => 'dialogue_lift', 'status' => 'dialogue_lift', 'cmd' => 'setDialogueLift', 'param' => 'value'],
		'Direct' => ['name' => 'Direct', 'kind' => 'switch', 'func' => 'direct', 'status' => 'direct', 'cmd' => 'setDirect'],
		'PureDirect' => ['name' => 'Pure Direct', 'kind' => 'switch', 'func' => 'pure_direct', 'status' => 'pure_direct', 'cmd' => 'setPureDirect'],
		'Enhancer' => ['name' => 'Enhancer', 'kind' => 'switch', 'func' => 'enhancer', 'status' => 'enhancer', 'cmd' => 'setEnhancer'],
		'ClearVoice' => ['name' => 'Clear Voice', 'kind' => 'switch', 'func' => 'clear_voice', 'status' => 'clear_voice', 'cmd' => 'setClearVoice'],
		'BassExtension' => ['name' => 'Bass Extension', 'kind' => 'switch', 'func' => 'bass_extension', 'status' => 'bass_extension', 'cmd' => 'setBassExtension'],
		'Surround3D' => ['name' => '3D Surround', 'kind' => 'switch', 'func' => 'surround_3d', 'status' => 'surround_3d', 'cmd' => 'set3dSurround'],
	];

	// Diese Variablen der Main-Zone werden von der bestehenden Logik gepflegt
	private const LEGACY_MAIN = ['Power', 'Volume', 'Mute', 'Input'];

	private const DEVICE_MODULE_GUID = '{332C2875-7503-4054-95BE-250081AF03DF}';

	private const TUNER_BANDS = ['am', 'fm', 'dab'];

	// Alle Netzwerk-Zugriffe laufen über das MusicCast Gateway (Parent)
	private const GATEWAY_MODULE_ID = '{C13D7F88-B8A6-4B75-B426-C0E5B1D8B9C2}';
	private const DATA_ID_TO_GATEWAY = '{D1A21138-9C67-4F56-97F9-A26B53ADCB53}';
	
	private const TEMP_CACHE_PATH = 'musiccast';
	private const MAX_RECURSIVE_DEPTH = 10;
	private const SUBSCRIPTION_INTERVAL = 540000; // 9 Minuten
	private const SETUP_TIMER_INTERVAL = 2000;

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
			$this->SetVisualizationType(1);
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
		$this->RegisterPropertyBoolean('Coordinator', false);
		$this->RegisterAttributeString('DistGroupID', '');
		$this->RegisterAttributeString('DistRole', 'none');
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
		$this->EnsureProfile('MUC_Sleep', 1, [[0, 'Off'], [30, '30 min'], [60, '60 min'], [90, '90 min'], [120, '120 min']]);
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
		$this->RegisterVariable('Shuffle', 'Shuffle', 'boolean', '~Switch', 40, true);
		$this->RegisterVariable('Repeat', 'Repeat', 'boolean', '~Switch', 45, true);
		$this->RegisterVariable('Input', 'Input', 'integer', '', 50, true);
		$this->RegisterVariable('Favorite', 'Favorite', 'integer', '', 51, true);
		$this->RegisterVariable('Playlist', 'Playlist', 'integer', '', 52, true);
		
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
				case 'zone2':
				case 'zone3':
				case 'zone4':
					$this->ProcessZoneSection($key, json_decode(json_encode($bufferJSON->$key), true));
					break;
				case 'tuner':
					if (!empty($bufferJSON->tuner->play_info_updated)) {
						$this->TunerRefresh();
					}
					break;
			}
		}

		$this->PushVisualization();
	}

	/**
	 * Process events of an additional zone (zone2-4)
	 */
	private function ProcessZoneSection(string $zone, array $section)
	{
		$this->ApplyZoneStatus($zone, $section);
		
		if (!empty($section['status_updated'])) {
			$this->RefreshZone($zone);
		}
	}

	/**
	 * Process main section (Mute, Volume, Input, Power)
	 */
	private function ProcessMainSection($mainData)
	{
		$section = json_decode(json_encode($mainData), true);
		$this->ApplyZoneStatus('main', $section);
		
		if (!empty($section['status_updated'])) {
			$this->RefreshZone('main');
		}
		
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

		if (!empty($netUSBData->preset_info_updated)) {
			$this->UpdatePresetList();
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

			if ($this->HandleGenericAction($ident, $value)) {
				return;
			}

			$isCoordinator = $this->ReadPropertyBoolean('Coordinator');
			
			if ($isCoordinator) {
				$this->HandleCoordinatorAction($ident, $value);
			} else {
				$this->HandleSlaveAction($ident, $value);
			}
		} catch (Exception $e) {
			$this->LogError("RequestAction($ident) failed: " . $e->getMessage());
		} finally {
			$this->PushVisualization();
		}
	}

	/**
	 * Return the HTML tile (HTML-SDK). The current state is embedded so the tile is complete when opened.
	 */
	public function GetVisualizationTile()
	{
		$html = file_get_contents(__DIR__ . '/module.html');
		return str_replace('__INITIAL_STATE__', json_encode($this->BuildVisualizationState(), JSON_HEX_TAG | JSON_HEX_AMP), $html);
	}

	/**
	 * Send the current state to the HTML tile
	 */
	private function PushVisualization()
	{
		$this->UpdateVisualizationValue(json_encode($this->BuildVisualizationState()));
	}

	/**
	 * Collect the values shown in the HTML tile
	 */
	private function BuildVisualizationState(): array
	{
		$volume = $this->VariableProfile('Volume');

		return [
			'power' => (bool)$this->GetValue('Power'),
			'state' => (int)$this->GetValue('State'),
			'title' => (string)$this->GetValue('Title'),
			'artist' => (string)$this->GetValue('Artist'),
			'album' => (string)$this->GetValue('Album'),
			'cover' => (string)$this->GetValue('AlbumArt'),
			'volume' => (int)$this->GetValue('Volume'),
			'volumeMin' => (int)($volume['MinValue'] ?? 0),
			'volumeMax' => (int)($volume['MaxValue'] ?? 100),
			'volumeStep' => max(1, (int)($volume['StepSize'] ?? 1)),
			'mute' => (bool)$this->GetValue('Mute'),
			'shuffle' => (bool)$this->GetValue('Shuffle'),
			'repeat' => (bool)$this->GetValue('Repeat'),
			'input' => (int)$this->GetValue('Input'),
			'inputs' => $this->ProfileAssociations('Input'),
			'favorite' => (int)$this->GetValue('Favorite'),
			'favorites' => $this->ProfileAssociations('Favorite'),
			'playlist' => (int)$this->GetValue('Playlist'),
			'playlists' => $this->ProfileAssociations('Playlist'),
			'extended' => $this->BuildExtendedRows()
		];
	}

	/**
	 * Rows with additional values, shown only when the tile is large. Optional variables are skipped when missing.
	 */
	private function BuildExtendedRows(): array
	{
		$rows = [['label' => 'Gruppe', 'value' => (string)$this->GetValue('GroupName') ?: '–']];

		if ($this->FindVariable('SoundProgram')) {
			$program = (string)$this->GetValue('SoundProgram');
			foreach ($this->ProfileAssociations('SoundProgram') as $association) {
				if ((string)$association['value'] === $program) {
					$program = (string)$association['label'];
					break;
				}
			}
			$rows[] = ['label' => 'Klang', 'value' => $program];
		}
		if ($this->FindVariable('Sleep')) {
			$sleep = (int)$this->GetValue('Sleep');
			$rows[] = ['label' => 'Sleep', 'value' => $sleep > 0 ? $sleep . ' min' : 'aus'];
		}
		if ($this->FindVariable('Bass')) {
			$rows[] = ['label' => 'Bass', 'value' => (string)$this->GetValue('Bass')];
		}
		if ($this->FindVariable('Treble')) {
			$rows[] = ['label' => 'Höhen', 'value' => (string)$this->GetValue('Treble')];
		}
		return $rows;
	}

	/**
	 * Return the custom or standard profile of a variable, null if none is set
	 */
	private function VariableProfile(string $ident): ?array
	{
		$variable = IPS_GetVariable($this->GetIDForIdent($ident));
		$name = $variable['VariableCustomProfile'] ?: $variable['VariableProfile'];
		return ($name !== '' && IPS_VariableProfileExists($name)) ? IPS_GetVariableProfile($name) : null;
	}

	/**
	 * Return the associations of a variable profile as [value, label] pairs
	 */
	private function ProfileAssociations(string $ident): array
	{
		$profile = $this->VariableProfile($ident);
		if ($profile === null) {
			return [];
		}
		return array_map(fn($association) => ['value' => $association['Value'], 'label' => $association['Name']], $profile['Associations']);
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
			case 'Playlist':
				$this->PlayPlaylist($value);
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
			case 'State':
			case 'Previous':
			case 'Next':
			case 'Shuffle':
			case 'Repeat':
			case 'Favorite':
			case 'Playlist':
			case 'Input':
				$this->ForwardToGroupServer($ident, $value);
				break;
			default:
				throw new Exception("Unknown action: $ident");
		}
	}

	/**
	 * Playback and source commands go to the group server. Without a group server (device is not linked),
	 * the command is executed on this device.
	 */
	private function ForwardToGroupServer($ident, $value)
	{
		$serverId = $this->FindGroupServer();
		if ($serverId === null) {
			$this->HandleCoordinatorAction($ident, $value);
			return;
		}
		IPS_RequestAction($serverId, $ident, $value);
	}

	/**
	 * Send a validated control command to the device via the gateway
	 * 
	 * @param string $path e.g. 'main/setVolume' or '{zone}/setVolume' (with parameter 'zone')
	 * @return array Response of the device (response_code is 0)
	 * @throws Exception when the command is invalid, the device is not reachable or rejects it
	 */
	private function SendCommand(string $path, array $params = []): array
	{
		try {
			$request = YxcApi::Build($path, $params);
		} catch (InvalidArgumentException $e) {
			throw new Exception($e->getMessage());
		}
		
		$result = $this->GatewayRequest($request['path'], $request['query']);
		
		if ($result === null) {
			throw new Exception("Device not reachable ($path)");
		}
		
		$code = $result['response_code'] ?? -1;
		if ($code !== 0) {
			throw new Exception("Device rejected $path: " . YxcApi::ErrorText((int)$code) . " (response_code $code)");
		}
		
		return $result;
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
	 * Play a MusicCast playlist (variable is 0-based, bank 1 is the first playlist name)
	 */
	private function PlayPlaylist($playlistIndex)
	{
		$this->SendCommand('netusb/manageMcPlaylist', ['bank' => $playlistIndex + 1, 'type' => 'play', 'index' => 0, 'zone' => 'main']);
		$this->LogMessage("Playing playlist: " . ($playlistIndex + 1), KL_MESSAGE);
		$this->SetValue('Playlist', $playlistIndex);
	}

	/**
	 * Send any command of the Yamaha Extended Control API to the device
	 * 
	 * Example: MUC_SendRequest($id, 'main/setSoundProgram', ['program' => 'straight']);
	 * Zone commands also work as template: '{zone}/setMute' with ['zone' => 'zone2', 'enable' => true]
	 * 
	 * @param string $path Endpoint, e.g. 'netusb/getPlayInfo'
	 * @param array $params Parameters of the endpoint (validated against the API catalog)
	 * @return array|false Response of the device or false on error (see message log)
	 */
	public function SendRequest(string $path, array $params = [])
	{
		try {
			return $this->SendCommand($path, $params);
		} catch (Exception $e) {
			$this->LogWarning($e->getMessage());
			return false;
		}
	}

	/**
	 * Features of the device (/system/getFeatures)
	 */
	public function GetDeviceFeatures()
	{
		return $this->SendRequest('system/getFeatures');
	}

	/**
	 * Status of a zone (/<zone>/getStatus)
	 */
	public function GetZoneStatus(string $zone = 'main')
	{
		return $this->SendRequest($zone . '/getStatus');
	}

	public function SetZonePower(string $zone, bool $on): bool
	{
		return $this->SendRequest($zone . '/setPower', ['power' => $on ? 'on' : 'standby']) !== false;
	}

	/**
	 * @param int|string $volume Value in the range of the device or 'up' / 'down'
	 */
	public function SetZoneVolume(string $zone, $volume, int $step = 0): bool
	{
		return $this->SendRequest($zone . '/setVolume', ['volume' => $volume, 'step' => $step > 0 ? $step : null]) !== false;
	}

	public function SetZoneMute(string $zone, bool $mute): bool
	{
		return $this->SendRequest($zone . '/setMute', ['enable' => $mute]) !== false;
	}

	public function SetZoneInput(string $zone, string $input): bool
	{
		return $this->SendRequest($zone . '/setInput', ['input' => $input]) !== false;
	}

	public function SetSoundProgram(string $zone, string $program): bool
	{
		return $this->SendRequest($zone . '/setSoundProgram', ['program' => $program]) !== false;
	}

	/**
	 * @param int $minutes 0, 30, 60, 90 or 120
	 */
	public function SetSleep(string $zone, int $minutes): bool
	{
		return $this->SendRequest($zone . '/setSleep', ['sleep' => $minutes]) !== false;
	}

	/**
	 * @param string $mode '' (unchanged), 'manual', 'auto' or 'bypass'
	 */
	public function SetToneControl(string $zone, int $bass, int $treble, string $mode = ''): bool
	{
		return $this->SendRequest($zone . '/setToneControl', ['mode' => $mode === '' ? null : $mode, 'bass' => $bass, 'treble' => $treble]) !== false;
	}

	/**
	 * Switch a zone function on or off
	 * 
	 * @param string $feature direct, pure_direct, enhancer, clear_voice, bass_extension, surround_3d or contents_display
	 */
	public function SetZoneSwitch(string $zone, string $feature, bool $enable): bool
	{
		$commands = [
			'direct' => 'setDirect',
			'pure_direct' => 'setPureDirect',
			'enhancer' => 'setEnhancer',
			'clear_voice' => 'setClearVoice',
			'bass_extension' => 'setBassExtension',
			'surround_3d' => 'set3dSurround',
			'contents_display' => 'setContentsDisplay',
		];
		if (!isset($commands[$feature])) {
			$this->LogWarning("Unknown zone function: $feature");
			return false;
		}
		
		return $this->SendRequest($zone . '/' . $commands[$feature], ['enable' => $enable]) !== false;
	}

	public function RecallScene(string $zone, int $scene): bool
	{
		return $this->SendRequest($zone . '/recallScene', ['num' => $scene]) !== false;
	}

	/**
	 * @param string $cursor up, down, left, right, select or return
	 */
	public function ControlCursor(string $zone, string $cursor): bool
	{
		return $this->SendRequest($zone . '/controlCursor', ['cursor' => $cursor]) !== false;
	}

	/**
	 * @param string $menu on_screen, top_menu, menu, option, display, help, home, mode, red, green, yellow or blue
	 */
	public function ControlMenu(string $zone, string $menu): bool
	{
		return $this->SendRequest($zone . '/controlMenu', ['menu' => $menu]) !== false;
	}

	public function TunerSetBand(string $band): bool
	{
		return $this->SendRequest('tuner/setBand', ['band' => $band]) !== false;
	}

	/**
	 * @param string $tuning up, down, cancel, auto_up, auto_down, tp_up, tp_down or direct
	 * @param int $frequency kHz, only for 'direct'
	 */
	public function TunerSetFrequency(string $band, string $tuning, int $frequency = 0): bool
	{
		return $this->SendRequest('tuner/setFreq', ['band' => $band, 'tuning' => $tuning, 'num' => $frequency > 0 ? $frequency : null]) !== false;
	}

	/**
	 * @param string $band 'common' (band independent presets), 'am', 'fm' or 'dab'
	 */
	public function TunerRecallPreset(string $zone, string $band, int $number): bool
	{
		return $this->SendRequest('tuner/recallPreset', ['zone' => $zone, 'band' => $band, 'num' => $number]) !== false;
	}

	/**
	 * @param string $playback play, stop, pause, play_pause, previous, next, fast_reverse_start/end, fast_forward_start/end
	 */
	public function NetUsbPlayback(string $playback): bool
	{
		return $this->SendRequest('netusb/setPlayback', ['playback' => $playback]) !== false;
	}

	/**
	 * @param string $mode off, one or all
	 */
	public function NetUsbSetRepeat(string $mode): bool
	{
		return $this->SendRequest('netusb/setRepeat', ['mode' => $mode]) !== false;
	}

	/**
	 * @param string $mode off, on, songs or albums
	 */
	public function NetUsbSetShuffle(string $mode): bool
	{
		return $this->SendRequest('netusb/setShuffle', ['mode' => $mode]) !== false;
	}

	public function NetUsbRecallPreset(string $zone, int $number): bool
	{
		return $this->SendRequest('netusb/recallPreset', ['zone' => $zone, 'num' => $number]) !== false;
	}

	public function RequestNetworkReboot(): bool
	{
		return $this->SendRequest('system/requestNetworkReboot') !== false;
	}

	public function RequestSystemReboot(): bool
	{
		return $this->SendRequest('system/requestSystemReboot') !== false;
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
	 * Update track/playback info (state, track, shuffle, repeat, cover)
	 */
	public function playInfoUpdated()
	{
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
			$this->RefreshDistributionState();
		} catch (Exception $e) {
			$this->LogWarning("signalInfoUpdated failed: " . $e->getMessage());
		}
	}

	/**
	 * Read the group state from /dist/getDistributionInfo and store it in the attributes
	 * (group name is empty when not in a group)
	 */
	public function RefreshDistributionState(): array
	{
		$info = $this->GatewayRequest('dist/getDistributionInfo');
		if ($info === null || ($info['response_code'] ?? -1) !== 0) {
			$this->LogMessage('dist/getDistributionInfo fehlgeschlagen: ' . json_encode($info), KL_WARNING);
		} else {
			// Laut Spec ist das Gerät nur ohne Gruppe, wenn group_id leer oder 000... ist.
			// role "none" kann auch bei einer bestehenden Gruppe vorkommen.
			$groupId = $info['group_id'] ?? '';
			if (preg_match('/^0*$/', $groupId)) {
				$groupId = '';
			}
			$role = $info['role'] ?? 'none';
			if ($groupId !== '' && !empty($info['client_list'])) {
				$role = 'server';
			}
			$this->WriteAttributeString('DistRole', $role);
			$this->WriteAttributeString('DistGroupID', $groupId);

			if ($this->FindVariable('GroupName')) {
				$this->SetValue('GroupName', $groupId === '' ? '' : ($info['group_name'] ?? ''));
			}
		}

		return ['groupId' => $this->ReadAttributeString('DistGroupID'), 'role' => $this->ReadAttributeString('DistRole')];
	}

	/**
	 * Find the server (coordinator) of this device's group among the MusicCast Device instances.
	 * The state is queried live, because a client does not know the server and the stored attributes may be stale.
	 */
	private function FindGroupServer(): ?int
	{
		$groupId = $this->RefreshDistributionState()['groupId'];
		if ($groupId === '') {
			$this->LogMessage('Gruppen-Suche: Device hat keine Gruppen-ID (group_id leer)', KL_MESSAGE);
			return null;
		}

		foreach (IPS_GetInstanceListByModuleID(self::DEVICE_MODULE_GUID) as $instanceId) {
			if ($instanceId === $this->InstanceID) {
				continue;
			}
			$state = MUC_RefreshDistributionState($instanceId);
			$this->LogMessage(sprintf('Gruppen-Suche: %s group=%s role=%s', IPS_GetName($instanceId), $state['groupId'], $state['role']), KL_MESSAGE);
			if ($state['groupId'] === $groupId && $state['role'] === 'server') {
				return $instanceId;
			}
		}
		$this->LogMessage("Gruppen-Suche: kein Server mit group=$groupId in Symcon gefunden", KL_WARNING);
		return null;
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
			$this->RefreshDistributionState();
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
			// Power variables (all zones) stay visible
			$ident = IPS_GetObject($childId)['ObjectIdent'];
			if (substr($ident, -5) !== 'Power') {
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
				$this->SetBuffer('Features', json_encode($features));
				$this->CreateVolumeProfile($features);
				$this->CreateInputProfile($features);
				$this->RegisterZoneVariables($features);
				$this->RegisterTunerVariables($features);
			}
			
			$this->UpdatePresetList();
			$this->UpdatePlaylistList();
			$this->updateSpeakerIP();
			$this->signalInfoUpdated();
			$this->updateCoordinatorStatus();
			$this->RefreshStatus();
			$this->PushVisualization();
		} catch (Exception $e) {
			$this->LogError("DeviceSetup failed: " . $e->getMessage());
		}
	}

	/**
	 * Read the current state from the device (all zones, tuner and playback)
	 */
	public function RefreshStatus()
	{
		try {
			foreach ($this->GetKnownZones() as $zone) {
				$this->RefreshZone($zone);
			}
			
			$this->TunerRefresh();
			$this->playInfoUpdated();
		} catch (Exception $e) {
			$this->LogWarning("RefreshStatus failed: " . $e->getMessage());
		}
	}

	/**
	 * Read /<zone>/getStatus and update the variables of the zone
	 */
	private function RefreshZone(string $zone)
	{
		$status = $this->GatewayRequest($zone . '/getStatus');
		if ($status === null || ($status['response_code'] ?? -1) !== 0) {
			return;
		}
		
		if ($zone === 'main') {
			$this->ProcessMainSection((object)array_intersect_key($status, array_flip(['power', 'volume', 'mute', 'input'])));
		}
		$this->ApplyZoneStatus($zone, $status);
	}

	/**
	 * Main plus every additional zone that has variables
	 */
	private function GetKnownZones(): array
	{
		$zones = ['main'];
		foreach (['zone2', 'zone3', 'zone4'] as $zone) {
			if ($this->FindVariable($this->ZoneIdent($zone, 'Power')) || $this->FindVariable($this->ZoneIdent($zone, 'Input'))) {
				$zones[] = $zone;
			}
		}
		
		return $zones;
	}

	private function ZoneIdent(string $zone, string $base): string
	{
		return $zone === 'main' ? $base : ucfirst($zone) . '_' . $base;
	}

	/**
	 * @return int Variable id or 0 when the variable does not exist
	 */
	private function FindVariable(string $ident): int
	{
		return (int)@IPS_GetObjectIDByIdent($ident, $this->InstanceID);
	}

	/**
	 * Features of the device (cached, read from the device when not yet known)
	 */
	private function GetCachedFeatures(): ?array
	{
		$cached = json_decode($this->GetBuffer('Features'), true);
		if (is_array($cached)) {
			return $cached;
		}
		
		$features = $this->GatewayRequest('system/getFeatures');
		if ($features !== null) {
			$this->SetBuffer('Features', json_encode($features));
		}
		
		return $features;
	}

	/**
	 * Whether the zone offers the function described by a ZONE_FEATURES entry
	 */
	private function ZoneSupports(array $zoneInfo, array $feature): bool
	{
		if ($feature['func'] !== null && !in_array($feature['func'], $zoneInfo['func_list'] ?? [], true)) {
			return false;
		}
		if (isset($feature['list'])) {
			return !empty($zoneInfo[$feature['list']]);
		}
		
		return true;
	}

	/**
	 * Range (min, max, step) of a parameter of the zone, taken from range_step
	 */
	private function ZoneRange(array $zoneInfo, string $rangeId): ?array
	{
		foreach ($zoneInfo['range_step'] ?? [] as $range) {
			if (($range['id'] ?? '') === $rangeId) {
				return [(int)$range['min'], (int)$range['max'], max(1, (int)$range['step'])];
			}
		}
		
		return null;
	}

	/**
	 * Create the variables of every zone according to the features of the device
	 */
	private function RegisterZoneVariables(array $features)
	{
		$deviceId = $this->ReadPropertyString('DeviceID');
		
		foreach ($features['zone'] ?? [] as $zoneIndex => $zoneInfo) {
			$zone = $zoneInfo['id'] ?? '';
			if (!in_array($zone, YxcApi::ZONES, true)) {
				continue;
			}
			
			$position = 100 * ($zoneIndex + 1);
			$prefix = $zone === 'main' ? '' : 'Zone ' . substr($zone, 4) . ' ';
			$created = 0;
			
			foreach (array_keys(self::ZONE_FEATURES) as $offset => $base) {
				$feature = self::ZONE_FEATURES[$base];
				if (($zone === 'main' && in_array($base, self::LEGACY_MAIN, true)) || !$this->ZoneSupports($zoneInfo, $feature)) {
					continue;
				}
				
				try {
					$profileName = "MUC_{$base}_{$deviceId}_{$zone}";
					$type = 'integer';
					$profile = $profileName;
					
					switch ($feature['kind']) {
						case 'power':
							$type = 'boolean';
							$profile = '~Switch';
							break;
						case 'switch':
							$type = 'boolean';
							$profile = $feature['profile'] ?? '~Switch';
							break;
						case 'sleep':
							$profile = 'MUC_Sleep';
							break;
						case 'range':
							$range = $this->ZoneRange($zoneInfo, $feature['range']);
							if ($range === null) {
								continue 2;
							}
							$this->EnsureProfile($profileName, 1, [], $range);
							break;
						case 'list':
							$associations = [];
							foreach (array_values($zoneInfo[$feature['list']]) as $index => $id) {
								$associations[] = [$index, $id];
							}
							$this->EnsureProfile($profileName, 1, $associations);
							break;
					}
					
					$this->RegisterVariable($this->ZoneIdent($zone, $base), $prefix . $feature['name'], $type, $profile, $position + $offset, true);
					$created++;
				} catch (Exception $e) {
					$this->LogWarning("Variable $base ($zone) failed: " . $e->getMessage());
				}
			}
			
			$this->LogMessage("Zone $zone: $created additional variables", KL_MESSAGE);
		}
	}

	/**
	 * Update the variables of a zone from a status or event object
	 */
	private function ApplyZoneStatus(string $zone, array $status)
	{
		foreach (self::ZONE_FEATURES as $base => $feature) {
			if ($zone === 'main' && in_array($base, self::LEGACY_MAIN, true)) {
				continue;
			}
			
			$value = $status;
			foreach ((array)$feature['status'] as $key) {
				$value = is_array($value) && array_key_exists($key, $value) ? $value[$key] : null;
			}
			
			$ident = $this->ZoneIdent($zone, $base);
			$variableId = $value === null ? 0 : $this->FindVariable($ident);
			if ($variableId === 0) {
				continue;
			}
			
			try {
				switch ($feature['kind']) {
					case 'power':
						$this->SetValue($ident, $value === 'on');
						break;
					case 'switch':
						$this->SetValue($ident, (bool)$value);
						break;
					case 'list':
						$this->SetValue($ident, $this->GetVariableIntegerByName($variableId, (string)$value));
						break;
					default:
						$this->SetValue($ident, (int)round((float)$value));
				}
			} catch (Exception $e) {
				$this->LogWarning("Status $base ($zone): " . $e->getMessage());
			}
		}
	}

	/**
	 * Actions of the additional variables (zones and tuner)
	 * 
	 * @return bool true when the ident was handled
	 */
	private function HandleGenericAction($ident, $value): bool
	{
		$zone = 'main';
		$base = $ident;
		if (preg_match('/^Zone([234])_(.+)$/', $ident, $matches)) {
			$zone = 'zone' . $matches[1];
			$base = $matches[2];
		}
		
		if (isset(self::ZONE_FEATURES[$base]) && ($zone !== 'main' || !in_array($base, self::LEGACY_MAIN, true))) {
			$this->SetZoneFeature($zone, $base, $value);
			return true;
		}
		
		switch ($ident) {
			case 'TunerBand':
				$this->SendCommand('tuner/setBand', ['band' => $this->GetVariableValueName($this->GetIDForIdent($ident), $value)]);
				$this->SetValue($ident, $value);
				return true;
			case 'TunerPreset':
				$this->RecallTunerPreset((int)$value);
				return true;
		}
		
		return false;
	}

	/**
	 * Send the value of a zone variable to the device
	 */
	private function SetZoneFeature(string $zone, string $base, $value)
	{
		$feature = self::ZONE_FEATURES[$base];
		$ident = $this->ZoneIdent($zone, $base);
		
		switch ($feature['kind']) {
			case 'power':
				$params = ['power' => $value ? 'on' : 'standby'];
				break;
			case 'switch':
				$params = ['enable' => (bool)$value];
				break;
			case 'list':
				$params = [$feature['param'] => $this->GetVariableValueName($this->GetIDForIdent($ident), $value)];
				break;
			default:
				$params = [$feature['param'] => (int)$value];
		}
		
		$this->SendCommand($zone . '/' . $feature['cmd'], $params);
		$this->LogMessage("$ident: " . json_encode($params), KL_MESSAGE);
		$this->SetValue($ident, $value);
	}

	/**
	 * Create the tuner variables when the device has a tuner
	 */
	private function RegisterTunerVariables(array $features)
	{
		$tuner = $features['tuner'] ?? null;
		if (!is_array($tuner)) {
			return;
		}
		
		try {
			$deviceId = $this->ReadPropertyString('DeviceID');
			
			$bands = array_values(array_intersect(self::TUNER_BANDS, $tuner['func_list'] ?? []));
			if (!empty($bands)) {
				$associations = [];
				foreach ($bands as $index => $band) {
					$associations[] = [$index, $band];
				}
				$this->EnsureProfile("MUC_TunerBand_$deviceId", 1, $associations);
				$this->RegisterVariable('TunerBand', 'Tuner Band', 'integer', "MUC_TunerBand_$deviceId", 200, true);
			}
			
			$presetCount = (int)($tuner['preset']['num'] ?? 0);
			if ($presetCount > 0) {
				$associations = [[0, '-']];
				for ($number = 1; $number <= $presetCount; $number++) {
					$associations[] = [$number, "Preset $number"];
				}
				$this->EnsureProfile("MUC_TunerPreset_$deviceId", 1, $associations);
				$this->RegisterVariable('TunerPreset', 'Tuner Preset', 'integer', "MUC_TunerPreset_$deviceId", 201, true);
			}
			
			$this->RegisterVariable('TunerFrequency', 'Tuner Frequency', 'string', '', 202, false);
			$this->RegisterVariable('TunerStation', 'Tuner Station', 'string', '', 203, false);
		} catch (Exception $e) {
			$this->LogWarning("RegisterTunerVariables failed: " . $e->getMessage());
		}
	}

	/**
	 * Update the tuner variables from /tuner/getPlayInfo
	 */
	private function TunerRefresh()
	{
		if (!$this->FindVariable('TunerFrequency')) {
			return;
		}
		
		$info = $this->GatewayRequest('tuner/getPlayInfo');
		if ($info === null || ($info['response_code'] ?? -1) !== 0) {
			return;
		}
		
		$band = $info['band'] ?? '';
		$section = $info[$band] ?? [];
		
		try {
			if ($this->FindVariable('TunerBand')) {
				$this->SetValue('TunerBand', $this->GetVariableIntegerByName($this->GetIDForIdent('TunerBand'), $band));
			}
		} catch (Exception $e) {
			$this->LogWarning('TunerBand: ' . $e->getMessage());
		}
		
		if ($this->FindVariable('TunerPreset')) {
			$this->SetValue('TunerPreset', (int)($section['preset'] ?? 0));
		}
		
		if ($band === 'fm') {
			$frequency = sprintf('%.2f MHz', ($section['freq'] ?? 0) / 1000);
			$station = $info['rds']['program_service'] ?? '';
		} elseif ($band === 'am') {
			$frequency = ($section['freq'] ?? 0) . ' kHz';
			$station = '';
		} else {
			$frequency = $section['ch_label'] ?? '';
			$station = $section['service_label'] ?? '';
		}
		
		$this->SetValue('TunerFrequency', $frequency);
		$this->SetValue('TunerStation', $station);
	}

	/**
	 * Recall a tuner preset (preset type 'common' ignores the band)
	 */
	private function RecallTunerPreset(int $number)
	{
		if ($number < 1) {
			return;
		}
		
		$features = $this->GetCachedFeatures();
		$band = 'common';
		if (($features['tuner']['preset']['type'] ?? 'common') === 'separate') {
			$band = $this->GetVariableValueName($this->GetIDForIdent('TunerBand'), $this->GetValue('TunerBand'));
		}
		
		$this->SendCommand('tuner/recallPreset', ['zone' => 'main', 'band' => $band, 'num' => $number]);
		$this->SetValue('TunerPreset', $number);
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
	 * Read the preset list from the device and update the favorite selection profile
	 */
	private function UpdatePresetList()
	{
		$response = $this->GatewayRequest('netusb/getPresetInfo');
		if ($response === null || !isset($response['preset_info'])) {
			$this->LogWarning("Could not read preset list, favorite selection is not updated");
			return;
		}
		$this->CreateFavoriteProfile($response['preset_info']);
	}

	/**
	 * Read the MusicCast playlist names and update the playlist selection profile (index 0 = bank 1)
	 */
	private function UpdatePlaylistList()
	{
		$features = $this->GetCachedFeatures();
		if (!in_array('mc_playlist', $features['netusb']['func_list'] ?? [], true)) {
			return;
		}
		$response = $this->GatewayRequest('netusb/getMcPlaylistName');
		if ($response === null || empty($response['name_list'])) {
			$this->LogWarning("Could not read playlist names, playlist selection is not updated");
			return;
		}
		$associations = [];
		foreach (array_values($response['name_list']) as $index => $name) {
			$text = trim((string)$name);
			$associations[] = [$index, $text !== '' ? $text : 'Playlist ' . ($index + 1)];
		}
		$profileName = "MUC_Playlist_" . $this->ReadPropertyString('DeviceID');
		$this->EnsureProfile($profileName, 1, $associations);
		IPS_SetVariableCustomProfile($this->GetIDForIdent('Playlist'), $profileName);
	}

	/**
	 * Create the favorite selection profile from the device preset list (index 0 = preset 1)
	 */
	private function CreateFavoriteProfile(array $presets)
	{
		try {
			$associations = [];
			foreach (array_values($presets) as $index => $preset) {
				$text = trim((string)($preset['text'] ?? ''));
				$associations[] = [$index, $text !== '' ? $text : 'Favorite ' . ($index + 1)];
			}
			if (count($associations) === 0) {
				return;
			}
			
			$profileName = "MUC_Favorite_" . $this->ReadPropertyString('DeviceID');
			$this->EnsureProfile($profileName, 1, $associations);
			IPS_SetVariableCustomProfile($this->GetIDForIdent('Favorite'), $profileName);
			$this->LogMessage("Favorite profile updated: $profileName (" . count($associations) . " presets)", KL_MESSAGE);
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