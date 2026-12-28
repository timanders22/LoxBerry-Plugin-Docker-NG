# LoxBerry-Plugin: Docker NG

Richtet **Docker** und **Portainer** auf dem LoxBerry ein und meldet den
Containerzustand an Loxone.

> **Fassung 1.3.38 — auf einem LoxBerry mit Debian trixie gebaut, läuft ab PHP 7.4.**
> Nicht geprüft ist das Verhalten auf älteren LoxBerry-Ständen; deshalb
> `LB_MINIMUM=3.0.0`.

## Neu in 1.3.38

- **Knapper Speicherplatz wird nur noch einmal gemeldet:** Bisher ging bei jeder neuen Messung mit einer anderen Zahl eine weitere Meldung hinaus, bis zu vier je Stunde. Jetzt kommt eine Meldung, wenn die Schwelle unterschritten ist, und eine Entwarnung, wenn 10 % mehr als die Schwelle frei sind.
- **Ruhe nach dem Hochfahren:** Direkt nach einem Neustart des LoxBerry meldete das Plugin „Docker läuft nicht“ oder „Container laufen nicht“, obwohl beide noch starteten. In den ersten fünf Minuten nach dem Hochfahren, und nachdem Docker nach mindestens drei Minuten Ausfall wieder antwortet, meldet es jetzt nur fehlende Container und knappen Platz. Eine Störung, die schon vor dem Neustart gemeldet war, wird danach nicht noch einmal gemeldet.
- **Ein einzelner Neustart ist keine Neustartschleife:** Bisher genügte ein einziger selbsttätiger Neustart eines Containers in der letzten Minute. Jetzt zählt nur noch die eingestellte Zahl von Neustarts je Stunde, auch für den Wert `status/schleife` an Loxone. Neustarts während des Hochfahrens zählen nicht mit.
- **Nur überwachte Container werden gemeldet:** Ist eine Wachliste eingestellt, meldete das Plugin trotzdem auch andere Container, die ihren Healthcheck nicht bestanden oder ständig neu starteten. War ein solcher Container vor der Aktualisierung auf diese Fassung gemeldet, kommt dafür keine Entwarnung. Die Werte an Loxone zählen weiterhin alle Container.
- **Eine verpasste Antwort von Docker ist noch keine Störung:** Gemeldet wird erst, wenn Docker drei Minuten lang nicht antwortet. Das ist dieselbe Regel wie im Healthcheck.
- **Mehrere Störungen zugleich:** Bisher meldete das Plugin nur die schwerste. Fehlte ein überwachter Container dauerhaft, blieben ein knapper Speicherplatz oder der Ausfall eines zweiten Containers stumm. Jetzt wird jede Störung einmal gemeldet. Fällt Docker aus, während schon ein Container gemeldet ist, wird der Container danach nicht noch einmal gemeldet. Die Entwarnung kommt, wenn alles behoben ist.
- **Portainer neu anlegen und aktualisieren ohne Fehlalarm:** Solange das Plugin seinen Portainer selbst anhält und ersetzt, meldet es ihn nicht als fehlend oder ausgefallen.
- **Störungen an Containern gelten erst nach zwei Durchläufen:** Ein Container, der gerade von Hand neu gestartet wird, löst keine Meldung mehr aus. Kommt zu einer gemeldeten Störung vorübergehend eine zweite hinzu, wird die erste danach nicht wiederholt. Wer die Überwachung eines gemeldeten Containers oder des Speicherplatzes ausschaltet, bekommt dafür keine Entwarnung.
- **Ansagen und SignalBot:** Die Entwarnung kommt nur auf dem Weg, auf dem auch die Störung gemeldet wurde. Bisher kam sie auch dann, wenn der Haken für die Störung nicht gesetzt war. Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung nach, sobald er wieder da ist, auch die Entwarnung. Bisher ging sie verloren.
- **Behoben – Speicherkarte voll:** Ist auf der Speicherkarte kein Platz mehr, meldet das Plugin Störungen und den knappen Speicherplatz jetzt trotzdem, und zwar einmal. Bisher blieb es dann ganz stumm. Der Healthcheck meldet dabei weiterhin einen Fehler, weil der Stand nicht mehr gespeichert wird.
- **Stromausfall, während eine Meldung hinausgeht:** Danach kommt sie auf keinem Weg doppelt, und auf den übrigen Wegen fehlt sie nicht. Dasselbe gilt für „wieder in Ordnung“.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.
- **LoxBerry-Benachrichtigung geht nicht mehr verloren:** Nimmt der Webserver des LoxBerry sie gerade nicht an, etwa kurz nach einem Stromausfall, versucht es das Plugin später erneut. Sie zählt im LoxBerry jetzt als Meldung dieses Plugins; bisher zählte sie als Meldung des Systems. Danach richtet sich, ob der LoxBerry dazu eine E-Mail schickt.

## Neu in 1.3.37

- **Healthcheck in allen Plugins gleich:** Der Healthcheck läuft jetzt über ein gemeinsames Modul. Die Meldungen gibt es in Deutsch und Englisch, ein Fehler nennt den Namen des Plugins, und bricht die Selbstprüfung ab, steht das da statt eines Fragezeichens. Neu geprüft werden das MQTT-Gateway und die Haken im Gateway V2 (als Hinweis). Fehlt ein überwachter Container oder ist er nicht in Ordnung, ist das eine Warnung mit seinem Namen; ein Fehler ist es nur, wenn der Minutentakt steht oder Docker nicht antwortet.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 1.3.36

- **Neuer Reiter „Schaubild“:** Er zeigt jeden Container mit Zustand, Laufzeit und Neustartzähler, die Neustarts der laufenden Stunde und den Speicherplatz. Die Grenzen für Neustartschleife und Speicherplatz lassen sich dort einstellen. Ein Container lässt sich dort nach einer Rückfrage neu starten; das ist ab Werk gesperrt. Der Probelauf zeigt, was geschähe, und darunter stehen die letzten 20 Befehle. Der Minutentakt legt dafür den Stand je Container in seiner Zustandsdatei ab.
- Reiter *Test*: Eine neue Zeile prüft, ob das Entfernungsskript des Plugins noch da ist. LoxBerry löscht es mit, wenn ein Plugin mit dem Namen `docker` entfernt wird; dann hilft es, Docker NG in derselben Fassung noch einmal zu installieren.
- **Berichtigt – ungültige Angaben zur Sprachausgabe:** Steht in der Konfigurationsdatei ein ungültiger Wert (etwa der Port 0 nach einer Bearbeitung von Hand), gilt die Ansage als ausgeschaltet. Bisher arbeitete das Plugin mit dem ungültigen Wert weiter. Der gelbe Kasten über den Reitern nennt das Feld und den Stand, der wirklich gilt.
- **Berichtigt – Entfernen eines anderen Plugins:** LoxBerry ruft beim Entfernen eines Plugins auch die Entfernungsskripte der Plugins auf, deren Name gleich beginnt. Dieses Plugin prüft jetzt, ob es selbst gemeint ist, und tut sonst nichts.
- Die Gründe, aus denen ein Neustart abgelehnt wird, stehen in der englischen Oberfläche jetzt auf Englisch.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 1.3.35

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.

