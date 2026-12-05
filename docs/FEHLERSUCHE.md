# Fehlersuche

Alle Module schreiben ihre Meldungen in das IP-Symcon Log (Meldungen, Absender
`MusicCastGateway`, `MusicCastConfigurator` bzw. `MusicCastDevice`).

## Der Configurator zeigt keine Geräte

| Prüfen | Hinweis |
|---|---|
| Ist ein Gateway verbunden und aktiv? | Der Configurator zeigt sonst "Kein aktives MusicCast Gateway verbunden". |
| Log des Gateways bei "Jetzt scannen" | Siehe die Meldungen unten. |
| Sind Gateway und Geräte im gleichen Subnetz? | Multicast (SSDP) wird von Routern meist nicht weitergeleitet. |
| Ist im Gateway das richtige Netzwerk-Interface gewählt? | Auswahl nach IP-Adresse. |
| Ist der Netzwerkzugriff am Gerät aktiviert? | In der MusicCast Controller App. |

### Meldungen des Gateways

| Meldung | Bedeutung |
|---|---|
| `Antwort von neuer IP: x.x.x.x` | Ein Teilnehmer hat auf die Suche geantwortet. Das müssen nicht nur MusicCast Geräte sein. |
| `MusicCast Device erkannt: Name (Modell) bei x.x.x.x` | Das Gerät hat auf die Yamaha-API geantwortet und kommt in die Liste. |
| `Keine MusicCast Devices gefunden` | Es hat kein Teilnehmer als MusicCast Gerät geantwortet. HTTP-Port (Standard 80) und Erreichbarkeit prüfen. |
| `Multicast-Join fehlgeschlagen … nur direkte Antworten werden empfangen` | Der Server konnte der Multicast-Gruppe nicht beitreten. Die Suche funktioniert meist trotzdem, weil die Geräte direkt antworten. |
| `Kein UDP Socket als Parent verbunden …` | Dem Gateway fehlt der UDP Socket, es kommen keine Events an. Gateway neu anlegen oder einen UDP Socket als Parent verbinden. |

## Ein Device ist offline oder reagiert nicht

| Meldung | Ursache |
|---|---|
| `No active MusicCast Gateway connected` | Das Device hat keinen aktiven Parent. Gateway prüfen. |
| `The connected parent is not a MusicCast Gateway, please reconnect the device` | Das Device hängt an einem anderen Parent (z. B. aus einer älteren Version). Im Device "Änderungen übernehmen" klicken, es verbindet sich dann mit einem Gateway. |
| `No response from device x.x.x.x via gateway` | Das Gerät antwortet nicht auf HTTP. Gerät eingeschaltet? Richtiger HTTP-Port im Gateway? |
| `Device at x.x.x.x has ID …, expected …` | Unter der IP antwortet ein anderes Gerät (z. B. nach einer IP-Änderung). IP am Device korrigieren. |
| `Device rejected … (response_code N)` | Das Gerät hat den Befehl abgelehnt, z. B. Wert außerhalb des Bereichs oder Funktion in dieser Quelle nicht verfügbar. |

Mit **Update Device IP** am Device lässt sich die Erreichbarkeit jederzeit neu prüfen,
mit **Refresh Status** der aktuelle Zustand vom Gerät lesen.

## Variablen werden nicht live aktualisiert

Die Statusänderungen kommen per UDP. Prüfen:

1. Gibt es die Instanz **MusicCast UDP Notifications** und ist sie geöffnet (Status aktiv)?
2. Steht der **UDP Notification Port** im Gateway (Standard 41100) und am Socket als Bind-Port auf demselben Wert?
3. Ist die **Bind-IP** des Sockets die IP-Adresse, unter der der Symcon-Server für die Geräte erreichbar ist? Wird im Gateway das falsche Interface gewählt, empfängt der Socket nichts.
4. Blockiert eine Firewall UDP 41100 zum Symcon-Server?
5. Das Gateway meldet sich bei jedem Request für ca. 10 Minuten für Events an. Das Device erneuert das alle 9 Minuten. Nach einem Neustart des Geräts oder einer IP-Änderung hilft **Update Device IP**.

## Weitere Fehlermeldungen

| Meldung | Ursache und Lösung |
|---|---|
| `Daten sind mit übergeordnetem Objekt nicht kompatibel` | Der Parent passt nicht zum Modul. Module neu laden (Module Control), danach beim Device "Änderungen übernehmen". |
| `Aktueller Wert 0 ist nicht verfügbar` (Netzwerk-Interface) | Das gespeicherte Interface gibt es nicht mehr. Im Gateway ein Interface neu wählen. |
| `Assoziation kann für Boolean-Profil nicht gelöscht werden` | Ältere Modulversion. Aktuelle Version verwenden. |
| `Property '…' is not configured` am Device | DeviceID, Host oder Name fehlen. Device am besten über den Configurator anlegen. |

## Nützlich beim Debuggen

Alle Netzwerk-Interfaces anzeigen, so wie das Gateway sie sieht, in einem Symcon-Skript:

```php
print_r(Sys_GetNetworkInfo());
```

Die Yamaha-API lässt sich direkt prüfen, z. B. im Browser:

```
http://<IP-des-Geräts>/YamahaExtendedControl/v1/system/getDeviceInfo
```

Die Antwort muss `"response_code":0` enthalten.
