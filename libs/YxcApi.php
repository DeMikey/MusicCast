<?php

/**
 * Katalog der Yamaha Extended Control API (YXC_API_Spec_Basic.pdf, Rev. 2.00)
 *
 * Enthält alle GET-Endpunkte der Basic-Spezifikation. Nicht enthalten sind
 * POST-Endpunkte (setNameText, setSearchString, setAlarmSettings), Netzwerk-/WLAN-/IP-Einstellungen
 * und der MAC-Filter, da sie das Gerät unerreichbar machen können.
 *
 * Endpunkte mit Zone werden als '{zone}/<name>' geführt. Beim Aufruf kann entweder
 * der konkrete Pfad ('main/setVolume') oder die Vorlage mit Parameter 'zone' verwendet werden.
 */
class YxcApi
{
	public const ZONES = ['main', 'zone2', 'zone3', 'zone4'];

	private const RESPONSE_CODES = [
		0 => 'Erfolgreich',
		1 => 'Gerät initialisiert noch',
		2 => 'Interner Fehler',
		3 => 'Ungültige Anfrage',
		4 => 'Ungültiger Parameter',
		5 => 'Im aktuellen Zustand nicht möglich',
		6 => 'Timeout',
		99 => 'Firmware-Update läuft',
		100 => 'Zugriffsfehler',
		101 => 'Sonstiger Fehler',
		102 => 'Falscher Benutzername',
		103 => 'Falsches Passwort',
		104 => 'Konto abgelaufen',
		105 => 'Konto getrennt',
		106 => 'Maximale Kontenzahl erreicht',
		107 => 'Server-Wartung',
		108 => 'Ungültiges Konto',
		109 => 'Lizenzfehler',
		110 => 'Nur-Lesen-Modus',
		111 => 'Maximale Senderzahl erreicht',
		112 => 'Zugriff verweigert',
		113 => 'Ziel-Playlist muss angegeben werden',
		114 => 'Neue Playlist muss erstellt werden',
		115 => 'Maximale Zahl gleichzeitiger Logins erreicht',
		200 => 'Link wird aufgebaut',
		201 => 'Link wird getrennt',
	];

	private static ?array $endpoints = null;

	public static function ErrorText(int $code): string
	{
		return self::RESPONSE_CODES[$code] ?? "Unbekannter Fehlercode $code";
	}

	/**
	 * @return array Endpunkt-Vorlage => Parameter-Spezifikationen
	 */
	public static function Endpoints(): array
	{
		if (self::$endpoints === null) {
			self::$endpoints = self::BuildCatalog();
		}
		return self::$endpoints;
	}

	/**
	 * Prüft Pfad und Parameter und liefert den aufzurufenden Pfad samt Query-Parametern
	 *
	 * @param string $path 'main/setVolume' oder '{zone}/setVolume'
	 * @param array $params Parameter (bei '{zone}/...' inkl. 'zone')
	 * @return array ['path' => string, 'query' => array<string,string>]
	 * @throws InvalidArgumentException bei unbekanntem Endpunkt oder ungültigen Parametern
	 */
	public static function Build(string $path, array $params = []): array
	{
		$path = trim($path, '/');
		$segments = explode('/', $path, 2);
		if (count($segments) !== 2) {
			throw new InvalidArgumentException("Ungültiger Pfad: $path");
		}
		
		$template = $path;
		if (in_array($segments[0], self::ZONES, true)) {
			$template = '{zone}/' . $segments[1];
			$params['zone'] = $segments[0];
		}
		
		$endpoints = self::Endpoints();
		if (!isset($endpoints[$template])) {
			throw new InvalidArgumentException("Unbekannter Endpunkt: $path");
		}
		
		$specs = $endpoints[$template];
		if (strpos($template, '{zone}') === 0) {
			$specs = ['zone' => self::Param('string', true, self::ZONES)] + $specs;
		}
		
		foreach (array_keys($params) as $name) {
			if (!isset($specs[$name])) {
				throw new InvalidArgumentException("Unbekannter Parameter '$name' für $template");
			}
		}
		
		$query = [];
		foreach ($specs as $name => $spec) {
			if (!array_key_exists($name, $params) || $params[$name] === null) {
				if ($spec['required']) {
					throw new InvalidArgumentException("Parameter '$name' fehlt für $template");
				}
				continue;
			}
			$query[$name] = self::NormalizeValue($name, $params[$name], $spec);
		}
		
		$resolved = $template;
		if (strpos($template, '{zone}') === 0) {
			$resolved = $query['zone'] . substr($template, strlen('{zone}'));
			unset($query['zone']);
		}
		
		return ['path' => $resolved, 'query' => $query];
	}

