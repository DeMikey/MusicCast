<?php

/**
 * Update form.json files with current network interface IPs
 * Run this script to populate the Network Interface dropdowns with real IPs
 * 
 * Usage: php update_network_interfaces.php
 */

echo "╔═══════════════════════════════════════════════════════════════╗\n";
echo "║  Updating Network Interface Options in form.json Files       ║\n";
echo "╚═══════════════════════════════════════════════════════════════╝\n\n";

// Get network interfaces
$networkInfo = shell_exec('ip addr show | grep -E "inet " | grep -v 127.0.0.1');
$interfaces = [];

if ($networkInfo) {
	$lines = explode("\n", trim($networkInfo));
	$index = 0;
	
	foreach ($lines as $line) {
		if (preg_match('/inet\s+([0-9.]+)/', $line, $matches)) {
			$ip = $matches[1];
			$interfaces[] = [
				'caption' => "Interface $index ($ip)",
				'value' => $index
			];
			echo "✓ Interface $index: $ip\n";
			$index++;
		}
	}
}

// If no interfaces found, use defaults
if (empty($interfaces)) {
	echo "⚠ No interfaces found, using defaults\n";
	for ($i = 0; $i < 11; $i++) {
		$interfaces[] = [
			'caption' => "Interface $i",
			'value' => $i
		];
	}
}

// Update Configurator form.json
$configFormPath = __DIR__ . '/MusicCastConfigurator/form.json';
updateFormJson($configFormPath, $interfaces);

// Update Device form.json
$deviceFormPath = __DIR__ . '/IPSMusicCastDevice/form.json';
updateFormJson($deviceFormPath, $interfaces);

echo "\n✅ Done! Network interface options updated.\n";

/**
 * Update Network Interface options in form.json
 */
function updateFormJson($filePath, $interfaces) {
	if (!file_exists($filePath)) {
		echo "⚠ File not found: $filePath\n";
		return;
	}
	
	$json = file_get_contents($filePath);
	$form = json_decode($json, true);
	
	if (!$form) {
		echo "✗ Invalid JSON in $filePath\n";
		return;
	}
	
	// Find NetworkInterface element
	$found = false;
	foreach ($form['elements'] as &$element) {
		if ($element['type'] === 'Select' && $element['name'] === 'NetworkInterface') {
			$element['options'] = $interfaces;
			$found = true;
			echo "✓ Updated: " . basename($filePath) . "\n";
			break;
		}
	}
	
	if (!$found) {
		echo "⚠ NetworkInterface field not found in " . basename($filePath) . "\n";
		return;
	}
	
	// Write back
	$newJson = json_encode($form, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
	file_put_contents($filePath, $newJson);
}
