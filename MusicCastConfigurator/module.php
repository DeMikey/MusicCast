<?php

/**
 * MusicCast Configurator Modul
 * 
 * Instanz-Konfigurator: zeigt die vom MusicCast Gateway erkannten Geräte an
 * und legt auf Wunsch MusicCast Device Instanzen an.
 */
class MusicCastConfigurator extends IPSModule
{
	// Daten-GUIDs für die Kommunikation mit dem MusicCast Gateway
	private const DATA_ID_TO_GATEWAY = '{D1A21138-9C67-4F56-97F9-A26B53ADCB53}';
	private const GATEWAY_MODULE_ID = '{C13D7F88-B8A6-4B75-B426-C0E5B1D8B9C2}';
	private const DEVICE_MODULE_ID = '{332C2875-7503-4054-95BE-250081AF03DF}';

	public function Create()
	{
		parent::Create();
		
		// Legt bei Bedarf automatisch ein MusicCast Gateway als Parent an
		$this->ConnectParent(self::GATEWAY_MODULE_ID);
	}

	public function ApplyChanges()
	{
		parent::ApplyChanges();
		
		$this->SetStatus($this->HasActiveParent() ? 102 : 104);
	}

	/**
	 * Empfängt die vom Gateway erkannten Geräte und aktualisiert bei Änderungen die Liste
	 */
	public function ReceiveData($JSONString)
	{
		$data = json_decode($JSONString, true);
		if (($data['Command'] ?? '') !== 'Devices') {
			return;
		}
		
		unset($data['DataID'], $data['Command']);
		$payload = json_encode($data);
		
		if ($payload !== $this->GetBuffer('Payload')) {
			$this->SetBuffer('Payload', $payload);
			$this->ReloadForm();
		}
	}

	/**
	 * Stößt eine neue Discovery im Gateway an
	 * 
	 * @return void
	 */
	public function Discover()
	{
		$this->RequestPayload('Discover');
		$this->ReloadForm();
	}

	/**
	 * Liefert das Konfigurationsformular mit den vom Gateway erkannten Geräten
	 */
	public function GetConfigurationForm()
	{
		$form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
		
		if (!$this->HasActiveParent()) {
			array_unshift($form['elements'], [
				'type' => 'Label',
				'caption' => 'Kein aktives MusicCast Gateway verbunden.'
			]);
			return json_encode($form);
		}
		
		$payload = $this->RequestPayload('GetDevices');
		$devices = $payload['Devices'] ?? [];
		
		if (empty($devices)) {
			array_unshift($form['elements'], [
				'type' => 'Label',
				'caption' => 'Es wurden noch keine MusicCast Geräte erkannt. Mit "Jetzt scannen" kann die Suche erneut gestartet werden.'
			]);
		}
		
		$values = [];
		foreach ($devices as $device) {
			$values[] = [
				'name' => $device['name'],
				'model' => $device['model'],
				'host' => $device['ip'],
				'deviceId' => $device['uuid'],
				'instanceID' => $this->FindDeviceInstance($device['ip']),
				'create' => [
					'moduleID' => self::DEVICE_MODULE_ID,
					'configuration' => [
						'DeviceID' => $device['uuid'],
						'Host' => $device['ip'],
						'Name' => $device['name'],
						'Port' => $payload['APIPort'] ?? 80,
						'NotificationPort' => $payload['NotificationPort'] ?? 41100,
						'NetworkInterface' => $payload['NetworkInterface'] ?? 0
					]
				]
			];
		}
		
		foreach ($form['elements'] as &$element) {
			if (($element['name'] ?? '') === 'Devices') {
				$element['values'] = $values;
			}
		}
		unset($element);
		
		return json_encode($form);
	}

	/**
	 * Fragt das Gateway nach den erkannten Geräten
	 * 
	 * @param string $command 'GetDevices' (Cache) oder 'Discover' (neue Suche)
	 * @return array Payload mit 'Devices' und Verbindungs-Einstellungen
	 */
	private function RequestPayload(string $command): array
	{
		if (!$this->HasActiveParent()) {
			return [];
		}
		
		$result = $this->SendDataToParent(json_encode([
			'DataID' => self::DATA_ID_TO_GATEWAY,
			'Command' => $command
		]));
		
		$payload = json_decode((string)$result, true);
		return is_array($payload) ? $payload : [];
	}

	/**
	 * Findet eine bestehende MusicCast Device Instanz anhand der IP-Adresse
	 * 
	 * @param string $ip IP-Adresse des Geräts
	 * @return int Instanz-ID oder 0, wenn noch keine Instanz existiert
	 */
	private function FindDeviceInstance(string $ip): int
	{
		foreach (IPS_GetInstanceListByModuleID(self::DEVICE_MODULE_ID) as $instanceId) {
			if (IPS_GetProperty($instanceId, 'Host') === $ip) {
				return $instanceId;
			}
		}
		
		return 0;
	}
}