	private static function NormalizeValue(string $name, $value, array $spec): string
	{
		switch ($spec['type']) {
			case 'bool':
				if (is_bool($value)) {
					return $value ? 'true' : 'false';
				}
				if (in_array($value, ['true', '1', 1], true)) {
					return 'true';
				}
				if (in_array($value, ['false', '0', 0], true)) {
					return 'false';
				}
				throw new InvalidArgumentException("Parameter '$name' muss boolesch sein");
			
			case 'int':
			case 'float':
				if (is_string($value) && !empty($spec['alt']) && in_array($value, $spec['alt'], true)) {
					return $value;
				}
				if (!is_numeric($value)) {
					throw new InvalidArgumentException("Parameter '$name' muss numerisch sein");
				}
				$number = $spec['type'] === 'int' ? (int)$value : (float)$value;
				if (($spec['min'] !== null && $number < $spec['min']) || ($spec['max'] !== null && $number > $spec['max'])) {
					throw new InvalidArgumentException("Parameter '$name' außerhalb des Bereichs");
				}
				if (!empty($spec['enum']) && !in_array($number, $spec['enum'], true)) {
					throw new InvalidArgumentException("Parameter '$name' hat einen ungültigen Wert");
				}
				return (string)$number;
			
			default:
				$text = (string)$value;
				if ($text === '') {
					throw new InvalidArgumentException("Parameter '$name' darf nicht leer sein");
				}
				if (!empty($spec['enum']) && !in_array($text, $spec['enum'], true)) {
					throw new InvalidArgumentException("Parameter '$name' muss einer von " . implode(', ', $spec['enum']) . ' sein');
				}
				if ($spec['pattern'] !== null && !preg_match($spec['pattern'], $text)) {
					throw new InvalidArgumentException("Parameter '$name' hat ein ungültiges Format");
				}
				return $text;
		}
	}

	private static function Param(string $type, bool $required = false, ?array $enum = null, $min = null, $max = null, ?string $pattern = null, ?array $alt = null): array
	{
		return ['type' => $type, 'required' => $required, 'enum' => $enum, 'min' => $min, 'max' => $max, 'pattern' => $pattern, 'alt' => $alt];
	}