## Neu in 1.3.33

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` (in diesem Plugin lässt das Muster ohnehin keinen Schrägstrich zu, ein solches Präfix ist also schon bisher nicht einzugeben).
- **Gespeicherte Einstellungen, die beim Laden nicht gelten (Entscheidung des Hausherrn 23./24.11.2026, Regeln/05 „Lade-Beanstandungen“):** Trägt die Datei `dockerng.json` einen ungültigen Wert (von Hand bearbeitet oder aus einer alten Fassung), arbeitet das Plugin weiter mit einem Wert in seinen Grenzen, sagt es aber jetzt: ein gelber Kasten über den Reitern nennt jedes Feld mit gespeichertem und verwendetem Wert, der Reiter *Test* zeigt die Zeile „Gelten die gespeicherten Einstellungen beim Laden so, wie sie gespeichert sind?“ rot, und das Protokoll nennt die Namen einmal je Änderung. Bis 1.3.32 geschah das still – ein ungültiges Präfix wurde `dockerng`, ein Port oder eine Grenze außerhalb ihres Bereichs wurde geklemmt, ungültige Namen fielen aus der Wach- und Neustartliste –, und jedes Speichern schrieb die bereinigten Werte in die Datei. Jetzt bleibt die Datei, wie sie ist: Speichern behält bei einem genannten Feld, das Sie nicht ändern, den gespeicherten Wert; die angezeigten Werte übernimmt nur der Knopf „Angezeigte Werte übernehmen“ mit gesetztem Haken. Token erscheinen in keiner Meldung mit ihrem Wert, das Protokoll nennt keinen Wert. Gemeinsames Sicherungsmodul 1.3.0.
- **Statusmeldungen an SignalBot (Entscheidung des Hausherrn 24.11.2026), ab Werk aus:** Im Reiter Einstellungen unter der Ansage gibt es den Block „Meldungen an SignalBot“. Eingeschaltet geht beim Wechsel des Befundes dieselbe Nachricht wie bei der Ansage unter `haus/meldung/dockerng` an das Plugin SignalBot (gemeinsames Modul `meldung.php`): Docker nicht erreichbar, Container gestört (fehlt, ungesund, ausgefallen, Neustartschleife, Speichermangel), Platz knapp und „wieder in Ordnung“ – je Anlass abwählbar, unabhängig von der Ansage. Dieselbe Meldung höchstens einmal in der eingestellten Sperrzeit (ab Werk 60 Minuten), insgesamt höchstens 10 je Stunde. Nötig ist SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“; der Knopf „Testmeldung senden“ prüft den Weg.

## Neu in 1.3.32

- Gemeinsames Sprachmodul auf 1.5.0 nachgezogen (Einheitlichkeit aller Linien, Entscheidung des Hausherrn 22.11.2026: Nachtruhe an Nicht-Schultagen). Die Linie trägt die Abschrift, spricht aber nicht nach den Regeln des Moduls. An ihrem Verhalten ändert sich deshalb nichts.

## Neu in 1.3.31

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 1.3.30

- **Geändert – gemeinsame Abfrage der Upgrade-Marke:** Der Minutentakt ruht während einer Aktualisierung jetzt mit dem gemeinsamen Block statt mit der eigenen Abfrage. Bisher wich die Abfrage auf die Änderungszeit der Datei aus, wenn der Inhalt keine Zahl war; das entfällt, `preupgrade.sh` schreibt die Unixzeit. Die Umgebungsvariable `DK_MARKE_ALT` setzt der Takt nicht mehr; die Meldung einer alten Marke rechnet die Bibliothek weiter selbst. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 1.3.29

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe im Reiter *Einstellungen* arbeiten jetzt mit demselben Sicherungsmodul (1.2.11) wie die übrigen Plugins dieser Reihe. Für den Anwender ändert sich:
  - Die Sicherungsdatei trägt im Kopf das Kennzeichen `LoxBerry-Plugin-Docker-NG` (`_plugin`) und die Fassung (`_fassung`). Sicherungen von 1.3.9 bis 1.3.28 tragen das frühere Kennzeichen `Docker NG`; sie werden weiter angenommen. Eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen werden als Ganzes abgewiesen; es ändert sich dann nichts. Sicherungen von 1.3.2 bis 1.3.8 waren die rohe Konfiguration ohne jeden Kopf; sie lassen sich von einer fremden Datei nicht sicher unterscheiden und werden seit dieser Fassung abgewiesen (bis 1.3.28 wurden sie angenommen).
  - **Der Einrichtungstoken von Portainer ist jetzt in der Sicherung** (`setup_token`), sofern bei der Installation einer vorgegeben wurde. Beim Zurückspielen wird er samt Zweitschrift neben dem Konfigordner geschrieben, aber nur, wenn auf dem LoxBerry noch keiner liegt; liegt schon einer (etwa der, den die Installation auf einem neuen Gerät für dessen Portainer-Container festgelegt hat), bleibt er, und die Meldung sagt es. Eine Sicherung ohne ihn, eine aus einer früheren Fassung oder eine mit leerem Wert lässt den geltenden stehen; die Meldung sagt das. Ein Wert, der nicht die Form eines Tokens hat, weist die Datei ab. Die Datei trägt damit zwei Geheimnisse – wie ein Passwort behandeln.
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei und im Block der Sprachausgabe. Die übrigen Einstellungen werden zurückgespielt. Bis 1.3.28 wies ein unbekannter Name die ganze Datei ab. Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weg und werden ebenfalls mit Namen genannt.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige bleibt, und die Meldung nennt den Namen. Bisher galt das nur für das Aktionstoken.
  - Einstellungen, die erst nach 1.3.9 dazukamen (Sprachausgabe und ihre Anlässe seit 1.3.12, HTTP-Endpunkt und Befehle über MQTT seit 1.3.19), behalten ihren geltenden Wert, wenn sie in einer älteren Sicherung fehlen; die Meldung nennt sie wie bisher. **Fehlt dagegen eine Einstellung, die jede Sicherung seit 1.3.9 trägt** (etwa die Ports oder das Aktionstoken), wird die Datei abgewiesen und es ändert sich nichts.
  - Steuerfreigabe und Neustartliste kommen weiter nie aus einer Sicherung. Seit dieser Fassung stehen sie auch nicht mehr darin; trägt eine ältere Sicherung sie, sagt die Meldung, dass sie nicht übernommen wurden. Die frühere Einstellung `portainer_name` wird still übergangen.
  - Eine halb gültige Datei ändert weiterhin nichts, und alle Beanstandungen werden genannt. Eine Beanstandung nennt den Namen und den Grund, nicht mehr den Wert aus der Datei.
- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul und sind in allen Plugins dieser Reihe gleich.
- **Meldung nach dem Zurückspielen:** Sie sagt jetzt zusätzlich, dass der Minutentakt die zurückgespielten Einstellungen bei seinem nächsten Lauf liest, und ob der Einrichtungstoken übernommen wurde. Die Zweitschriften neben dem Konfigordner (Einstellungen und Einrichtungstoken) werden danach nachgemessen; weicht eine ab, sagt die Meldung es.
- **Einmalmeldung am Ort der Hausregel:** Die Meldung nach einem Knopfdruck liegt jetzt unter `data/plugins/dockerng/einmalmeldung.json`, nicht mehr unter `meldung.json`.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt, mit Sicherungen aller Vorfassungen im Arbeitsordner (1.3.2 bis 1.3.28: 20 mit Kopf angenommen, 7 ohne Kopf abgewiesen); am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 1.3.28

Pflegefassung aus der Nachtprüfung vom 12.11.2026. Takt, Endpunkt, MQTT-Themen und Neustart aus Loxone bleiben, wie sie sind.

- **Fehler behoben: Die Konfiguration wurde nicht ganz vervollständigt.** Fehlten in einer bestehenden `dockerng.json` nur die Schlüssel `endpunkt_ein` oder `mqtt_aktiv`, schrieb der Minutentakt nichts; fehlten weitere, nannte die Protokollzeile die beiden nicht. Jetzt stehen sie danach in der Datei, mit dem Wert, mit dem das Plugin schon bisher gearbeitet hat (`endpunkt_ein` 1, `mqtt_aktiv` 0 bei einer Bestandsdatei). Am Verhalten ändert sich nichts.
- **Zurückspielen einer Sicherung sagt, was mit der Befehlsbrücke geschah.** Bisher wurde die Brücke nach dem Zurückspielen gestartet oder angehalten, die Seite meldete aber nur „übernommen“. Jetzt steht dort dieselbe Meldung wie beim Speichern im Reiter *MQTT* – auch, wenn sich die Brücke nicht starten oder anhalten ließ.
- **Deinstallation:** Der Rest eines abgebrochenen Schreibvorgangs der Zweitschrift (`config/plugins/dockerng.backup.json.tmp.<Nummer>`) trägt dasselbe Merkwort wie die Zweitschrift. Er wird jetzt wie sie überschrieben und entfernt; bisher blieb er liegen.

## Neu in 1.3.27

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 1.3.26

- **Fehler behoben: Neustartschleifen wurden nur über den Zähler erkannt.** Das Plugin liest die Startzeit jedes Containers aus `docker inspect`. Docker schreibt sie meist mit neun Nachkommastellen (`2026-11-07T21:46:20.707384631Z`), und PHP 7.4 – die Fassung von LoxBerry 3.0 bis 4.0 – kann das nicht lesen (PHP 8.4 schon). Am Gerät gemessen am 10.11.2026. Das zweite Merkmal einer Neustartschleife – „läuft seit weniger als einer Minute und ist schon einmal neu gestartet“ – griff deshalb fast nie. Gemeldet wurde eine Schleife nur, wenn innerhalb einer Stunde so viele Neustarts zusammenkamen wie unter „Neustarts je Stunde, ab denen eine Schleife gemeldet wird“ eingestellt.

## Neu in 1.3.25

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 1.3.24

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.

## Neu in 1.3.23

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 1.3.22

* **Dieses Plugin sagt weiter wie bisher an:** Es nimmt die Regeln und die neuen Ziele Dashboard-Tafel und Apple HomePod nicht. Nur die gemeinsame Sprachausgabe ist neu.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 1.3.21

Pflegefassung. Meldungen im LoxBerry-Benachrichtigungszentrum gingen aus dem regelmäßigen Lauf verloren, das ist behoben. Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist.
Gemeinsame Sprachausgabe 1.3.2; an den Ansagen dieser Linie ändert sich nichts.


## Neu in 1.3.20

Pflegefassung der Nachtwelle (29.10.2026), ohne Änderung an Takt, MQTT-Werten und Neustart aus Loxone; neu sind der
Selbsttest für Gateway V2 und mehrere Lautsprecher gleichzeitig für die Ansagen:

* **Befehlsbrücke 1.0.2** (gemeinsame Stammfassung). Hier ändert sich nichts Sichtbares: Docker NG bietet keine
  Vorlage der MQTT-Befehle an (die neue Fassung bringt dort Windows-Zeilenenden), der Befehl
  `dockerng/befehl/neustart` läuft unverändert.
* **Gemeinsame Sprachausgabe 1.2.1** (bisher 1.1.4). Sichtbar neu sind außerdem der Hinweis unter dem Feld „Sprache“
  und die Bezeichnung „Amazon Echo (Alexa-NG)“ in der Auswahl.
* **Mehrere Lautsprecher gleichzeitig (Sprachmodul 1.2.1):** Unter der Ausgabeart (jetzt „Ziel 1“) nimmt die Tabelle
  *Weitere Ausgabeziele (gleichzeitig)* bis zu fünf weitere Ziele auf – etwa Google-Lautsprecher (Chromecast 4 Lox NG)
  in einem Raum und Amazon Echo (Alexa-NG) in einem anderen neben dem Loxone Music Server. Die Ansage geht an alle
  eingeschalteten Ziele zugleich (eine Ansage dauert so lange wie das langsamste Ziel, höchstens 10 s, mit Sonos 30 s);
  scheitert eines, sprechen die anderen. Protokoll und Reiter Test nennen jedes Ziel, im Reiter Test gibt es je Ziel
  eine Testansage. Die bestehende Einstellung ist unverändert Ziel 1; ohne weitere Ziele verhält sich alles wie in
  1.3.19. Antwort an Loxone, MQTT-Themen und Brückenbefehl `ansage` bleiben, wie sie sind.
* **Vor einem Zurückgehen** auf 1.3.19 oder älter die weiteren Ziele entfernen: ältere Fassungen kennen die Liste nicht
  und fielen beim Laden auf die Werkseinstellung der Sprachausgabe zurück.
* **Reiter Test:** *Testansage* spricht wie bisher an alle Ziele; die Knöpfe *Testansage an Ziel n* daneben sprechen
  den Testsatz nur an diesem Ziel.
* **Reiter Test, Zeile „MQTT-Gateway V2: Datenpunkte angehakt?“**: Läuft das Gateway in Fassung 2, sieht das Plugin in
  `config/system/subscriptions.json` nach, ob alle Datenpunkte der V2-Hakenliste (Reiter MQTT) angehakt sind und
  `status/ok` und `status/befehle` „Noncached“ tragen; was fehlt, steht mit Namen da. Unter Fassung 1 trifft die Zeile
  nicht zu. `status/befehle` steht dafür jetzt mit „Noncached“ in der Hakenliste: es kommt jede Minute mit gleichem
  Wert, und Gateway V2 schickte es nach einem Neustart des Miniservers sonst nicht neu.

## Neu in 1.3.19

Gruppe 21 (Entscheidungen 1–4 des Hausherrn vom 25.10.2026, Entwurf mit den Empfehlungen E-E1 bis E-E20).

* **Werte über das MQTT-Gateway in Virtuelle Eingänge.** Der Reiter *Einbindung in Loxone* nennt je Wert den Namen,
  den das Gateway vergibt (Vorsatz + Thema, `/`, `%` und Leerzeichen werden zu `_`), mit Kopierknopf, Bauform,
  Fehlwert und Nummer im Musterprojekt; die Containerzeilen folgen der Wachliste. Der Reiter *MQTT* zeigt den
  Gateway-Namen je Thema und unter Gateway V2 die Hakenliste (Noncached nur `status/ok`). Neue Anlagen senden ab
  Werk über MQTT; eine aktualisierte Anlage behält ihre Einstellung (ohne Schlüssel – Stand vor 1.3.0 – bleibt MQTT
  aus), das Installationsprotokoll sagt es.
* **-1 statt stehender Werte:** Antwortet Docker nicht, melden die Zähl-, Portainer- und Containerthemen `-1` (keine
  Aussage; `stand` „-“) statt des letzten Werts; `platte/*` ohne frischen Messwert `-1`. Verschwundene Container werden
  im Broker abgeräumt – in einer kurzen Sitzung mit Rücklesen (ohne Brokerzugang dreimal über den UDP-Eingang) – und
  bekommen danach einmal `-1`. Das MQTT-Gedächtnis und die Vormerkung liegen neben dem Datenordner und überstehen
  ein Update; MQTT aus vergisst nichts mehr; die Deinstallation räumt auch Wachliste und aktuelle Container ab.
* **Neu `container/<Name>/oom`** (1 = zuletzt vom System wegen Speichermangel beendet), dazu ein Zusatz in der
  Containertabelle, der Befund „OOM:<Namen>“ (auch als Ansage) und im alten HTTP-Weg `O_<Name>` hinten.
* **Container-Neustart aus Loxone** über die gemeinsame Befehlsbrücke 1.0.1: ein Thema `dockerng/befehl/neustart`
  mit dem Containernamen; zwei Haken im Reiter *MQTT* (ab Werk aus), Spalte *Neustart aus Loxone* in der
  Containertabelle (ab Werk leer, nur ausdrückliche Wachliste); nie der eigene Portainer, nie ein Container mit
  Brokerport oder UDP-Eingang des Gateways, nie ein Broker-Abbild; 10 Minuten Sperre je Container; synchron mit
  echter Quittung. Je Zeile ein oranger Knopf *Neu starten* mit Rückfrage. Steuerfreigabe und Neustartliste kommen
  nie aus einer Sicherung; Sicherungen aus 1.3.18 bleiben zurückspielbar.
* **HTTP-Endpunkt hinter einem Haken** (Reiter Einbindung, „Bestehende Anlagen“): nach einem Update an, bei einer
  Neuinstallation aus; aus antwortet er 403 `ERR=ENDPUNKT_AUS`. Der Reiter Test zeigt die Endpunkt-Knöpfe nur bei an.
* **Plugin-Spalte als Link** auf die Seite des Plugins, wenn es eine Oberfläche hat.
* **Sprachausgabe 1.1.4** mit Sonos4Lox und SonoX (SonoX schickt Ansagetexte an Google).
* **Korrekturen:** erster Takt mit Docker am Ende der Erstinstallation (D1); Wurzelprüfung der Hakenskripte in
  Hausform, Abbruch ohne Löschen (D2/D15); Zurückspielen über Nebendatei (D4); `.gitattributes` `* -text` (D6);
  strenge Wurzel und Archivschutz in der Bibliothek (D9); frische Abfrage der Details (D13); Protokoll mit Sperre
  (D14); Hilfelink auf die Wiki-Seite (D16); eine liegengebliebene Upgrade-Marke hält den Takt nur noch eine Stunde
  an, Reiter Test und Befund nennen sie (D19); Kongruenzprobe in beiden Richtungen (D20); `vorgang.err` gekappt und
  angezeigt (D21); Prüfzeile der Ansage nur im angeforderten Reiter Test (D22); eine Legende je Reiter.
* **Bild** der Seite „Docker NG“ im Reiter Einbindung neu (Musterprojekt mit den MQTT-Eingängen, Taste und Befehl).
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät und nicht in Loxone Config angesehen.

## Neu in 1.3.18

* **Einbindung in Loxone:** Eingang En der Analogwertvalidierung (#7 „Docker oder LoxBerry schweigt“) nicht
  negieren (Hinweis zu #7 und neues Bild). Config legt den Eingang negiert an; die Konstante 1 (#11) kam
  dann als 0 an, und ohne diese Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut hat:
  im Eigenschaftsfenster der Analogwertvalidierung unter Parameter den Haken bei „En“ entfernen. Der Hinweis
  zu #7 sagte bisher, unbeschaltet zeige En Aus; richtig ist: mit dem Haken steht ein unbeschaltetes En auf EIN.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät und nicht in Loxone Config angesehen.

## Neu in 1.3.17

* **Textberichtigungen der Einbindungstabelle** (Reiter Einbindung in Loxone, Schritt 4), wortgleich mit
  der Baustein-Liste des Musterprojekts: #1, #3 und #6 tragen wie die übrigen Eingänge den Vorlagentitel
  „Docker NG“ im Typ und nennen ihre Bedeutung (ausgefallene Container, fehlende überwachte Container,
  Herzschlag) statt „aus der Vorlage“; #10 nennt den Meldetext statt „Betreff frei wählbar“. Keine
  Leitung ändert sich, Bild und Importdatei bleiben.
* **README:** Die Beispielantwort unter „Der Endpunkt für Loxone“ endet wieder mit `TAKTALTER` (seit
  1.3.9 hinten an der Statuszeile, fehlte hier).
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät und nicht in Loxone Config angesehen.

## Neu in 1.3.16

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) mit einem Bild und
Schritt-für-Schritt-Anleitung.

* **Reiter Einbindung in Loxone, Schritt 4:** Baustein-Liste mit 37 statt 11 Zeilen – alle Werte der
  Importdatei außer `DOCKERNG_OK` auf der Seite, drei neue Meldungen („Docker Container krank“,
  „Docker Speicher knapp“ unter 512 MB, „Docker Container portainer steht“ als Beispiel für einen einzeln
  überwachten Container) und drei Status-Bausteine („Docker Container“, „Docker LoxBerry“, „Container
  portainer“). Dazu ein Kasten „So übernehmen Sie diese Seite“, Hinweise und das neue Bild der Seite
  „Docker NG“. Die bisherigen elf Zeilen bleiben mit Nummern, Namen und Leitungen. Steht portainer nicht
  auf der Wachliste, nennen die Beispielzeilen den ersten Container der Wachliste.
* **Importdatei:** `DOCKERNG_PLATZFREI` lässt jetzt bis 99999999 MB zu (bisher 999999 – ab knapp 1 TB
  freiem Platz kam in Loxone 0 an, und „Docker Speicher knapp“ meldete fälschlich). Wer schon importiert
  hat, hebt in Loxone Config am Befehl `DOCKERNG_PLATZFREI` den Höchstwert (Max) von Hand auf 99999999
  an – nicht neu importieren, zweimal importiert heißt doppelte Bausteine. Die Befehle
  `DOCKERNG_C_<Name>`/`DOCKERNG_H_<Name>` je Container der Wachliste standen schon darin; wer den
  Beispielcontainer nachrüstet, legt einen fehlenden Befehl von Hand am Eingang „Docker NG“ an.
* **Textberichtigungen:** Ein einzeln überwachter Container bekommt eine eigene Meldung, statt über ein
  weiteres ODER zwischen #8 und #9 eingeschleift zu werden; der Hinweis zu #5/#8 sagt jetzt, dass ein ODER
  das Verschlucken weiterer Meldungen nicht verhindert. Die Eingänge #1, #3 und #6 heißen „aus der
  Vorlage“ statt „aus Schritt 1 bzw. 3“, #7 steht ohne den Zusatz „(Projektdatei: …)“, die
  Eingangszellen in der Form „Eingang = #8“. Ein Code-Kommentar im Endpunkt nennt die
  Analogwertvalidierung statt der Änderungsüberwachung.
* Bausteinnamen stehen auch auf der englischen Seite deutsch, wie im Musterprojekt.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät und nicht in Loxone Config angesehen.

## Neu in 1.3.15

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei; die Konstante an der Ausfallerkennung steht als eigene Zeile in der
Baustein-Liste.

* Unter der Baustein-Liste steht das Bild der Seite „Docker NG“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* **Baustein-Liste:** neu #11 „Konstante 1“ (Konstante, Wert 1). #7 nennt sie jetzt als
  `V = #6, En = #11` statt „En = Konstante 1“ – die Analogwertvalidierung prüft nur mit
  Konstante 1 an En. Gleiche Bausteine wie bisher, die Konstante war schon nötig; nur steht sie
  jetzt in der Liste.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.3.14

Baustein-Liste in der Schreibweise des Leitungswerkzeugs, Ausfallerkennung mit dem richtigen Baustein,
gemeinsame Sprachausgabe 1.1.2.

* **Ausfallerkennung (#7): Analogwertvalidierung statt „Änderungsüberwachung“.** Parameter Tmc 300 s,
  Min 0, Max 999; `DOCKERNG_ZAEHLER` an V, an En eine Konstante 1; der Ausgang error geht an das ODER #8.
  Der Reiter Einbindung in Loxone erklärt die Anschlüsse. Wer #7 schon gebaut hat, tauscht den Baustein
  aus.
* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Anschlüsse in fester Form: `I1 = #2, I2 = #4`, `V = #6, En = Konstante 1`,
  `I1 = #5, I2 = Ausgang error von #7`. Sonst gleiche Bausteine, gleiche Verbindungen.
* **Sprachausgabe 1.1.2:** gemeinsames Modul und Abschnitt [ANSAGE] mit 157 Sätzen. Den Satz zu einem
  unbekannten Eintrag im Block der Sprachausgabe bringt jetzt das Modul mit; die eigene Umlenkung ist
  gestrichen (gleicher Wortlaut). Dazu aus dem Modul: Zeichenzahl bei kaputtem UTF-8 in Zeichen, die
  Meldung „Port abgewiesen“ nennt das Feld nicht mehr doppelt.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät und nicht in Loxone Config angesehen.

## Neu in 1.3.13

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Statusübersicht über den Reitern:** Docker vorhanden, Minutentakt, Container gesamt, laufen, gestoppt,
  Störung, ungesund (pausiert, fehlen, Neustartschleife nur, wenn es sie gibt), Portainer, freier Platz,
  Gesamtbefund und Docker-Fassung – aus den Werten, die die Seite schon liest, ohne eigene Abfrage. Sie
  ersetzt den Abschnitt „Zustand“ mit den Kacheln, der bisher oben im Reiter Einstellungen stand.
* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.3.12

Ansage bei Störung über die gemeinsame Sprachausgabe (ab Werk aus).

* **Wann:** Wechselt der Befund, sagt Docker NG das an – dieselbe Stelle im Minutentakt, an der die
  LoxBerry-Meldung ausgelöst wird. Vier Anlässe, je abwählbar: Docker nicht erreichbar, Container
  gestört (fehlt, ausgefallen, Neustartschleife, Healthcheck), Speicher knapp, wieder in Ordnung.
  Höchstens einmal je Befund in 30 Minuten, nie Werte im Takt.
* **Ausgabe:** Loxone Music Server, MusicServer4Home, eigene Adressvorlage, Alexa-NG oder
  Google-Lautsprecher über Chromecast 4 Lox NG. Adresse und Vorlage müssen im Heimnetz liegen; die
  Sprechtoken stehen in keiner Sicherung, keiner Seite und keinem Protokoll.
* **Nebeneinander:** LoxBerry-Meldung, MQTT und Endpunkt laufen unverändert weiter. In Loxone ist
  dafür nichts anzulegen.
* Einstellungen im Reiter Einstellungen, Testansage und Prüfzeile im Reiter Test.

## Neu in 1.3.11

Verbesserungen aus dem Durchgang (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidungen 16 und 19).
Gemessen an einer Docker-Attrappe unter PHP 7.4 und 8.5; nicht am Gerät.

* Ein leeres Feld „Neustarts je Stunde“ oder „Warnschwelle Plattenplatz“ wird
  beanstandet; es wird nichts gespeichert, und die Eingaben stehen wieder im
  Formular. Bisher blieb still der alte Wert stehen.
* Die Warnschwelle nimmt 0–1048576 MB an; ein größerer Wert wurde bisher
  gespeichert und still gekürzt.
* Fehlt der HTTPS-Port im abgeschickten Formular, wird beanstandet statt den
  alten Wert zu behalten. Ein Feld, das als Liste statt als Text ankommt, wird
  beanstandet.
* Container der Wachliste, die es nicht (mehr) gibt, stehen als eigene Zeile da
  und bleiben, bis ihr Haken weggenommen wird. Bisher fielen sie beim Speichern
  still heraus.

## Neu in 1.3.10

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen an einer
Docker-Attrappe unter PHP 7.4, 8.3 und 8.5; nicht am Gerät.

* **Knopf „Portainer-Abbild aktualisieren“:** holt das Abbild im Hintergrund
  (höchstens 15 min) und legt den eigenen Container nur bei einer neuen Kennung
  neu an – mit denselben Ports, Volumes, Labels und dem Einrichtungstoken. Nur
  für den Container mit Label, nie von selbst; solange er läuft, sind Neustart
  und Neuanlegen gesperrt.
* **Sicheres Neuanlegen:** Der alte Portainer wird erst angehalten und
  umbenannt; entfernt wird er erst, wenn der neue läuft. Scheitert das Anlegen,
  läuft der alte wieder. Bis 1.3.9 war Portainer nach einem gescheiterten
  Neuanlegen fort.
* **Altbestand ohne Label:** Knopf „Portainer neu anlegen (mit Label)“ mit
  Bestätigungshaken; danach greift der Aktualisieren-Knopf.
* **Spalte „Plugin“ in der Containerübersicht:** zeigt je Container das Plugin
  (Label `de.loxberry.plugin.folder`, gesetzt von MGiSmart, Sprachsteuerung und
  Matter2Lox) und weist auf Container von Plugins hin, die nicht mehr installiert
  sind – ohne Entfernen-Knopf.
* Nach einer Beanstandung stehen die eingetippten Werte markiert wieder im
  Formular; gespeichert wird nichts. „Einstellungen sichern“ warnt, wenn die
  Sicherung beim Zurückspielen abgewiesen würde (`_warnung` mit den Namen).

## Neu in 1.3.9 — Durchgang mit vier Prüfern (30.09.2026)

Gemessen an Attrappen für docker, `ss` und das MQTT-Gateway, unter PHP 7.4 und
8.5; kein echtes Docker, kein Gerät. Befunde mit Datei:Zeile:
`Pruefung-Durchgang-2026-09-29/Docker-NG_BEFUNDE_UND_VERBESSERUNGEN.md`.

**Nach dem Update bitte einmal tun:** die Vorlage für die virtuellen Eingänge
neu erzeugen und importieren (`ZAEHLER` darf −1 sein, die Baustein-Liste im
Reiter *Einbindung in Loxone* ist neu verdrahtet).

**Nur noch der eigene Portainer**

* Bis 1.3.8 erkannte das Plugin „seinen“ Portainer nur am frei einstellbaren
  Namen. Stand dort der Name eines anderen Containers — etwa des Gateways von
  MG iSMART —, startete der Knopf „Portainer neu starten“ diesen neu, und die
  Deinstallation löschte ihn. Jetzt tragen neu angelegte Container das Label
  des Plugins; angefasst wird nur ein Container mit Label oder der Altbestand
  `portainer` aus einem Abbild `portainer/portainer-*`. Das Feld
  „Containername“ entfällt.
* Neben einem eigenen `portainer-ce` legt die Installation keinen zweiten
  Portainer mehr an, und ein angehaltener Portainer bleibt beim Update aus.

**Portainer-Ports**

* HTTP- und HTTPS-Port sind einstellbar (Vorgabe 9000/9443). Ist einer beim
  Anlegen belegt, weicht das Plugin auf den nächsten freien aus und sagt es.
  Bisher endete dann jedes Update mit `<FAIL>`.
* „Portainer neu anlegen“ (mit Haken) übernimmt geänderte Ports; die Daten
  unter `/opt/portainer` bleiben.
* Veröffentlichte Container-Ports stehen in der Übersicht als Links.

**Docker hängt oder antwortet nicht**

* Jeder docker-Aufruf hat eine Zeitgrenze. Hing Docker, stand der Takt bisher
  still, bis jemand den LoxBerry neu startete — und `status/ok` blieb auf 1.
* Antwortet Docker nicht, antwortet der Endpunkt mit 503, statt jeden Container
  als gelöscht (`-1`) zu melden. Über MQTT bleiben die Zustände stehen, nur
  `status/ok` geht auf 0.
* `OK`, `SCHLEIFE`, `PLATZFREI` und `ZAEHLER` haben eine Altersgrenze (180 s);
  `TAKTALTER` steht hinten an der Statuszeile.

**MQTT**

* Container-Zustände und Zählungen gehen zurückbehalten (retained) hinaus;
  Lebenszeichen und `status/ok` bleiben flüchtig. Ein verschwundener Container
  bekommt einmal `-`. Präfixwechsel, Abschalten und Deinstallation räumen die
  Themen ab. Die Abodatei für das Gateway bringt das Plugin selbst mit.
* Nur Änderungen gehen sofort hinaus, der volle Satz alle zehn Minuten: bei
  30 Containern im Mittel etwa 13 statt 104 Datagramme je Minute.

**Oberfläche und Sicherung**

* „Wachliste speichern“ wirkte nie — jetzt schon.
* Beim Zurückspielen wird jeder Wert geprüft; ein Token als Liste öffnete den
  Endpunkt bisher für `token=Array`.
* „Protokoll leeren“ braucht einen Haken.

**Installation**

* `daemon.json` des Anwenders bleibt unangetastet, wenn dort schon
  Protokolleinstellungen stehen oder ein anderer Treiber (`journald`, `syslog`)
  eingestellt ist. Bisher wurden sie überschrieben.
* Eine Neuinstallation spielt keine Einstellungen einer früheren Installation
  mehr ein (neu: `preinstall.sh`); der Einrichtungs-Token von Portainer
  übersteht das Update.

## Neu in 1.3.7 — am Gerät nachgemessen (17.09.2026)

1.3.6 lief seit dem 08.09.2026 am LoxBerry; die Prüfsummen der fünf
Programmdateien stimmten mit dem veröffentlichten Stand überein. Fehlerfrei
waren: der Endpunkt (ohne Merkwort, mit falschem Merkwort, mit unbekannter
Aktion und mit eingeschleustem Befehl abgewiesen — 403 bzw. 400 —, mit
richtigem Merkwort 200 für alle vier Aktionen), die Selbstprüfung, der
Healthcheck (Status 5), der Minutentakt von Hand (Rückgabewert 0) und alle
fünf Reiter unter PHP 7.4 ohne eine Warnung. Vier Befunde:

### Die Konfiguration wurde nie vervollständigt

In `dockerng.json` standen drei von zehn Einstellungen — der Stand von vor
1.3.0. Die sieben späteren wurden bei jedem Aufruf im Speicher mit ihrer
Vorgabe ergänzt, aber nie aufgeschrieben. Das wirkt gleich und ist doch eine
Annahme statt einer Auskunft: die Datei sagt nicht, womit das Plugin arbeitet,
und eine spätere Änderung einer Vorgabe hätte jede solche Anlage still
mitgeändert. Der Minutentakt trägt fehlende Einstellungen jetzt **einmal** mit
ihrer Vorgabe in die Datei ein und schreibt dazu eine Zeile ins Protokoll —
nur, wenn die Datei ein Merkwort trägt. Eine fehlende oder beschädigte
Konfiguration legt er nicht an und überdeckt sie nicht; dafür ist die
Selbstheilung da. Vorhandene Werte bleiben, wie sie in der Datei stehen, auch
Einstellungen, die das Plugin nicht kennt.

### Fehler des Minutentakts gingen verloren

`dockerng_takt.php` schreibt einen Abbruch ausdrücklich auf die
Fehlerausgabe, und der Kommentar dazu versprach, der Cron fange sie auf. Das
tut er nicht: LoxBerry ruft jede Cron-Datei mit `> /dev/null 2>&1` auf
(`/etc/cron.d/lbdefaults`, am Gerät gelesen). Die Fehlerausgabe geht jetzt
nach `log/plugins/dockerng/cron.err`, auf 256 kB gekappt, und der Reiter
*Logdateien* zeigt die letzten Zeilen, sobald etwas darin steht.

### Der Reiter „Logdateien" stand wieder leer

Das Gerät startete am 10.09.2026 um 00:19. Der Protokollordner wurde zuletzt
um 01:13:07 verändert — Minute 13 ist die stündliche Protokollwartung von
LoxBerry (`log_maint.pl`) —, seither ist er leer. Die Wartung behält nur die
jüngsten Protokolldateien; ein Protokoll, das nur bei einem Wechsel schreibt,
verliert dabei. Ob die Zeile je Systemstart aus 1.3.5 um 00:20 geschrieben
wurde, lässt sich deshalb nicht mehr belegen. Das Plugin kann das nicht
verhindern, ohne die Protokolle anderer Plugins zu verdrängen. Der Reiter sagt
jetzt, warum er leer ist, und nennt den letzten Durchlauf und den Herzschlag
aus der Zustandsdatei — die liegt unter `data/` und wird nicht gekürzt.

### Ein widerlegter Satz stand noch in der Oberfläche

Die Hilfe zur Neustartgrenze sagte „Nicht nachgemessen: ob ein Neustart von
Hand diesen Zähler mit erhöht". Nachgemessen ist das seit dem 06.09.2026 —
nein (Tabelle *Am Gerät gemessen*). Die README sagte es dort schon, die
Oberfläche und der Abschnitt zu 1.3.0 nicht. Berichtigt in beiden Sprachen.

## Neu in 1.3.6 — eine unvollständige Sicherung wird abgewiesen

Bis 1.3.5 lief eine Sicherungsdatei, der Einstellungen fehlten, ohne
Beanstandung durch: die fehlenden Werte fielen still auf die Werkseinstellung
zurück, und die Seite meldete „1 Wert übernommen". Seit 1.3.6 nennt die
Beanstandung die fehlenden Einstellungen, und es wird nichts geändert. Die
eigene Sicherung ist davon nicht betroffen: sie enthält immer alle
Einstellungen. *Dieser Abschnitt fehlte in 1.3.6 selbst und ist mit 1.3.7
nachgetragen.*

## Neu in 1.3.5 — drei Befunde vom laufenden Gerät

Am 06.09.2026 ist 1.3.4 zum ersten Mal am laufenden LoxBerry nachgemessen
worden (Raspberry Pi 4, Debian 13, Docker 29.8.0, Portainer 2.39.5). Das
Ergebnis steht unter *Am Gerät gemessen*; drei Befunde daraus sind hier
behoben, ein vierter kam beim Umbau dazu.

### Ein Druck, zwei Neustarts — jetzt POST-Redirect-GET

Der Knopf *Portainer neu starten und Token holen* erzeugte bei **einem**
beabsichtigten Druck **zwei** Neustarts, zehn Sekunden auseinander (belegt im
Protokoll: 02:24:50 und 02:25:00). Ursache: der Handler wartet nach dem
Neustart bis zu zwanzig Sekunden auf einen Setup-Token; in dieser Zeit wirkt
die Seite hängend, und ein zweiter Klick oder ein Neuladen schickt denselben
POST noch einmal.

Bis 1.3.4 endete jeder Handler damit, dass die Seite unmittelbar nach dem POST
gerendert wurde. Jetzt endet **jeder** Handler mit einer Umleitung (HTTP 303)
auf ein GET. Neuladen wiederholt nichts mehr, und die Rückfrage „Formular
erneut senden?" entfällt.

Damit das Ergebnis die Umleitung übersteht — Meldung, Setup-Token, Ergebnis des
Taktlaufs —, gibt es eine **Einmalmeldung** unter
`data/plugins/<ordner>/meldung.json`: der Handler legt sie ab, das folgende GET
liest sie und **löscht sie dabei**. Keine PHP-Sitzung: die brächte
Sitzungsdateien, Sperren und eine Abhängigkeit, die kein anderes Plugin dieses
Hauses hat — die Zustandsablage unter `data/` gibt es dagegen schon. Die Datei
trägt gelegentlich den Einrichtungstoken und liegt deshalb auf 0600; was älter
als zwei Minuten ist, wird verworfen, damit keine liegengebliebene Meldung als
Antwort auf eine Handlung erscheint, die niemand ausgelöst hat.

Auch die Abfragen gehen diesen Weg: das Containerprotokoll wandert als
`?form=test&clog=<name>` in die Adresse. **Eine** Regel für alle Handler — die
Ausnahme wäre genau die, die man später vergisst.

### Der Reiter „Logdateien" stand nach jedem Neustart leer

Gemessen: sieben Stunden nach einem Neustart war `log/plugins/dockerng/` leer —
bei rund 440 Taktläufen. Folgerichtig, denn protokolliert wird nur bei
**Wechsel** des Befundes, und `log/` liegt auf einer Ramdisk. Im Ergebnis war
aber genau der Zustand zurück, den 1.1.0 behoben hat, und ein leerer Reiter
sieht aus wie ein Bedienfehler des Anwenders.

Der Minutentakt schreibt jetzt **eine Zeile je Systemstart**. Erkannt wird der
erste Lauf daran, dass der Stand aus der Zustandsdatei älter ist als der
Systemstart aus `/proc/uptime` — die Zustandsdatei liegt unter `data/` und
übersteht den Neustart, das Protokoll unter `log/` nicht. Genau diese
Ungleichzeitigkeit macht die Erkennung möglich, ohne etwas zusätzlich zu
speichern.

*Nachgemessen am 17.09.2026, mit 1.3.6 am Gerät:* die Zeile hält nicht lange —
siehe *Neu in 1.3.7*.

### Die eigene Fassungsangabe war mitgealtert

Dieser Abschnitt trug bis 1.3.4 die Überschrift *„Stand: vorbereitet, nicht
veröffentlicht"* und behauptete „`plugin.cfg` steht auf 1.3.0", „die beiden
`.cfg` auf 1.2.3" und „Der Tag heißt `v1.3.0`" — während 1.3.4 veröffentlicht,
getaggt und installiert war. Dieselbe Klasse, die
`Regeln/11_github-release.md` für Kommentare in der `.cfg` beschreibt, nur in
der README. Aufgefallen ist sie nicht beim Lesen, sondern weil
`fassung_setzen.py` beim Anheben auf 1.3.5 die Zeile von sich aus anmahnte.

### Vierter Befund, beim Umbau gefunden: eine stumme Erfolgsmeldung

Der Handler „Einstellungen zurückspielen" schrieb seine Bestätigung nach
`$dk_meldungen[]` — mit **n**. Die Variable gab es sonst nirgends, gelesen
wurde sie nie. Ein erfolgreiches Zurückspielen lief damit **völlig stumm** ab:
die Konfiguration war geschrieben, und die Seite sagte nichts. PHP meldet den
Fall nicht, weil das Anhängen an eine unbekannte Variable sie stillschweigend
anlegt. Kein Werkzeug hat ihn gefunden — er fiel auf, weil beim Umbau jeder
Handler einzeln angefasst wurde.

## Am Gerät gemessen (06.09.2026)

Erstmals über SSH am laufenden LoxBerry, rein lesend. Die vollständige Messung
liegt unter `Geraet/2026-09-06/19_dockerng_am_geraet.md`.

| Frage | Antwort |
|---|---|
| Erhöht `docker restart` von Hand den `RestartCount`? | **Nein.** Zwei Neustarts, Laufzeit des Containers von 26 036 s auf 54 s — Zähler blieb 0. Der Knopf kann die eigene Schleifenmeldung nicht auslösen; die Vorgabe 3 bleibt trotzdem richtig, weil drei **selbsttätige** Neustarts je Stunde eine Meldung wert sind. |
| Kennt die Docker-Fassung `{{.HealthStatus}}`? | **Ja.** Belegt ohne Docker-Zugriff: `docker` prüft die Formatvorlage **vor** dem Socket. Ein erfundener Platzhalter endet im Template-Fehler, `{{.HealthStatus}}` kommt bis `permission denied` durch. |
| Was kostet `docker system df`? | **Weniger als die Streuung.** Paar: 1319 gegen 1239 ms. Zehn Kontrollläufe ohne: 775–1309 ms, Spanne 534 ms. Die frühere Angabe „spürbar langsam" war eine Annahme; die Drosselung auf 15 Minuten bleibt als billige Vorsicht. |
| Erreicht der Webserver den Socket? | **Ja**, und die `/proc`-Prüfung aus `postroot.sh` bildet es richtig ab (docker-GID 993, `Groups:` des Apache-Prozesses enthält 993). |
| Ist die Log-Rotation gesetzt? | **Ja**, `/etc/docker/daemon.json` mit `10m`/`3`, geschrieben von `postroot.sh`. |
| Läuft der Minutentakt? | **Ja**, aus `cron.01min`, kein unersetzter Platzhalter. Laufzeit 752–795 ms bei ruhiger Last. |
| Antwortet die Selbstprüfung? | **Ja**: `SELFTEST;OK=0;ERR=TOKEN` mit HTTP 403. |
| Meldet sich der Healthcheck? | **Ja**, Status 5 mit dem Befundsatz. |

### Was weiterhin offen ist

* **`--setup-token`** ist an dieser Anlage nicht entscheidbar: der Container ist
  `/portainer --http-enabled`, ohne den Schalter. 1.3.0 ersetzt einen
  **vorhandenen** Container bewusst nicht, und an einem eingerichteten Portainer
  wäre ein Setup-Token ohnehin gegenstandslos. Messbar nur an einer frischen
  Installation.
* **Die Importdatei** ist nie importiert worden — `DOCKERNG` kommt in der
  Miniserver-Struktur nullmal vor (Gegenprobe: `ACTI` 1278-mal). Ob Loxone
  Config sie annimmt, bleibt ungemessen.
* **Der Knopf kostet auf einem eingerichteten Portainer 20 Sekunden**, bevor er
  „kein Token aufgetaucht" meldet. Mit einem vorgegebenen Setup-Token wären es
  drei. Nicht behoben, weil der Schalter hier nicht greift.

### Bewusst nicht umgesetzt

Das Protokoll bleibt eine schlichte Textdatei statt `LBLog::newLog()` mit
`LBWeb::loglist_html()`. Der Umbau brächte den Log-Manager und einen wirksamen
Loglevel-Wähler; er ist nicht gemacht, weil sich sein Nutzen hier nicht messen
ließ. `CUSTOM_LOGLEVELS` bleibt konsequenterweise ungesetzt — ein Wähler ohne
Wirkung wäre schlechter als keiner.

## Neu in 1.3.0 — vom Momentbild zur Überwachung

Bis 1.2.4 lief jede Zeile Code dieses Plugins nur dann, wenn ein Mensch die
Seite öffnete oder der Miniserver den Endpunkt abrief. Damit war alles, was
**zwei Momentaufnahmen** braucht, grundsätzlich unerreichbar: ein Herzschlag,
eine Neustartschleife, eine Veränderung über die Zeit. 1.3.0 ergänzt den
fehlenden Teil.

> **Alle neuen Funktionen sind ab Werk aus.** Wer aktualisiert, bekommt kein
> Verhalten, um das er nicht gebeten hat. Einzige Ausnahme sind die neuen
> Felder in der Statuszeile — sie kommen dazu, die bisherigen bleiben
> unverändert, und bestehende Loxone-Programme tragen weiter.

### Der Minutentakt

`cron/cron.01min` ruft `bin/dockerng_takt.php`. Das ist die einzige Stelle des
Plugins, die schreibt; Oberfläche und Endpunkt lesen nur. Der Endpunkt wird vom
Miniserver im Sechzigsekundentakt abgerufen — würde er selbst schreiben, wäre
das ein Schreibvorgang je Minute auf der Speicherkarte.

**Die Begründung, warum es das bis dahin nicht gab, war falsch.** Im Quelltext
stand: *„Docker NG führt keinen Dienst, der zyklisch veröffentlichen könnte."*
Die Aussage stimmte — der Weg war ungebaut —, die Begründung nicht:
`plugininstall.pl` verteilt Cron-Skripte aus dem Ordner `cron/` unter anderem
nach `cron.01min`. Ein eigener Dienst ist dafür nicht nötig. Der Satz ist
ersetzt.

### Der Herzschlag — die wichtigste Ergänzung

Schritt 5 der Loxone-Anleitung empfahl seit jeher, *„zusätzlich zu melden, wenn
der Wert eine Weile nicht mehr wechselt"*. Nur gab es keinen Wert, der sich
zuverlässig ändert: bei stabilem Betrieb war die Statuszeile Abruf für Abruf
identisch. **Die eigene Empfehlung war mit den vorhandenen Feldern nicht
umsetzbar.**

`DOCKERNG_ZAEHLER` zählt bei jedem Durchlauf des Minutentakts eine Stelle
weiter (0…999, umlaufend). Eine Änderungsüberwachung darauf meldet den Ausfall
auch dann, wenn alle übrigen Werte gut aussehen — denn bei einem Ausfall behält
der virtuelle Eingang seinen letzten Wert, und in der App sieht dann alles
normal aus. Läuft der Takt nicht, steht `ZAEHLER` auf `-1`; das ist eine
Aussage, kein Platzhalter. Die Baustein-Liste in Schritt 4 hat dafür zwei neue
Zeilen (#8 und #9).

### Wachliste statt Fundliste

Bis 1.2.4 entstand die Stelle `C_<name>` je **gefundenem** Container. Wurde
einer gelöscht oder umbenannt, verschwand seine Stelle ersatzlos — die
Befehlserkennung fand ihr Muster nicht mehr und der Eingang behielt seinen
letzten Wert, also `1`. Loxone meldete auf Dauer „läuft" für einen Container,
den es nicht mehr gibt.

Jetzt wird über den **Soll**-Bestand gezählt: `-1` = nicht vorhanden, `0` = da
und läuft nicht, `1` = läuft, dazu `FEHLT` als Sammelwert. Die Auswahl steht in
der Containertabelle; ohne Auswahl gilt weiterhin „alle", also das Verhalten
bis 1.2.4. Nebengewinn: die Importdatei richtet sich nicht mehr nach dem
Augenblicksbestand und bleibt damit stabil — Loxone Config legt beim Import neu
an und überschreibt nichts, zweimal importiert hieß bisher doppelte Objekte.

### Gesundheit, Autostart, Neustartschleifen

* **`UNGESUND` und `H_<name>`.** Ein Container, der läuft, aber seinen eigenen
  Healthcheck nicht besteht, war bisher von einem gesunden nicht zu
  unterscheiden. Genau das ist der Fall, den die Anleitung als Zweck des
  Plugins nennt: *„das Gateway, das die Auto- oder Wetterdaten liefert."*
  `{{.HealthStatus}}` liefert es ohne zweiten Aufruf.
* **`SCHLEIFE`.** Ein Container, der im Sekundentakt abstürzt und neu startet,
  flackerte bisher zwischen 0 und 1 — und die in der Anleitung empfohlene
  Einschaltverzögerung von 300 s verschluckte genau diesen Fall. Gezählt wird
  jetzt der Zuwachs von `RestartCount` in einem gleitenden Fenster von einer
  Stunde, bis 1.3.37 ergänzt um „läuft seit unter einer Minute bei RestartCount > 0".
  Ein Neustart von Hand erhöht diesen Zähler **nicht** — am 06.09.2026 am
  Gerät nachgemessen (Tabelle *Am Gerät gemessen*). Die Grenze ist
  einstellbar, die Vorgabe 3.
* **Autostart.** Ein Container mit `RestartPolicy: no` kommt nach einem
  Stromausfall nicht von selbst wieder — der klassische Stolperstein. Die
  Containertabelle sagt es jetzt.

Alle drei kommen aus **einem** zusätzlichen `docker inspect` für alle Container,
nicht aus einem je Container.

### Plattenplatz und Log-Rotation

`PLATZFREI` meldet den freien Platz in MB. Der json-file-Treiber von Docker hat
als Vorgabe `max-size: -1`, also **unbegrenzt** — ein einziger gesprächiger
Container in einer Reconnect-Schleife schreibt die Speicherkarte voll, und ein
volles Dateisystem macht den LoxBerry unbootbar. Das ist der einzige Punkt an
diesem Plugin, der das kann.

`postroot.sh` richtet deshalb bei der Installation `max-size: 10m` und
`max-file: 3` ein — **zurückhaltend**: nur wenn noch gar keine `log-opts`
gesetzt sind, durch Zusammenführen statt Ersetzen einer vorhandenen
`daemon.json`, ohne Docker neu zu starten, und mit dem ausdrücklichen Hinweis,
dass die Einstellung nur für künftig erzeugte Container gilt. Die Deinstallation
nimmt sie bewusst **nicht** zurück: sie schützt das Dateisystem und gehört
inzwischen zum System.

### MQTT

Ein eigener Reiter mit eigenem Formular und eigenem Speicher-Handler — ein
Sammelhandler würde beim Absenden des einen Formulars die Haken des anderen
stillschweigend nullen. Der Weg ist der im Haus übliche: eine UDP-Zeile an den
UDP-Eingang des MQTT-Gateways, das seit LoxBerry 3 Systembestandteil ist. Kein
`phpMQTT`, kein `socket_create()` — Letzteres steckt in einer Erweiterung, die
nicht garantiert geladen ist, und ihr Fehlen ist kein abfangbarer Fehler,
sondern ein fataler; im Cron sieht den niemand.

Die Themenliste im Reiter ist keine Beschreibung, sondern der tatsächliche
Sendestand: sie wird aus demselben Aufruf erzeugt, den der Minutentakt zum
Senden benutzt. **Gehört wird auf nichts.** Ein Kommandothema wäre der
Schaltweg, den dieses Plugin nicht anbietet, und über einen Broker wäre er
schlechter geschützt als der Endpunkt.

### Benachrichtigungen und Healthcheck

Wenn der Webserver den Docker-Socket nicht erreicht — laut README der Regelfall
nach jeder frischen Installation —, stand der Klartext dazu bisher
ausschließlich auf der Plugin-Seite. Wer sie nicht öffnet, sah nichts. Jetzt:

* `notify_ext()` erzeugt den roten Punkt am Plugin-Symbol. Gemeldet wird nur bei
  **Wechsel** des Befundes — eine Meldung je Minute wäre Rauschen.
* `bin/healthcheck` klinkt sich in den LoxBerry-Healthcheck ein. Nebeneffekt
  ohne Zusatzarbeit: `healthcheck.pl` veröffentlicht das Ergebnis zusätzlich
  retained nach MQTT.

Die Meldung benutzt denselben `dk_befund()` wie die Oberfläche. Der Healthcheck
fragt Docker nicht selbst: Er liest den Stand des Minutentakts und wendet darauf
dieselben Regeln für Container und Speicherplatz an (`dk_container_befunde()`).
Ein Fehler ist es dort nur, wenn der Takt steht oder Docker nicht antwortet; ein
einzelner Container ist eine Warnung.

### Schutz gegen fremde Formulare

**Der schwerste Befund dieser Runde, und er war seit 1.0.0 offen.** `htmlauth/`
schützt gegen den unangemeldeten Aufruf — **nicht** dagegen, dass der Browser
eines angemeldeten Bedieners ein Formular abschickt, das auf einer fremden
Seite steht. Die HTTP-Basic-Anmeldung schickt er dabei automatisch mit;
SameSite greift nicht.

Damit konnte bis 1.2.4 eine beliebige fremde Seite `speichern=1&token_neu=1`
absetzen. Danach bekamen sämtliche virtuellen Eingänge im Miniserver HTTP 403,
die Überwachung war tot — ohne jede Rückmeldung. Über `log_leeren=1` ließ sich
gleich die Spur wegräumen. Der Angreifer sieht die Antwort nicht; er braucht
sie auch nicht.

Jetzt: ein Merkmal, aus dem Aktionstoken **abgeleitet** statt gespeichert
(`hash_hmac`), in **jedem** der elf Formulare — und **eine** zentrale Prüfung
vor allen Handlern. Einen einzelnen Handler kann man beim Erweitern vergessen,
einen Wachposten am Eingang nicht. Fällt sie durch, wird `$_POST` bis auf den
aktiven Reiter geleert **und gemeldet**: ein Formular, das wortlos nichts tut,
schickt den Anwender auf die Suche nach einem Fehler, den es nicht gibt.

Gemessen (`Pruefung-DockerNG-1.3.0/csrf_probe.py`), an der Wirkung — steht
hinterher ein anderes Merkwort in der Konfiguration?

| Fall | 1.2.3 | 1.3.0 |
|---|---|---|
| POST ohne Merkmal | **wirkt** | abgewiesen |
| POST mit falschem Merkmal | **wirkt** | abgewiesen |
| POST mit richtigem Merkmal | wirkt | wirkt |

Die dritte Zeile ist die Gegenrichtung der Eichung: ohne sie bestünde auch ein
Plugin, das überhaupt nichts mehr tut.

### Selbstprüfung am Endpunkt

`?selftest=1&token=…` — vom Hausstandard an jedem tokengeschützten Endpunkt
verlangt und bis 1.2.4 nicht vorhanden. Sie beantwortet „ist die Adresse samt
Merkwort richtig?", ohne irgendetwas anzufassen: **kein Gerätekontakt, kein
Schreibzugriff**, deshalb steht sie vor jedem `docker`-Aufruf.

    SELFTEST;OK=1;TOKEN=OK
    403  SELFTEST;OK=0;ERR=TOKEN
    403  SELFTEST;OK=0;ERR=KEIN_TOKEN_EINGERICHTET

Damit kann der Reiter *Test* den eigenen Endpunkt **wirklich abrufen**, statt
nur einen Link anzubieten, den der Anwender selbst anklicken muss — das war
keine Prüfung, sondern eine Einladung zu einer. Drei Ausgänge, auf 300 Sekunden
gebremst, mit Knopf zum sofortigen Nachmessen.

Nebenbei: der Parameter wird jetzt zuerst auf seinen **Typ** geprüft.
`?token[]=x` macht ein Feld daraus; unter PHP 8 stünde sonst eine Warnung
mitten in der Antwort an den Miniserver.

### Kleineres

* **Setup-Token wird vorgegeben** statt aus dem Containerprotokoll gefischt.
  `postroot.sh` legt ihn mit `--setup-token` fest; damit entfällt die Bindung an
  ein Ausgabeformat, das Portainer schon zweimal geändert hat, und der Wert
  überlebt jeden Neustart des Containers. Kennt die installierte Fassung den
  Schalter nicht, wird ohne ihn erneut versucht und der alte Weg benutzt — und
  das steht so im Installationsprotokoll.
* **Protokoll jedes Containers** in der Oberfläche, nicht nur das von Portainer.
* **Abbild-Aktualisierungen** über einen Prüfsummenvergleich (HEAD, zählt nicht
  gegen das Abrufkontingent von Docker Hub). Drei Ausgänge: verfügbar, aktuell,
  **nicht messbar** — Letzteres löst nie eine Meldung aus. Ab Werk aus.
* **Vier neue Zeilen im Reiter Test**: läuft der Minutentakt (Alter der
  Zustandsdatei, nicht Prozessnummer), Stand des Herzschlags, ist der MQTT-Weg
  vollständig, sind die Container-Protokolle begrenzt. Dazu ein Knopf, der den
  Minutentakt einmal von Hand auslöst — die Hausregel verlangt, jeden
  Cron-Dienst nach der Installation einmal von Hand zu starten.
* **Die Kongruenzprobe war beim Bau dieser Fassung selbst blind geworden**: ihr
  Suchmuster nahm nur das erste Teilstück der verketteten Formatzeichenkette und
  blieb grün, während sechs neue Felder außerhalb ihres Blickfelds lagen.
  Repariert und in beide Richtungen geeicht.
* **`postinstall.sh`** startet den Minutentakt nach der Installation einmal von
  sich aus und sagt, was dabei herauskam.
* **`postupgrade.sh` ergänzt** — es fehlte als einziges der üblichen Skripte.
  Es prüft den Fall, den eine Neuinstallation nie durchläuft: eine vorhandene
  Konfiguration ohne die neuen Schlüssel. Dazu zählt es nach, ob
  `cron/cron.01min` wirklich im System gelandet ist und ob der Platzhalter
  `REPLACELBPBINDIR` ersetzt wurde — bleibt das aus, steht der Herzschlag still,
  und das fällt sonst monatelang nicht auf.
* **Protokollanzeige rückwärts mit `fseek`** statt `file()`. Der Hausstandard
  verbietet für diese Stelle ausdrücklich beides: die ganze Datei einlesen und
  `exec("tail")`. Gemessen an 12.000 Zeilen: 0,05 ms und 0 kB zusätzlich
  gegenüber 0,37 ms und 2 MB.
* **Selbstwiderspruch in `release.cfg`/`prerelease.cfg` aufgelöst.** Der Kopf
  sagte „ab 1.2.3 gilt das kleine v", der Fuß derselben Datei im Präsens „die
  Reihe benutzt deshalb den Präfix `ng-`" — in einer Datei, deren erklärter
  Zweck es ist, das Ausliefern des falschen Archivs zu verhindern. Der Fußteil
  steht jetzt in der Vergangenheit; die alten `ng-`-Tags bleiben erklärt.
* **Der Abschnitt zur Hilfe war in beide Richtungen falsch**: er nannte eine
  Datei `templates/help/help_en.html`, die es nicht gibt, und verneinte den
  `help_de.ini`/`help_en.ini`-Weg, den der Code seit 1.2.x geht. Richtiggestellt
  mit dem Nachweis aus `libs/phplib/loxberry_web.php`.
* **Vier weitere Prüfstände** unter `Pruefung-DockerNG-1.3.0/`, alle geeicht:
  Merkwortverlust, CSRF-Wachposten, Selbstprüfung am Endpunkt, Minutentakt.

## Neu in 1.2.4 — sechs Befunde aus einer zeilenweisen Durchsicht

Alle sechs am Quelltext nachgeprüft. Die Reihenfolge ist die nach Gewicht,
nicht die nach Aufwand.

### Die Selbstheilung zerstörte im Fehlerfall ihre eigene Rettungskopie

Der schwerste Fund, und ausgerechnet an der Vorkehrung aus 1.2.0. Geprüft
wurde in `dk_config()` auf **„leer oder `{}`"**. Eine halb geschriebene oder
beschädigte `dockerng.json` — auf einer Speicherkarte nach einem Stromausfall
kein Ausnahmefall — ist weder das eine noch das andere. Also: keine
Wiederherstellung, `dk_json_lesen()` gab bei ungültigem JSON stumm ein leeres
Feld zurück, das Merkwort war `''`, `dk_token()` würfelte ein neues — und
`dk_config_schreiben()` kopierte es **über die Sicherung**. Damit war das alte
Merkwort in **beiden** Kopien fort, ausgelöst durch das bloße Öffnen der
Oberfläche, protokolliert nur als „Konfiguration gespeichert". Sämtliche
Adressen im Miniserver waren tot.

Behoben an vier Stellen:

- Es entscheidet nicht mehr die **Form** des Textes, sondern ob ein Merkwort
  darin steht (`dk_konfig_taugt()`).
- Eine beschädigte Datei wird als `dockerng.json.kaputt` **beiseitegelegt**,
  nicht verworfen — und die Tatsache steht im Protokoll.
- Die Sicherung wird nur noch **mit** einem Merkwort darin mitgezogen. Sie ist
  die Rückfallebene; sie darf nie schlechter werden als das, was sie sichert.
- `preupgrade.sh` und `postinstall.sh` prüfen dasselbe. Bis 1.2.3 genügte
  `[ -s "$CF" ]`, also „nicht leer" — eine kaputte Datei überschrieb damit die
  zuvor gute Sicherung.

Dazu schreibt `dk_json_schreiben()` jetzt **unteilbar**: Nebendatei mit der
Prozessnummer im Namen, Rechte **vor** dem Inhalt, dann `rename()`. Bis 1.2.3
stand die Datei mit dem Merkwort für die Dauer des Schreibens mit den Vorgaben
der umask da — und ein Abbruch mittendrin erzeugte genau die Trümmerdatei, die
oben die Selbstheilung aushebelte.

### `postroot.sh` prüfte die Socket-Rechte mit dem falschen Werkzeug

```bash
su loxberry -s /bin/sh -c "docker ps >/dev/null 2>&1"
```

`su` legt eine **neue** Sitzung an und liest die Gruppen frisch aus
`/etc/group` — die soeben per `usermod` gesetzte Gruppe `docker` ist dort
sofort wirksam. Der Test lief also nach **jeder** Neuinstallation durch, das
Skript meldete „erreicht den Docker-Socket bereits" und übersprang den
`else`-Zweig mit der einzigen Anweisung, auf die es ankommt: einmal neu
starten. Der Anwender startete nicht neu und las in der Oberfläche das
Gegenteil.

Gefragt wird jetzt der **laufende Webserver** selbst — `Groups:` aus
`/proc/<pid>/status` gegen die GID von `docker`. Das ist genau die Frage, um
die es geht. Findet sich kein Prozess, sagt das Skript das und gibt den Hinweis
trotzdem: ein Strich statt eines Befunds wäre das Schlechteste.

### Port und Containername waren Bedienelemente ohne Wirkung

`postroot.sh` verdrahtet `-p=9000:9000` fest. Das Feld *Port der
Portainer-Oberfläche* änderte ausschließlich das Ziel des Öffnen-Knopfs. Wer
wegen einer Portbelegung 9001 eintrug, speicherte und klickte, bekam
„Verbindung abgelehnt" — der Container lauschte weiter auf 9000. Das ist
dasselbe, was `plugin.cfg` an anderer Stelle (`CUSTOM_LOGLEVELS`) ausdrücklich
als schlimmer als gar kein Bedienelement bezeichnet.

Jetzt wird der **wirkliche** Port am Container abgelesen (`docker port`), das
Schema aus dem Container-Port abgeleitet (9000 → HTTP, 9443 → HTTPS), und die
Oberfläche sagt unter dem Knopf, welcher der beiden Werte gerade gilt. Der
eingestellte Wert bleibt die Rückfallebene, und der Hilfetext sagt jetzt
ausdrücklich, dass dieses Feld den Container **nicht** neu einrichtet.

### `GESTOPPT` löste die eigene Bauanleitung dauerhaft aus

`docker ps -a` listet jeden je erzeugten und nicht entfernten Container — auch
den Sicherungscontainer, der nachts läuft und sauber mit Code 0 endet. Auf
einem gewachsenen LoxBerry ist `GESTOPPT` praktisch nie 0. Wer Schritt 4
wörtlich nachbaute (`DOCKERNG_GESTOPPT` → Schwellwertschalter „Ein ab 1" →
ODER → Benachrichtigung), bekam eine Dauerstörung — und weil der
Benachrichtigungs-Baustein nur beim Wechsel von Aus auf Ein sendet,
**verschluckte sie anschließend alle anderen Meldungen an demselben ODER**.
Die Anleitung warnt vor genau diesem Mechanismus und lief mit ihrem eigenen
ersten Baustein hinein.

Neu ist `AUSFALL`: gezählt wird, was weder läuft noch planmäßig beendet ist —
`Exited (0)` und `Created` bleiben außen vor. `GESTOPPT` bleibt unverändert
erhalten, damit bestehende Loxone-Programme weiter tragen; die Anleitung nennt
ab jetzt `AUSFALL`.

### Pausierte Container galten als „läuft"

`stripos($status, 'Up') === 0`. Docker gibt einen pausierten Container als
`Up 4 minutes (Paused)` aus — der Test schlug an. Ein per SIGSTOP eingefrorener
Container meldete nach Loxone „läuft". Wer in Portainer das MQTT-Gateway
pausiert, bekam von der Überwachung, die genau dafür gebaut wurde, kein Wort.

Maßgeblich ist jetzt `{{.State}}` — `created, running, paused, restarting,
exited, removing, dead`. Für sehr alte Docker-Fassungen bleibt die
Textauswertung als Rückfallebene, diesmal aber **mit** dem Ausschluss von
`(Paused)`. Neu ist zusätzlich `PAUSIERT`, und die Containertabelle zeigt den
Stand jetzt in Klartext statt nur den englischen Rohtext.

### Die XML-Vorlage war gegen einen veralteten Stand der Referenz gebaut

Der Kommentar nennt `ap_xml_virtual_in_http()` aus dem APC-UPS-Plugin als
Vorlage. Die Referenz hat seit ihrer 1.2.0 `HintText` am Wurzelelement,
`<Info templateType="2" minVersion="17010727"/>` als erstes Kindelement sowie
`Unit` und `HintText` je Eintrag. Docker NG hatte nichts davon — nachgezählt im
Arbeitsordner: **36 Plugin-Ordner setzen das Info-Element, Docker NG war nicht
darunter.**

Dazu ein zweiter Punkt: die Container-Einträge trugen `Analog="false"`
zusammen mit dem **Analog**-Platzhalter `\v` und der vollständigen
Analog-Skalierung. Im gesamten Arbeitsordner war das die **einzige** Fundstelle
von `Analog="false"` an einem `VirtualInHttpCmd`; alle 15 übrigen sitzen an
`VirtualOutCmd`, wo sie hingehören.

### Kleineres, in derselben Durchsicht

- `dk_token()` verwarf den Rückgabewert von `dk_config_schreiben()`. Ließ sich
  die Konfiguration nicht schreiben, zeigte der Reiter *Test* dauerhaft
  „Merkwort gesetzt, 24 Zeichen" — fest auf grün verdrahtet —, während auf
  Platte keines stand und bei jedem Seitenaufruf ein anderes angezeigt wurde.
- Der Zwischenspeicher der Konfiguration wird nach dem Speichern nachgezogen.
  Bis 1.2.3 fragte die Portainer-Kachel nach einer Namensänderung noch den
  alten Namen ab und stand rot, während das Feld darüber schon den neuen zeigte.
- `dk_portainer_neustart()` merkt sich den Setup-Token **vor** dem Neustart und
  wartet, bis ein **anderer** auftaucht. Bis 1.2.3 wurde drei Sekunden
  gewartet und dann der letzte Treffer aus `--tail 400` genommen — auf einem
  Raspberry Pi regelmäßig der alte, längst abgelaufene. Außerdem sind
  „Neustart fehlgeschlagen" und „kein Token gefunden" jetzt zwei verschiedene
  Auskünfte; Letzteres ist bei eingerichtetem Portainer der Regelfall und
  keine Fehlermeldung mehr.
- `dk_container()` und `dk_version()` haben einen Zwischenspeicher. Bis 1.2.3
  lief `docker ps -a` je Seitenaufbau zweimal — das kostete nicht nur einen
  Prozessstart, sondern lieferte zwei verschiedene Momentaufnahmen: wurde
  Portainer dazwischen angehalten, zeigte die Tabelle „Up" und die Kachel
  daneben „gestoppt".
- Der Portainer-Block in `postroot.sh` lief auch **ohne** Docker durch (vier
  rohe „command not found"-Zeilen, kein `<FAIL>`, `exit 0`), löschte einen
  bewusst angehaltenen Container per `docker rm --force` und legte ihn mit den
  Vorgaben des Plugins neu an, und `--filter name=portainer` traf als
  Teilstring auch `my-portainer`. Jetzt: Vorbedingungen geprüft, ein
  vorhandener Container wird **gestartet, nicht ersetzt**, und der Filter ist
  mit `^portainer$` genau.
- `curl` und `sh get-docker.sh` werden auf Erfolg geprüft. Ohne
  Internetverbindung meldete die Installation bis 1.2.3 Erfolg und das Plugin
  danach „Docker wurde nicht gefunden".
- `uninstall/uninstall` empfahl `docker volume rm portainer_data`. `postroot.sh`
  hängt das Datenverzeichnis aber als **Hostpfad** ein (`/opt/portainer`) —
  der Befehl endete mit „no such volume", der Anwender glaubte aufgeräumt zu
  haben, und die Portainer-Konten samt Kennwort-Hashes lagen weiter auf der
  Karte. Der richtige Ort stand nirgends.
- Zwei Container, deren Namen nach der Säuberung auf denselben Loxone-Schlüssel
  fallen (`mein-dienst` und `mein.dienst` → `C_mein_dienst`), werden jetzt
  **gemeldet**. Bis 1.2.3 geschah das lautlos: Loxone nahm das erste Vorkommen,
  der zweite Container blieb unbeobachtet — und in der Tabelle standen zwei
  Zeilen, die wie zwei getrennte Eingänge aussahen.
- Der Reiter *Test* hat vier neue Zeilen: ist die Konfiguration heil (drei
  Ausgänge, nicht zwei), gibt es eine brauchbare Zweitschrift, **nennt die
  Anleitung alle Felder, die der Endpunkt sendet** (am Quelltext des Endpunkts
  gemessen), und ist die erzeugbare Importdatei wohlgeformt.
- Die Sammelfelder stehen jetzt an **einer** Stelle (`dk_lox_felder()`).
  Vorher standen sie dreimal — im XML-Erzeuger, in der Tabelle der
  Befehlserkennungen und als von Hand getippte Beispielzeile —, und die drei
  waren auseinandergelaufen: `PORTAINER` wurde gesendet und stand nirgends,
  `GRUND` fehlte in der Beispielzeile.
- `.sm-breit` aus dem Hausstandard ergänzt; es war die einzige fehlende Klasse.
- Angezeigte Adresse und erzeugte Importdatei benutzen jetzt dasselbe Schema
  und denselben Port. Bis 1.2.3 stand in der Anzeige fest `http://` ohne Port,
  während die Vorlage daneben das Schema aus `$_SERVER` ableitete und den Port
  mitnahm — auf einem LoxBerry mit HTTPS konnten die beiden nicht gleichzeitig
  stimmen.

## Neu in 1.2.0 — fünf Befunde eines Mitlesers

Alle fünf am Quelltext nachgeprüft, alle fünf zutreffend. Kein einziger davon
war bei den vorigen Prüfungen aufgefallen, weil sie das Plugin **im entpackten
Archiv** geprüft haben statt im installierten Zustand. Genau dieser Unterschied
war der erste Befund — die Prüfung hat also den Fehler übersehen, den sie am
ehesten hätte finden müssen.

### Die Oberfläche startete installiert nicht (HTTP 500)

`require_once __DIR__ . '/../html/dk_lib.php'` deckt nur den Archivfall ab, in
dem `htmlauth/` und `html/` nebeneinander liegen. Installiert liegt jedes unter
**einer eigenen `plugins/`-Ebene**:

```
<home>/webfrontend/htmlauth/plugins/dockerng/index.php
<home>/webfrontend/html/plugins/dockerng/dk_lib.php
```

`__DIR__/../html/` zeigt dort auf `htmlauth/plugins/html/` — ein Verzeichnis,
das es nicht gibt. Fatal Error, HTTP 500, keine Zeile Ausgabe.

Jetzt eine Kandidatenliste, die beide Zustände abdeckt und auch eine
Umbenennung des Pluginordners überlebt. Der Melder schlug
`LBPHTMLDIR . "/dk_lib.php"` vor — das ginge ebenfalls, setzt aber voraus, dass
`loxberry_system.php` schon geladen ist. Die Kandidatenliste kommt ohne diese
Reihenfolgeabhängigkeit aus und ist in vierzehn weiteren Plugins dieses Autors
seit Wochen im Einsatz.

**Zur Einordnung:** Eine Durchsicht aller 41 Plugins im Arbeitsordner hat
gezeigt, dass Docker NG der **einzige** Fall dieses Fehlers war.

### Die Konfiguration überlebte keine Neuinstallation

Zutreffend, und die Folge ist besonders unangenehm: Mit der Konfiguration ging
das **Merkwort** verloren, das in den Adressen im Miniserver steckt. Der
virtuelle Eingang bekam danach nur noch HTTP 403 — ohne erkennbaren Anlass, weil
sich an der Loxone-Seite ja nichts geändert hatte.

Docker NG hatte bis 1.1.0 **überhaupt kein** `pre*`- oder `postinstall`-Skript,
nur `postroot.sh`. Es gab also nichts, was hätte sichern können.

Jetzt: `preupgrade.sh` legt die Sicherung an, `postinstall.sh` spielt sie
zurück. Der Ort ist dabei entscheidend — die Sicherung ist ein **Geschwister**
des Konfigurationsordners, kein Kind:

```
config/plugins/dockerng.backup.json      überlebt
config/plugins/dockerng/sicherung.json   fällt mit dem Ordner
```

Bewusst **nicht** `/tmp`: das ist auf dem LoxBerry eine Ramdisk und obendrein
für jeden lesbar; in der Datei steht ein Geheimnis. Zusätzlich heilt sich
`dk_config()` selbst, falls die Konfiguration leer vorgefunden wird.

*Was hier offengeblieben ist:* Der genaue Zeitpunkt, zu dem
`plugininstall.pl` den Konfigurationsordner entfernt, ist in dieser Sitzung
**nicht** am LoxBerry-Quelltext nachgeprüft worden. Die gewählte Lösung ist
deshalb so gebaut, dass sie in beiden Fällen trägt — ob der Ordner nun beim
Update gelöscht wird oder nur bei der Neuinstallation.

### Der Reiter „Logdateien" blieb dauerhaft leer

Zutreffend. `dk_log_lesen()` gab es, geschrieben hat die Datei **niemand**.
Jetzt gibt es `dk_log()` mit Rotation, und protokolliert werden: Speichern der
Konfiguration, Würfeln eines neuen Merkworts (die Tatsache, **nicht** der
Wert), Neustart des Containers und jede Störung beim Docker-Zugriff — letztere
gebremst auf höchstens eine Meldung je Stunde, sonst schreibt eine
Dauerstörung die Datei voll.

Dazu ein Hinweis, der vorher fehlte und der wichtiger ist als das Protokoll
selbst: **`log/` liegt auf dem LoxBerry auf einer Ramdisk.** Diese Datei
überlebt keinen Neustart. Sie steht jetzt als Warnung über dem Protokolltext.

`CUSTOM_LOGLEVELS=true` ist raus. Der Schalter blendet einen Loglevel-Wähler
ein, der ohne `LoxBerry::Log` wirkungslos ist — ein Bedienelement ohne Wirkung
lässt den Anwender suchen, was er falsch gemacht hat.

### Doppelte Maskierung an 16 Stellen

Zutreffend, und die Zahl stimmt auf den Punkt: `dk_e(dk_t(...))` bei
INI-Werten, die HTML-Entitäten enthalten. Im Browser stand wörtlich `l&auml;uft`
statt „läuft". Die 16 betroffenen Werte tragen jetzt echte UTF-8-Zeichen.

Eine Durchsicht aller Plugins fand dasselbe Bild an **40 Stellen in 13
Plugins** — Docker NG war mit 16 der schwerste Fall, aber kein Einzelfall. Die
übrigen werden bei der jeweils nächsten Überarbeitung nachgezogen.

### Hilfe nur auf Deutsch, kein Deinstallationsskript

Beides zutreffend.

> **Nachtrag.** Dieser Absatz beschrieb bis 1.2.4 einen Zwischenstand als
> Endstand und war damit in beide Richtungen falsch: Er nannte eine Datei
> `templates/help/help_en.html`, die es im Plugin **nicht gibt**, und er
> verneinte den Weg über `help_de.ini`/`help_en.ini`, den der Code seit 1.2.x
> tatsächlich geht. Nachgeholt wurde die offene Prüfung am 10.08.2026 an
> `libs/phplib/loxberry_web.php`: `LBWeb::gethelp()` nimmt die genannte Datei
> aus `templates/help/`, leitet daraus `<name>.ini` ab und lässt
> `readlanguage()` die Sprachdateien in `templates/lang/` suchen — also
> `help_de.ini` und `help_en.ini`. Die Sprache wählt damit LoxBerry selbst;
> eine zweite Hilfedatei ist überflüssig. So steht es auch im Quelltext der
> Oberfläche.

`uninstall/uninstall` hält den Portainer-Container an und entfernt ihn,
überschreibt die Sicherung mit dem Merkwort und löscht sie. **Docker selbst
bleibt stehen** — daran hängen auf einem LoxBerry regelmäßig weitere Container.
Der Befehl zum Entfernen steht im Protokoll der Deinstallation.

### Was nicht zutraf

`LB_MINIMUM=3.0.0` und **PHP 7.4**. Der Melder hat die Untergrenze selbst
gegengeprüft und für richtig befunden; das deckt sich mit der Durchsicht hier.
Zur PHP-Fassung: Der Quelltext enthält **kein einziges** Konstrukt, das PHP 8
voraussetzt — kein `str_contains`, kein `match`, kein `?->`. Der Fehler 500 kam
allein vom Bibliothekspfad, nicht von der PHP-Fassung. Die Angabe „setzt PHP 8
voraus" in `plugin.cfg` und Hilfe war schlicht falsch und ist raus.

## Neu in 1.1.0

### Der Kern: „0 Container" war eine Falschaussage

Nach einer frischen Installation steht `loxberry` zwar in der Gruppe `docker`,
aber der bereits laufende Webserver hat diese Gruppe noch nicht — Linux zieht
Gruppen für laufende Prozesse nicht nach. `docker ps` scheitert dann mit
*permission denied* und Rückgabewert 1. Weil der Befehl mit
`shell_exec(… 2>/dev/null)` abgesetzt wurde, kam davon **nichts** an: leerer
String, leere Liste, und an Loxone ging `OK=1;GESAMT=0`. Also: „alles in
Ordnung, es läuft nichts" — während Portainer daneben lief. Ein Baustein, der
bei `GESAMT=0` warnen soll, hätte geschwiegen.

Behoben an drei Stellen:

- **Alle Docker-Aufrufe laufen über `dk_ausfuehren()`** mit Rückgabewert und
  getrennt aufgefangener Fehlerausgabe. Kein `2>/dev/null` mehr.
- **`dk_zustand()`** unterscheidet *keine Rechte*, *Dienst läuft nicht* und
  *sonstiger Fehler* — geprüft gegen die echten Meldungstexte von Docker.
- **Der Endpunkt meldet `OK=0` und `GRUND=KEINE_RECHTE`** statt einer stillen
  Null. Die Oberfläche zeigt an derselben Stelle Klartext, an der es auffällt.

### Ein Fund, der in keiner Liste stand

`usermod -aG docker loxberry` stand **innerhalb** des Installationszweiges
`if [ ! -f /usr/bin/docker ]`. War Docker schon vorhanden — weil es jemand von
Hand installiert hatte oder eine frühere Fassung des Plugins —, wurde
`loxberry` der Gruppe **nie** hinzugefügt. Nicht „erst nach einem Neustart",
sondern nie; kein Neustart der Welt hätte daran etwas geändert. Die
Gruppenzuordnung steht jetzt außerhalb und wird bei jedem Lauf geprüft.
Nebenbei: die Prüfung auf die Datei `/usr/bin/docker` ist durch `command -v`
ersetzt — das Installationsskript legt `docker` je nach System auch unter
`/usr/local/bin` ab, und dann wäre Docker ein zweites Mal installiert worden.

### Warum der Webserver *nicht* neu gestartet wird

Ein `systemctl restart apache2` am Ende von `postroot.sh` wäre naheliegend und
wäre falsch: das Skript läuft **während** der Installation, und die
Installationsausgabe wird gerade über genau diesen Webserver angezeigt. Ein
Neustart mittendrin risse die Seite ab, und der Anwender sähe einen Abbruch
statt einer fertigen Installation. `REBOOT=true` wiederum erzwingt einen
kompletten Neustart für etwas, das auch ein Apache-Neustart erledigt.

Stattdessen: `postroot.sh` **prüft nach**, ob `loxberry` den Socket schon
erreicht, und sagt im Klartext, was zu tun ist. Und die Oberfläche erkennt den
Zustand selbst — dort, wo er auffällt, mit demselben Hinweis.

### Kleinere Korrekturen

- **`http://` war fest verdrahtet** in der Loxone-Vorlage. Wer seinen LoxBerry
  ausschließlich über HTTPS erreichbar gemacht hat, bekam eine Adresse, die es
  nicht gibt — der virtuelle Eingang blieb stumm, ohne dass man der Vorlage
  etwas ansieht. Jetzt richtet sich das Schema danach, wie die Seite gerade
  aufgerufen wurde.
- **`LBWeb::loglist_html()` entfernt.** Die Funktion listet Logdateien des
  LoxBerry-Log-SDK; dieses Plugin führt sein Protokoll als schlichte Textdatei.
  Die Liste blieb leer und stand als leeres Bedienelement über dem Text, den es
  darunter ohnehin gibt.
- `[ "$container" == "" ]` → `=` (portabel), und der doppelt verneinte Zweig ist
  zu `[ -n "$container" ]` geworden.

### Nicht zutreffend

Der gemeldete **Copy-Paste-Block aus dem Dashboard-Plugin** existiert nicht:
`grep` über das gesamte Plugin findet weder `db_lib.php` noch `db_test.php`
noch die zitierte Fehlermeldung. Die Zeilen 20–23 sind der reguläre Einbund des
LoxBerry-SDK. Ebenso ist die **Versionierung** tatsächlich stimmig — auch mein
eigener Anfangsverdacht wegen eines `ng-1.1.0` im Text hat sich nicht bestätigt:
das stand im erklärenden Kommentar zur Tag-Benennung, nicht in einer Adresse.

Die vorgeschlagene **Verschlankung von `dk_paths()`** auf reine
LoxBerry-Umgebungsvariablen ist nicht umgesetzt. Sie bringt keine Funktion und
kostet den Fall, in dem das Plugin aus dem ausgepackten Archiv heraus läuft —
den brauche ich zum Prüfen.

## Verhältnis zum Plugin „Docker"

Docker NG ist ein **eigenständiges Plugin**, kein Update des älteren
[Docker-Plugins von M. Miklis](https://github.com/michaelmiklis/loxberry-plugin-docker).
Es benutzt einen eigenen Ordner (`dockerng`) und eine eigene Kennung — beide
lassen sich **nebeneinander installieren**, und wer beim Original bleiben will,
behält es unverändert.

Der Weg dorthin ist nachlesbar: Die Änderungen wurden dem Originalautor zuerst
als Pull Request angeboten
([#8](https://github.com/michaelmiklis/loxberry-plugin-docker/pull/8)). Dort
teilte @blacksun80 mit, dass Michael Miklis weder Docker noch einen LoxBerry
weiter betreibt und kein eigenes Interesse mehr am Plugin hat — verbunden mit
der ausdrücklichen Einladung, eine „Next Gen"-Fassung für die
LoxBerry-Gemeinde bereitzustellen. Das ist dieses Repository.

**Der ursprüngliche Beitrag bleibt offen stehen**, damit nachvollziehbar
bleibt, woher die Änderungen stammen.

## Die drei Fallstricke bei Portainer

Alle drei kosten ohne Vorwissen einen Abend.

1. **Port 9000 blieb stumm.** Ab Portainer CE 2.19 lauscht ohne
   `--http-enabled` nichts mehr auf Port 9000. Der Container läuft, der Browser
   meldet nur „Verbindung abgelehnt" — das sieht aus wie eine fehlgeschlagene
   Installation. `postroot.sh` setzt das Kennzeichen und gibt zusätzlich Port
   9443 frei.

2. **Der Setup-Token steht nur im Containerprotokoll.** Ab 2.43 beziehungsweise
   2.39.4 verlangt die Ersteinrichtung einen Token, der nirgends angezeigt wird
   und **nach fünf Minuten verfällt**. Zwei Knöpfe holen ihn beziehungsweise
   starten den Container neu und holen einen frischen.

   Nebenbei: Portainer schreibt **farbig**. Zwischen `setup_token=` und dem Wert
   steht eine ANSI-Escape-Sequenz — ohne deren Entfernen findet kein Suchmuster
   den Token. Das Muster wurde gegen die tatsächliche Ausgabe geprüft, nicht
   gegen eine ausgedachte Beispielzeile: die wäre farblos gewesen.

3. **Portainer lässt sich nicht einbetten.** Die Oberfläche schickt
   `X-Frame-Options` und verweigert die Anzeige in einem Rahmen. Der Knopf
   öffnet deshalb ein eigenes Fenster.

## Installation ohne Fehler 100

Zwei Pakete sind aus der Paketliste entfernt:

* `software-properties-common` stammt aus der Ubuntu-Welt (liefert
  `add-apt-repository`) und ist unter Debian trixie in den aktivierten Quellen
  nicht vorhanden. `apt` bricht darüber mit Fehler 100 ab — obwohl das Paket
  für Docker gar nicht gebraucht wird.
* `apt-transport-https` ist seit apt 1.5 ein leeres Übergangspaket; HTTPS kann
  apt von Haus aus.

`get.docker.com` verlangt beides ohnehin nicht.

## Der Endpunkt für Loxone

    /plugins/dockerng/index.php?token=<TOKEN>&aktion=status

| Aufruf | Antwort |
|---|---|
| `aktion=status` | `DOCKERNG;OK=1;GESAMT=3;LAEUFT=3;GESTOPPT=0;AUSFALL=0;PAUSIERT=0;UNGESUND=0;FEHLT=0;SCHLEIFE=0;PORTAINER=1;ZAEHLER=42;PLATZFREI=4096;GRUND=-;C_portainer=1;H_portainer=2;TAKTALTER=12` |
| `aktion=container&name=…` | Zustand eines einzelnen Containers |
| `aktion=liste` | eine Zeile je Container |
| `aktion=roh` | vollständiger Zustand als JSON |

Je erkanntem Container steht zusätzlich eine eigene Stelle `C_<name>` in
derselben Zeile — damit lässt sich ein einzelner Container überwachen, ohne ein
zweites Mal abzufragen.

**Der Endpunkt ist rein lesend.** Er startet und stoppt nichts. Ein Endpunkt im
unangemeldeten Bereich, der Container anhalten kann, wäre eine Angriffsfläche
ohne Gegenwert — geschaltet wird in Portainer.

Das Merkwort wird beim ersten Öffnen der Oberfläche selbst erzeugt und mit
`hash_equals` verglichen, also in gleichbleibender Zeit. **Ohne gesetztes
Merkwort antwortet der Endpunkt mit 403** — auch lesend. Unbekannte Aktionen
und Containernamen, die nicht ins Muster passen, werden **abgewiesen und
benannt**, nicht stillschweigend zurechtgebogen: ein still gekürzter Name fände
den Container nicht und meldete „läuft nicht" — eine stille Falschaussage.

Die Bausteine der Baustein-Liste aus dem Reiter *Einbindung in Loxone* (37 Zeilen: alle Werte,
vier Meldungen, drei Status-Bausteine, ein einzeln überwachter Container) stehen fertig verbunden
auf der Seite „Docker NG“ im [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt),
einer gemeinsamen Projektdatei mit allen Plugin-Seiten und Vorlagen.

## MQTT

Seit 1.3.0 vorhanden, mit eigenem Reiter — und **ab Werk aus**. Veröffentlicht
wird im Minutentakt über den UDP-Eingang des MQTT-Gateways, das seit LoxBerry 3
Systembestandteil ist. MQTT tritt **nicht** an die Stelle des HTTP-Endpunkts,
es steht daneben.

Bis 1.2.4 stand an dieser Stelle die Begründung, Docker NG führe „keinen
Dienst, der zyklisch veröffentlichen könnte". Die Aussage stimmte, die
Begründung nicht — siehe *Neu in 1.3.0*.

**Ohne das Abo geschieht nichts:** im MQTT-Gateway muss der Vorsatz mit `/#`
abonniert sein. Der fehlende Eintrag ist der häufigste Grund, warum am
Miniserver nichts ankommt, und es gibt keine Fehlermeldung, die darauf hinweist.

## Aufbau

    webfrontend/htmlauth/index.php   Bedienoberflaeche, fuenf Reiter
    webfrontend/html/dk_lib.php      Pfade, Konfiguration, Sprache, Docker,
                                     Zustand, MQTT, Loxone-Vorlage
    webfrontend/html/index.php       Endpunkt fuer den Miniserver
    bin/dockerng_takt.php            Minutentakt: Herzschlag, Schleifen, Platz, MQTT
    bin/dk_vorgang.php               Hintergrundvorgang: Portainer-Abbild aktualisieren
    bin/healthcheck                  Anschluss an den LoxBerry-Healthcheck
    cron/cron.01min                  ruft den Minutentakt auf
    templates/lang/language_de.ini   Sprachdatei Deutsch
    templates/lang/language_en.ini   Sprachdatei Englisch
    templates/lang/help_de.ini       Hilfetexte Deutsch
    templates/lang/help_en.ini       Hilfetexte Englisch
    templates/help/help.html         Geruest fuer die Hilfe hinter dem Fragezeichen
    preupgrade.sh                    Konfiguration vor der Neuinstallation sichern
    postinstall.sh                   Ordner anlegen, Sicherung zurueckspielen
    postupgrade.sh                   nur beim Update: Cron und neue Schluessel pruefen
    postroot.sh                      Docker, Log-Rotation und Portainer einrichten
    uninstall/uninstall              Portainer entfernen, Geheimnisse wegraeumen
    dpkg/apt                         Paketliste
    plugin.cfg                       Fassung, Untergrenzen, Auto-Update
    release.cfg / prerelease.cfg     Adressen fuer das Auto-Update

Die Bibliothek liegt unter `html/` und nicht unter `htmlauth/`, weil der
Loxone-Endpunkt sie ebenfalls braucht. Eine zweite Kopie wäre die häufigste
Ursache dafür, dass zwei Dateien gleichen Namens auseinanderlaufen. Aus
demselben Grund laden auch `bin/dockerng_takt.php` und `bin/healthcheck` genau
diese eine Datei — über eine Kandidatenliste, weil der Weg von `bin/` dorthin
im entpackten Archiv ein anderer ist als im installierten Zustand.

Was in `data/plugins/<ordner>/zustand.json` steht, ist **neu erzeugbar**:
Herzschlag, Neustartzähler, Plattenbelegung. Deshalb liegt dort auch keine
Zweitschrift daneben — anders als bei der Konfiguration, in der das Merkwort
für den Endpunkt steht.

## Fassung 1.3.3 — der Stat-Zwischenspeicher
Die Protokollkappung (262 144 Byte) stand in
`webfrontend/html/dk_lib.php:1679`. PHP merkt sich aber die Antworten von
`stat()`: innerhalb **eines** Prozesses sieht `filesize()` die erste Größe
und danach nie wieder eine neue — `file_put_contents(…, FILE_APPEND)` macht
den Eintrag nicht ungültig. Die Kappung fällt dann still aus.

Gemessen am 29.08.2026, 20 000 Zeilen im selben Prozess:

| | ohne `clearstatcache` | mit |
|---|---|---|
| PHP 7.4.33 | 1 220 000 Byte, **nicht gekappt** | 220 332 Byte, gekappt |
| PHP 8.4.24 | 220 332 Byte, gekappt | 220 332 Byte, gekappt |

Die beiden PHP-Fassungen verhalten sich also verschieden — und LoxBerry 3.x
fährt 7.4. Wer nur unter 8.4 misst, sieht den Fehler nie. Folgen hatte das
hier nicht: die Aufrufer sind kurzlebig, und ein **frischer** Prozess kappt
richtig. Eine Funktion darf aber nicht davon abhängen, wer sie wie oft ruft.

Abhilfe: `clearstatcache(true, …)` **vor** dem Tor; der zweite Parameter
beschränkt das Leeren auf diese eine Datei. Dasselbe Muster tragen Robonect,
Saugroboter, SignalBot, Octopus, Sprachsteuerung und WärmepumpeCloud schon
länger — es ist am 29.08.2026 im ganzen Bestand nachgezogen worden.

## Lizenz

**Apache License 2.0** — siehe [LICENSE.md](LICENSE.md).

Dieses Plugin ist ein abgeleitetes Werk des Docker-Plugins von Michael Miklis
und steht deshalb weiterhin unter der Apache-Lizenz 2.0. Die Urheberangabe des
Originals bleibt unverändert; die vorgenommenen Änderungen sind in
[NOTICE](NOTICE) aufgeführt, wie es Abschnitt 4 der Lizenz verlangt.

Weder mit Docker Inc. noch mit Portainer.io verbunden.
