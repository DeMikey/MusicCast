# MusicCast Configurator

Instanz-Konfigurator: zeigt die vom MusicCast Gateway erkannten Geräte und legt
daraus **MusicCast Device** Instanzen an.

## Einrichtung

1. Instanz **MusicCast Configurator** anlegen. Sie verbindet sich automatisch mit einem MusicCast Gateway (wird bei Bedarf angelegt).
2. Das Formular zeigt die erkannten Geräte mit Name, Modell, IP-Adresse und Device ID.
3. Mit **Erstellen** wird für ein Gerät eine MusicCast Device Instanz angelegt (mit DeviceID, Host und Name). Bereits vorhandene Instanzen werden über die IP-Adresse erkannt und als vorhanden angezeigt.
4. **Jetzt scannen** startet im Gateway eine neue Suche und lädt die Liste neu.

Der Configurator hat keine eigenen Einstellungen. Ports und Netzwerk-Interface werden im Gateway festgelegt.

## Wie die Liste entsteht

- **Push:** nach jeder Suche sendet das Gateway die Geräteliste an den Configurator. Hat sich die Liste geändert, lädt das Formular neu.
- **Pull:** beim Öffnen des Formulars fragt der Configurator die aktuelle Liste beim Gateway ab (`GetDevices`).

Direkt nach dem Anlegen des Gateways ist die Liste kurz leer, bis die erste Suche (nach ca. 2 Sekunden plus Suchdauer) fertig ist. Dann hilft **Jetzt scannen**.

## Öffentliche Funktionen

| Funktion | Beschreibung |
|---|---|
| `MUCFG_Discover($id)` | stößt eine Suche im Gateway an und lädt das Formular neu |

## Status

| Code | Bedeutung |
|---|---|
| 102 | mit einem Gateway verbunden |
| 104 | kein Gateway verbunden |

Probleme: siehe [Fehlersuche](../docs/FEHLERSUCHE.md).