	private static function BuildCatalog(): array
	{
		$bool = self::Param('bool', true);
		$zones = self::ZONES;
		$onOff = ['enable' => $bool];
		$repeat = ['mode' => self::Param('string', true, ['off', 'one', 'all'])];
		$shuffle = ['mode' => self::Param('string', true, ['off', 'on', 'songs', 'albums'])];
		$num = ['num' => self::Param('int', true, null, 1, 512)];
		$preset = self::Param('int', true, null, 1, 100);
		$timeout = self::Param('int', true, null, 0, 60000);
		$netInputs = self::Param('string', true);

		return [
			// System
			'system/getDeviceInfo' => [],
			'system/getFeatures' => [],
			'system/getNetworkStatus' => [],
			'system/getNetworkStandby' => [],
			'system/setNetworkStandby' => ['standby' => self::Param('string', true, ['off', 'on', 'auto'])],
			'system/getBluetoothInfo' => [],
			'system/setBluetoothStandby' => $onOff,
			'system/setBluetoothTxSetting' => $onOff,
			'system/getBluetoothDeviceList' => [],
			'system/updateBluetoothDeviceList' => [],
			'system/connectBluetoothDevice' => ['address' => self::Param('string', true, null, null, null, '/^[0-9A-Fa-f]{12}$/')],
			'system/disconnectBluetoothDevice' => [],
			'system/getFuncStatus' => [],
			'system/setAutoPowerStandby' => $onOff,
			'system/setIrSensor' => $onOff,
			'system/setSpeakerA' => $onOff,
			'system/setSpeakerB' => $onOff,
			'system/setDimmer' => ['value' => self::Param('int', true, null, -1, 100)],
			'system/setZoneBVolumeSync' => $onOff,
			'system/setHdmiOut1' => $onOff,
			'system/setHdmiOut2' => $onOff,
			'system/setHdmiOut3' => $onOff,
			'system/getNameText' => ['id' => self::Param('string')],
			'system/getLocationInfo' => [],
			'system/getStereoPairInfo' => [],
			'system/sendIrCode' => ['code' => self::Param('string', true, null, null, null, '/^[0-9A-Fa-f]{8}$/')],
			'system/getRemoteInfo' => [],
			'system/requestNetworkReboot' => [],
			'system/requestSystemReboot' => [],
			'system/getAdvancedFeatures' => [],
			'system/setAutoPlay' => $onOff,
			'system/setSpeakerPattern' => ['num' => self::Param('int', true, null, 1, 100)],
			'system/setPartyMode' => $onOff,

			// Zone
			'{zone}/getStatus' => [],
			'{zone}/getSoundProgramList' => [],
			'{zone}/setPower' => ['power' => self::Param('string', true, ['on', 'standby', 'toggle'])],
			'{zone}/setSleep' => ['sleep' => self::Param('int', true, [0, 30, 60, 90, 120])],
			'{zone}/setVolume' => [
				'volume' => self::Param('int', true, null, 0, null, null, ['up', 'down']),
				'step' => self::Param('int', false, null, 1),
			],
			'{zone}/setMute' => $onOff,
			'{zone}/setInput' => [
				'input' => self::Param('string', true),
				'mode' => self::Param('string', false, ['autoplay_disabled']),
			],
			'{zone}/setSoundProgram' => ['program' => self::Param('string', true)],
			'{zone}/set3dSurround' => $onOff,
			'{zone}/setDirect' => $onOff,
			'{zone}/setPureDirect' => $onOff,
			'{zone}/setEnhancer' => $onOff,
			'{zone}/setToneControl' => [
				'mode' => self::Param('string', false, ['manual', 'auto', 'bypass']),
				'bass' => self::Param('int'),
				'treble' => self::Param('int'),
			],
			'{zone}/setEqualizer' => [
				'mode' => self::Param('string', false, ['manual', 'auto', 'bypass']),
				'low' => self::Param('int'),
				'mid' => self::Param('int'),
				'high' => self::Param('int'),
			],
			'{zone}/setBalance' => ['value' => self::Param('int', true)],
			'{zone}/setDialogueLevel' => ['value' => self::Param('int', true)],
			'{zone}/setDialogueLift' => ['value' => self::Param('int', true)],
			'{zone}/setClearVoice' => $onOff,
			'{zone}/setSubwooferVolume' => ['volume' => self::Param('int', true)],
			'{zone}/setBassExtension' => $onOff,
			'{zone}/getSignalInfo' => [],
			'{zone}/prepareInputChange' => ['input' => self::Param('string', true)],
			'{zone}/recallScene' => ['num' => self::Param('int', true, null, 1, 32)],
			'{zone}/setContentsDisplay' => $onOff,
			'{zone}/controlCursor' => ['cursor' => self::Param('string', true, ['up', 'down', 'left', 'right', 'select', 'return'])],
			'{zone}/controlMenu' => ['menu' => self::Param('string', true, ['on_screen', 'top_menu', 'menu', 'option', 'display', 'help', 'home', 'mode', 'red', 'green', 'yellow', 'blue'])],
			'{zone}/setActualVolume' => [
				'mode' => self::Param('string', true, ['db', 'numeric']),
				'value' => self::Param('float'),
			],
			'{zone}/setAudioSelect' => ['type' => self::Param('string', true, ['auto', 'hdmi', 'coax_opt', 'analog'])],
			'{zone}/setSurroundDecoderType' => ['type' => self::Param('string', true)],

			// Tuner
			'tuner/getPresetInfo' => ['band' => self::Param('string', true, ['common', 'am', 'fm', 'dab'])],
			'tuner/getPlayInfo' => [],
			'tuner/setBand' => ['band' => self::Param('string', true, ['am', 'fm', 'dab'])],
			'tuner/setFreq' => [
				'band' => self::Param('string', true, ['am', 'fm']),
				'tuning' => self::Param('string', true, ['up', 'down', 'cancel', 'auto_up', 'auto_down', 'tp_up', 'tp_down', 'direct']),
				'num' => self::Param('int', false, null, 0),
			],
			'tuner/recallPreset' => [
				'zone' => self::Param('string', true, $zones),
				'band' => self::Param('string', true, ['common', 'am', 'fm', 'dab']),
				'num' => $preset,
			],
			'tuner/switchPreset' => ['dir' => self::Param('string', true, ['next', 'previous'])],
			'tuner/storePreset' => ['num' => $preset],
			'tuner/clearPreset' => ['band' => self::Param('string', true, ['common', 'am', 'fm', 'dab']), 'num' => $preset],
			'tuner/startAutoPreset' => ['band' => self::Param('string', true, ['fm'])],
			'tuner/cancelAutoPreset' => ['band' => self::Param('string', true, ['fm'])],
			'tuner/movePreset' => [
				'band' => self::Param('string', true, ['common', 'am', 'fm', 'dab']),
				'from' => $preset,
				'to' => $preset,
			],
			'tuner/startDabInitialScan' => [],
			'tuner/cancelDabInitialScan' => [],
			'tuner/setDabTuneAid' => ['action' => self::Param('string', true, ['start', 'stop', 'up', 'down'])],
			'tuner/setDabService' => ['dir' => self::Param('string', true, ['next', 'previous'])],

			// Net/USB
			'netusb/getPresetInfo' => [],
			'netusb/getPlayInfo' => [],
			'netusb/setPlayback' => ['playback' => self::Param('string', true, ['play', 'stop', 'pause', 'play_pause', 'previous', 'next', 'fast_reverse_start', 'fast_reverse_end', 'fast_forward_start', 'fast_forward_end'])],
			'netusb/setPlayPosition' => ['position' => self::Param('int', true, null, 0, 59999)],
			'netusb/setRepeat' => $repeat,
			'netusb/setShuffle' => $shuffle,
			'netusb/toggleRepeat' => [],
			'netusb/toggleShuffle' => [],
			'netusb/getListInfo' => [
				'list_id' => self::Param('string', false, ['main', 'auto_complete', 'search_artist', 'search_track']),
				'input' => $netInputs,
				'index' => self::Param('int', false, null, 0, 64992),
				'size' => self::Param('int', true, null, 1, 8),
				'lang' => self::Param('string', false, ['en', 'ja', 'fr', 'de', 'es', 'ru', 'it', 'zh']),
			],
			'netusb/setListControl' => [
				'list_id' => self::Param('string', false, ['main', 'auto_complete', 'search_artist', 'search_track']),
				'type' => self::Param('string', true, ['select', 'play', 'return']),
				'index' => self::Param('int', false, null, 0, 64999),
				'zone' => self::Param('string', false, $zones),
			],
			'netusb/recallPreset' => ['zone' => self::Param('string', true, $zones), 'num' => $preset],
			'netusb/storePreset' => ['num' => $preset],
			'netusb/clearPreset' => ['num' => $preset],
			'netusb/movePreset' => ['from' => $preset, 'to' => $preset],
			'netusb/getMcPlaylistName' => [],
			'netusb/manageMcPlaylist' => [
				'bank' => self::Param('int', true, null, 1, 5),
				'type' => self::Param('string', true, ['play']),
				'index' => self::Param('int', true, null, 0, 199),
				'zone' => self::Param('string', true, $zones),
			],
			'netusb/getSettings' => [],
			'netusb/setQuality' => [
				'input' => self::Param('string', true, ['qobuz']),
				'value' => self::Param('string', true, ['hr_192_24', 'hr_96_24', 'cd_44_16', 'mp3_320']),
			],
			'netusb/getRecentInfo' => [],
			'netusb/recallRecentItem' => ['zone' => self::Param('string', true, $zones), 'num' => $preset],
			'netusb/clearRecentInfo' => [],
			'netusb/managePlay' => [
				'type' => self::Param('string', true, ['add_bookmark', 'add_track', 'add_album', 'add_channel_track', 'add_channel_artist', 'add_playlist', 'add_to_playlist', 'thumbs_up', 'thumbs_down', 'mark_tired']),
				'timeout' => $timeout,
			],
			'netusb/manageList' => [
				'list_id' => self::Param('string', false, ['main', 'auto_complete', 'search_artist', 'search_track']),
				'type' => self::Param('string', true, ['add_bookmark', 'add_track', 'add_album', 'add_artist', 'add_channel', 'add_playlist', 'remove_bookmark', 'remove_track', 'remove_album', 'remove_artist', 'remove_channel', 'remove_playlist', 'remove_from_playlist', 'end_auto_complete']),
				'index' => self::Param('int', false, null, 0, 64999),
				'zone' => self::Param('string', false, $zones),
				'timeout' => $timeout,
			],
			'netusb/getPlayDescription' => ['type' => self::Param('string', true, ['why_this_song']), 'timeout' => $timeout],
			'netusb/setListSortOption' => ['input' => self::Param('string', true, ['pandora']), 'type' => self::Param('string', true, ['date', 'alphabet', 'recent'])],
			'netusb/getAccountStatus' => [],
			'netusb/getServiceInfo' => [
				'input' => self::Param('string', true, ['pandora', 'napster']),
				'type' => self::Param('string', true, ['account_list', 'licensing', 'activation_code']),
				'timeout' => $timeout,
			],

			// CD
			'cd/getPlayInfo' => [],
			'cd/setPlayback' => [
				'playback' => self::Param('string', true, ['play', 'stop', 'pause', 'previous', 'next', 'fast_reverse_start', 'fast_reverse_end', 'fast_forward_start', 'fast_forward_end', 'track_select']),
				'num' => array_merge($num['num'], ['required' => false]),
			],
			'cd/toggleTray' => [],
			'cd/setRepeat' => ['mode' => self::Param('string', true, ['off', 'one', 'all', 'folder'])],
			'cd/setShuffle' => ['mode' => self::Param('string', true, ['off', 'on', 'folder'])],
			'cd/toggleRepeat' => [],
			'cd/toggleShuffle' => [],

			// Clock
			'clock/getSettings' => [],
			'clock/setAutoSync' => $onOff,
			'clock/setDateAndTime' => ['date_time' => self::Param('string', true, null, null, null, '/^\d{12}$/')],
			'clock/setClockFormat' => ['format' => self::Param('string', true, ['12h', '24h'])],
		];
	}
}
