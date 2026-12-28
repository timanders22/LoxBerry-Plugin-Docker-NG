<?php
/**
 * Docker NG - gemeinsame Bibliothek
 *
 * Pfade, Konfiguration, Merkwort, Sprache, Docker- und Portainer-Zugriff
 * sowie die Loxone-Importvorlage.
 *
 * Sie liegt unter html/ und NICHT unter htmlauth/, weil der Loxone-Endpunkt
 * sie ebenfalls braucht. Die Oberflaeche laedt sie von dort - eine zweite
 * Kopie waere die haeufigste Ursache dafuer, dass zwei Dateien gleichen
 * Namens auseinanderlaufen.
 *
 * Alle Bezeichner tragen das Kuerzel dk_, weil LBWeb::lbheader() eigene globale
 * Variablen setzt und es sonst zu Namenskollisionen kommt.
 */

/* ---------------- Pfade ----------------
 *
 * Der Pluginordner wird NICHT fest verdrahtet, sondern aus dem Ablageort
 * abgeleitet. Der MD5-Schluessel in der plugindatabase.json haengt an
 * Autorenname, E-Mail und Plugin-Name - wer ihn fest einbaut, bricht bei jedem
 * Fork. Der Ordnername dagegen steht fest.
 */

/* Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.
 *
 * Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
 * config/plugins UND data/plugins enthaelt UND config/system/general.json
 * traegt (Regeln/06; seit 1.3.19, D9 - bis 1.3.18 genuegten config/plugins und
 * webfrontend, und ein fremder Baum mit diesen beiden Ordnern galt als LoxBerry). Das trifft die uebliche
 * Installation genauso wie eine an einem anderen Ort - und es trifft auch
 * den Fall, dass das Plugin noch als entpacktes Archiv daliegt (dann findet
 * es nichts und gibt einen Leerstring zurueck, was der Aufrufer ohnehin
 * abfangen muss).
 *
 * Der Name traegt kein Plugin-Kuerzel und ist deshalb abgesichert: zwei
 * Bibliotheken landen nie im selben Prozess, aber die Pruefung kostet nichts.
 */
if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/data/plugins')
                && is_file($d . '/config/system/general.json')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

/* Gemeinsame Sprachausgabe (Abschrift von Werkzeuge/gemeinsam/sprachausgabe.php, Nr. 36 b; seit 1.3.20 Stamm 1.2.1
 * mit weiteren Ausgabezielen, dk_mit_zielen(), Welle Mehrfach-Ziele). Liegt neben dieser Datei; die Datei schuetzt sich
 * selbst gegen doppeltes Laden. */
require_once __DIR__ . '/sprachausgabe.php';
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 1.3.33)

/* 1.3.29: Gemeinsames Sicherungsmodul (Abschrift von Werkzeuge/gemeinsam/sicherung.php, Auftrag des Hausherrn
 * 12.11.2026, Umbau dieser Linie 18.11.2026). Einstellungen sichern und zurueckspielen laufen darueber; diese Linie
 * uebergibt nur dk_sicherung_beschreibung(). Liegt neben dieser Datei und schuetzt sich gegen doppeltes Laden. */
require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 1.3.33, Regeln/07)
require_once __DIR__ . '/gesund.php';

function dk_paths()
{
    /* Gruppe 21 (1.3.19; D9, Entwurf 3.4, Bauart fer_paths() aus Ferien 1.2.28):
     *  - Wurzel = LBHOMEDIR (mit config/plugins und data/plugins), sonst lb_wurzel_ermitteln() (streng, mit
     *    config/system/general.json). Der Rueckfall /home/loxberry/loxberry ist gestrichen - so liegt kein LoxBerry.
     *  - Archivschutz: Pfade der Anlage nur, wenn diese Datei wirklich unter <wurzel>/webfrontend/html/plugins/<ordner>/
     *    liegt (installiert; Ordner = basename(__DIR__)) ODER LBHOMEDIR und ein gueltiges LBPPLUGINDIR ausdruecklich
     *    gesetzt sind (Pruefstaende, Freigabetor). Sonst Ersatzpfade unter <temp>/dockerng-archiv - bis 1.3.18 schrieb
     *    ein Takt aus einem entpackten Archiv unter <wurzel>/tmp in die Anlage (Pruefbericht, Probe d9).
     *  - Ein falscher Ordnername faellt nie still auf 'dockerng' zurueck (bis 1.3.18 :76-81).
     *  - Neu: 'general', 'mqtt_gedaechtnis' und 'abraeumen' NEBEN dem Datenordner (E1, E-E7: purge_installation
     *    loescht data/plugins/<ordner>/ bei jedem Upgrade), 'abraeumen_alt' (Ort bis 1.3.18, einmaliger Umzug),
     *    'neustart_sperre' (V3, E-E4), 'vorgangerr' (D21).
     * Ergebnis je Prozess gemerkt, Schluessel = LBHOMEDIR und LBPPLUGINDIR. Am Geraet aendert sich kein Pfad. */
    static $merk = array();
    $env_home = (string) getenv('LBHOMEDIR');
    $env_ordner = (string) getenv('LBPPLUGINDIR');
    $schluessel = $env_home . "\n" . $env_ordner;
    if (isset($merk[$schluessel])) { return $merk[$schluessel]; }
    $nie = array('', '.', '..', '/', 'html', 'htmlauth', 'bin', 'plugins', 'webfrontend');
    $env_home = rtrim($env_home, '/');
    $home_ok = ($env_home !== '' && is_dir($env_home . '/config/plugins') && is_dir($env_home . '/data/plugins'));
    $wurzel = $home_ok ? $env_home : lb_wurzel_ermitteln();
    $self = basename(__DIR__);
    $ausdruecklich = basename(rtrim($env_ordner, '/'));
    $ordner = '';
    if ($wurzel !== '') {
        $inst = @realpath($wurzel . '/webfrontend/html/plugins/' . $self);
        $hier = @realpath(__DIR__);
        if (!in_array($self, $nie, true) && $inst !== false && $hier !== false && $inst === $hier) {
            $ordner = $self;
        } elseif ($home_ok && !in_array($ausdruecklich, $nie, true)
                  && preg_match('/^[A-Za-z0-9_\-]{1,64}\z/', $ausdruecklich)) {
            $ordner = $ausdruecklich;
        }
    }
    if ($ordner !== '') {
        $home = $wurzel;
        $cfgdir = $home . '/config/plugins/' . $ordner;
        $logdir = $home . '/log/plugins/' . $ordner;
        $datadir = $home . '/data/plugins/' . $ordner;
        $neben = $home . '/data/plugins/' . $ordner;
        $general = $home . '/config/system/general.json';
    } else {
        /* Archivfall: nichts zeigt in eine Anlage. 'home' bleibt leer (dk_melden, dk_plugin_zuordnung und die
         * Hakenskripte fragen danach), die Sprachdateien sucht dk_t() dann im Archiv. */
        $a = sys_get_temp_dir() . '/dockerng-archiv';
        $home = '';
        $ordner = in_array($self, $nie, true) ? 'dockerng' : $self;
        $cfgdir = $a . '/config';
        $logdir = $a . '/log';
        $datadir = $a . '/data';
        $neben = $a . '/data';
        $general = '';
    }
    return $merk[$schluessel] = array(
        'home'      => $home,
        'plugin'    => $ordner,
        'config'    => $cfgdir . '/dockerng.json',
        'configdir' => $cfgdir,
        'sicherung' => $cfgdir . '.backup.json',
        'logdir'    => $logdir,
        'log'       => $logdir . '/dockerng.log',
        // Fehlerausgabe des Minutentakts, umgelenkt in cron/cron.01min.
        'cronerr'   => $logdir . '/cron.err',
        // D21 (1.3.19): Laufzeitfehler des Hintergrundvorgangs (bin/dk_vorgang.php).
        'vorgangerr' => $logdir . '/vorgang.err',
        'datadir'   => $datadir,
        'zustand'   => $datadir . '/zustand.json',
        // Upgrade-Marke (Entscheidung 1, I1): NEBEN dem Datenordner, sonst loescht purge_installation sie mit.
        // preupgrade.sh legt sie als Erstes an (Inhalt: Unix-Zeit), postinstall.sh raeumt sie ab. Die Befehlsbruecke
        // liest dieselbe Datei (bb_pfade_aus() 'marke') - nicht umbenennen (N10).
        'marke'       => $neben . '.upgrade_laeuft',
        // Zweitschrift des Einrichtungstokens von Portainer (I5), 0600, neben dem Konfigurationsordner.
        'setup_zweit' => $cfgdir . '.backup.setup_token',
        // Abodatei fuer das MQTT-Gateway V1 (M7). Das Gateway liest sie selbst.
        'abo'         => $cfgdir . '/mqtt_subscriptions.cfg',
        // Seit 1.3.19 NEBEN dem Datenordner (E1, E-E7): vorgemerkte Themen zum Abraeumen und das MQTT-Gedaechtnis
        // (zuletzt gemeldete Container, offene Abraeumungen) ueberstehen ein Upgrade.
        'abraeumen'   => $neben . '.mqtt_abraeumen.json',
        'abraeumen_alt' => $datadir . '/mqtt_abraeumen.json',
        'mqtt_gedaechtnis' => $neben . '.mqtt_gedaechtnis.json',
        // V3 (1.3.19, E-E4): Zeit des letzten Neustarts je Container (Name => Unix-Zeit).
        'neustart_sperre' => $datadir . '/neustart_sperre.json',
        'general'     => $general,
    );
}

/* ---------------- Konfiguration ---------------- */

/**
 * Vorgaben.
 *
 * ALLE in 1.3.0 hinzugekommenen Funktionen stehen ab Werk AUS (Ausnahme seit
 * 1.3.19: MQTT, E-E3 - nur fuer Neuinstallationen, siehe dk_uebergang()). Ein
 * Vorgabewert, der beim ersten Lauf ungefragt schaltet oder ungefragt ins
 * Netz geht, ist ein Fehler - wer aktualisiert, bekommt sonst Verhalten, um
 * das er nicht gebeten hat.
 *
 * 'wachliste' leer heisst: alle gefundenen Container. Das ist genau das
 * Verhalten bis 1.2.4 und damit die vertraegliche Vorgabe.
 */
function dk_vorgaben()
{
    return array(
        'portainer_port'   => 9000,
        // HTTPS-Port des eigenen Portainer (C12, neu in 1.3.9). postroot.sh
        // legt den Container mit beiden Ports an; bis dahin standen 9000
        // und 9443 fest im Skript.
        'portainer_https_port' => 9443,
        /* 'portainer_name' ENTFAELLT seit 1.3.9 (C1, Entscheidung 9). Den
         * eigenen Container erkennt das Plugin am Label, im Altbestand am
         * Namen portainer UND am Abbild portainer/portainer-*. Ein frei
         * einstellbarer Name hatte danach keinen Zweck mehr - er war nur
         * noch der Weg, auf dem ein fremder Container (gemessen: das
         * MG-Gateway) neu gestartet und bei der Deinstallation geloescht
         * wurde. dk_config_vervollstaendigen() nimmt ihn einmal aus der
         * Datei, mit Protokollzeile. */
        'aktionstoken'     => '',
        // A1 - Wachliste. Leer = alle Container.
        'wachliste'        => array(),
        /* C1 - MQTT ueber den LoxBerry-Gateway. SEIT 1.3.19 ab Werk AN (E-E3, Hausform): eine Neuinstallation
         * sendet mit dem ersten Takt. Eine Bestandsdatei traegt den Schluessel seit 1.3.6 und bleibt, wie sie ist;
         * eine Datei ohne ihn (Stand vor 1.3.0) bekommt ueber dk_uebergang() 0 - nicht diese Vorgabe. */
        'mqtt_aktiv'       => 1,
        'mqtt_praefix'     => 'dockerng',
        // B3 - Benachrichtigungszentrum von LoxBerry.
        'melden_aktiv'     => 0,
        // C2 - Neustartschleifen. Ab wie vielen Neustarts je Stunde?
        'schleife_grenze'  => 3,
        // D4 - Abbild-Aktualisierungen taeglich pruefen.
        'updates_aktiv'    => 0,
        // B2 - Warnschwelle fuer den freien Platz in MB. 0 = keine Meldung.
        'platz_grenze_mb'  => 512,
        // Nr. 36 b (Stufe 2): Ansage ueber die gemeinsame Sprachausgabe - ab Werk keine Ausgabeart
        // ('aus'); die Anlaesse sind an, wirken aber erst mit einer Ausgabeart.
        'ansage_docker'    => 1,
        'ansage_container' => 1,
        'ansage_platz'     => 1,
        'ansage_wieder'    => 1,
        'tts'              => ansage_vorgaben('aus'),
        // 1.3.33: Statusmeldungen an SignalBot (gemeinsames Modul meldung.php), ab Werk aus
        'meldung'          => meld_vorgaben(dk_meld_anlaesse(), dk_meld_haken_vorgabe()),
        'schaubild'        => schaubild_vorgaben(),
        /* Seit 1.3.19 (Entwurf 2.8). endpunkt_ein: der HTTP-Endpunkt (alter Weg) antwortet nur mit 1 - ab Werk 0,
         * eine Bestandsanlage bekommt beim Update 1 (dk_uebergang(), postupgrade.sh). befehle_mqtt_ein: Befehle aus
         * Loxone ueber die Befehlsbruecke annehmen; befehle_mqtt_steuern: der zweite Haken fuer den eingreifenden
         * Befehl "neustart" (Steuerfreigabe, E-E5); neustart_erlaubt: die Container, die Loxone neu starten darf
         * (nur Namen der ausdruecklichen Wachliste, E-E6). Alle ab Werk aus bzw. leer. */
        'endpunkt_ein'     => 0,
        'befehle_mqtt_ein' => 0,
        'befehle_mqtt_steuern' => 0,
        'neustart_erlaubt' => array(),
    );
}

function dk_json_lesen($pfad)
{
    if (!@is_file($pfad)) { return array(); }
    $roh = @file_get_contents($pfad);
    if ($roh === false || trim($roh) === '') { return array(); }
    $d = json_decode($roh, true);
    return is_array($d) ? $d : array();
}

/**
 * Unteilbar schreiben - und die Rechte gehoeren an das ANLEGEN, nicht hinterher.
 *
 * Bis 1.2.3 stand hier file_put_contents() und danach ein chmod. Damit lag die
 * Datei fuer die Dauer des Schreibens mit den Vorgaben der umask da - also
 * 0644 - und in ihr steht das Merkwort fuer den unangemeldeten Endpunkt.
 *
 * Der zweite, schwerere Grund ist der Abbruch mittendrin: file_put_contents
 * hinterlaesst dann eine halb geschriebene Datei. Genau die hat bis 1.2.3 die
 * Selbstheilung unten ausgehebelt (siehe dort). Ueber eine Nebendatei mit
 * anschliessendem rename() gibt es diesen Zwischenzustand nicht: entweder
 * steht die alte Fassung da oder die neue, nie eine halbe.
 *
 * Die Nebendatei traegt die Prozessnummer im Namen, sonst zerlegen zwei
 * gleichzeitige Schreiber einander die Nebendatei.
 */
function dk_json_schreiben($pfad, $daten, $rechte = 0600)
{
    $js = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($js === false) { return false; }
    return dk_datei_schreiben($pfad, $js, $rechte);
}

/**
 * Den eigentlichen Schreibweg teilen sich JSON und rohe Inhalte (C8): die
 * Selbstheilung schrieb bis 1.3.9 mit copy() und setzte die Rechte erst
 * danach - die Konfiguration mit dem Merkwort lag fuer diesen Moment mit den
 * Rechten der umask da. Jetzt gilt auch dort: Nebendatei mit Prozessnummer,
 * Rechte vor dem Inhalt, Laenge nachzaehlen, rename().
 */
function dk_datei_schreiben($pfad, $inhalt, $rechte = 0600)
{
    $inhalt = (string) $inhalt;
    $tmp = $pfad . '.tmp.' . getmypid();
    $fh = @fopen($tmp, 'c');
    if ($fh === false) { return false; }
    @chmod($tmp, $rechte);                       // schuetzen, BEVOR Inhalt hineinkommt
    // Gegen strlen() vergleichen, nicht gegen === false: eine kurze Schreibung
    // ist genauso kaputt wie gar keine.
    $ok = ftruncate($fh, 0) && (fwrite($fh, $inhalt) === strlen($inhalt));
    fflush($fh);
    fclose($fh);
    if (!$ok) { @unlink($tmp); return false; }
    if (!@rename($tmp, $pfad)) { @unlink($tmp); return false; }
    return true;
}

/** Taugt dieser Dateiinhalt als Konfiguration? Entscheidend ist das Merkwort. */
function dk_konfig_taugt($roh)
{
    if (!is_string($roh)) { return false; }
    $roh = trim($roh);
    if ($roh === '' || $roh === '{}') { return false; }
    $d = json_decode($roh, true);
    if (!is_array($d)) { return false; }
    /* is_string() ZUERST (C2, I6). Bis 1.3.9 stand hier
     * trim((string) $d['aktionstoken']): eine Liste wurde zur Zeichenkette
     * "Array", galt als Merkwort, und preupgrade.sh ueberschrieb damit die
     * gute Zweitschrift (in WSL gemessen, Installer-Pruefer Fall E3). */
    return isset($d['aktionstoken']) && is_string($d['aktionstoken'])
        && trim($d['aktionstoken']) !== '';
}

/* ==================================================================
 * Lade-Beanstandungen (1.3.33; Regeln/05, Sicherungsmodul 1.3.0)
 *
 * dk_config_normieren() bringt eine von Hand verbogene Datei fuer den Betrieb in ihre Grenzen und filtert Wach- und
 * Neustartliste. Das bleibt - aber jede solche Ersetzung wird gemeldet (Reiter Test rot, Seite gelb, einmal ins
 * Protokoll) und nie in die Datei zurueckgeschrieben.
 * ================================================================== */

/** Die rohen Werte der Konfigurationsdatei (ohne jede Normierung), null = keine lesbare Datei. Schreibt nichts. */
function dk_lade_roh()
{
    $p = dk_paths();
    clearstatcache(true, $p['config']);
    $roh = @is_file($p['config']) ? trim((string) @file_get_contents($p['config'])) : '';
    $d = ($roh !== '' && $roh[0] === '{') ? json_decode($roh, true) : null;
    return is_array($d) ? $d : null;
}

/** Der verwendete Stand mit dem Sprachblock, wie er im Betrieb gilt (ein ungueltiger als 'aus'). */
function dk_lade_verwendet($cfg = null)
{
    if (!is_array($cfg)) { $cfg = dk_config(); }
    if (is_array($cfg) && array_key_exists('tts', $cfg)) { $cfg['tts'] = dk_tts($cfg); }
    return $cfg;
}

/** Reiter Test: liegt das Entfernungsskript noch unter data/system/uninstall? array(1 ja | 0 fehlt | -1 nicht feststellbar, Satz). */
function dk_pruef_entfernen($home = null)
{
    $o = ($home === null ? dirname(dirname(dirname(dk_paths()['general']))) : (string) $home) . '/data/system/uninstall';
    $f = $o . '/dockerng';
    if (is_file($f)) { return array(1, sprintf(dk_t('TEST.A_ENTFERNEN_OK'), $f)); }
    if (!@is_dir($o) || !@is_readable($o)) { return array(-1, sprintf(dk_t('TEST.A_ENTFERNEN_UNLESBAR'), $o)); }
    return array(0, sprintf(dk_t('TEST.A_ENTFERNEN_FEHLT'), $f));
}

/** Die Lade-Beanstandungen: rohe Dateiwerte gegen den verwendeten Stand ($cfg, sonst dk_config()). */
function dk_lade_beanstandungen($cfg = null)
{
    $d = dk_lade_roh();
    if ($d === null) { return array(); }
    return sicherung_lade_beanstandungen(dk_sicherung_beschreibung(), $d, dk_lade_verwendet($cfg));
}

/** Vor dem Schreiben: jedes beanstandete Feld, das $cfg nicht geaendert hat, bekommt seinen Dateiwert zurueck.
 *  Gegen Wiedereintritt gesperrt: dk_config() kann beim ersten Lesen selbst schreiben (Heilung). */
function dk_lade_behalten(array $cfg)
{
    static $drin = false;
    if ($drin) { return $cfg; }
    $drin = true;
    $d = dk_lade_roh();
    if ($d !== null) {
        $v = dk_lade_verwendet();
        list($cfg, ) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(dk_sicherung_beschreibung(), $d, $v));
    }
    $drin = false;
    return $cfg;
}

/** Takt (dk_takt()): fehlende Einstellungen eintragen, dann die Lade-Beanstandungen einmal melden. */
function dk_dienst_pflege()
{
    $r = dk_config_vervollstaendigen();
    dk_lade_melden(dk_lade_beanstandungen());     // Kennung D
    return $r;
}

/** Einmal je Aenderung ins Protokoll (nur Namen und Gruende, nie Werte). */
function dk_lade_melden(array $beanst)
{
    $d = dk_paths()['datadir'];
    if ($d === '' || (!@is_dir($d) && !@mkdir($d, 0755, true))) { return; }
    if (sicherung_lade_melden_faellig($beanst, $d . '/lade_beanstandungen.merk')) {
        dk_log(sicherung_lade_protokollzeile($beanst));
    }
}

/* ---------------- Wertpruefung ----------------
 *
 * EINE Stelle fuer die Muster, die Formular, Sicherung, Endpunkt,
 * Oberflaeche und die Hakenskripte gemeinsam benutzen (C2, C6).
 * Jedes Muster endet mit \z, nicht mit $ - '$' liesse einen Zeilenumbruch
 * am Ende durch (Regeln/05).
 */

/** Containername nach dem Muster, das Docker selbst vergibt und annimmt. */
function dk_name_gueltig($n)
{
    return is_string($n) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}\z/', $n) === 1;
}

/** Ganze Zahl aus Formular oder Datei in [min, max], sonst null. Nie gerundet. */
function dk_ganzzahl($w, $min, $max)
{
    if (is_int($w)) {
        $n = $w;
    } elseif (is_string($w) && preg_match('/^[0-9]{1,9}\z/', $w)) {
        $n = (int) $w;
    } else {
        return null;
    }
    return ($n >= $min && $n <= $max) ? $n : null;
}

/** Schluessel, die eine fruehere Fassung schrieb und die keinen Zweck mehr haben. */
function dk_veraltete_schluessel()
{
    return array('portainer_name');
}

/**
 * Einen Wert der Sicherungsdatei pruefen - mit denselben Grenzen wie das
 * Formular (C2, Bauart E).
 * Rueckgabe array(ok, Normalform, Beschreibung des Mangels).
 */
function dk_wert_pruefen($k, $w)
{
    switch ($k) {
        case 'portainer_port':
            // Seit 1.3.9 legt postroot.sh den Container mit diesem Port an
            // (C12) - Ports unter 1024 sind dem System vorbehalten.
            $n = dk_ganzzahl($w, 1024, 65535);
            return array($n !== null, $n, dk_t('FEHLER.PORT'));
        case 'portainer_https_port':
            $n = dk_ganzzahl($w, 1024, 65535);
            return array($n !== null, $n, dk_t('FEHLER.PORT_HTTPS'));
        case 'aktionstoken':
            /* is_string ZUERST: eine Liste ist kein leeres Token und kein
             * "Array", sondern ein unzulaessiger Wert. Leer heisst "kein
             * Token gesichert" (Regeln/05, VolkswagenID 0.9.12) - das
             * entscheidet das Sicherungsmodul (Regel 3). Sonst mindestens zwoelf
             * Zeichen aus dem, was ohne Kodierung in eine Adresse passt:
             * dk_token_neu() erzeugt 24, und ein Wort wie "Array" darf nie
             * als Merkwort gelten. */
            if (!is_string($w)) {
                return array(false, null, dk_t('EINST.SICH_TOKEN_TYP'));
            }
            if ($w === '') { return array(true, '', ''); }
            $ok = preg_match('/^[A-Za-z0-9_.\-]{12,64}\z/', $w) === 1;
            return array($ok, $w, dk_t('EINST.SICH_TOKEN_FORM'));
        case 'wachliste':
            if (!is_array($w)) { return array(false, null, dk_t('FEHLER.NAME')); }
            $aus = array();
            foreach ($w as $n) {
                if (!dk_name_gueltig($n)) { return array(false, null, dk_t('FEHLER.NAME')); }
                if (!in_array($n, $aus, true)) { $aus[] = $n; }
            }
            return array(true, $aus, '');
        case 'neustart_erlaubt':
            // Seit 1.3.19 (V3): eine Liste von Containernamen wie die Wachliste.
            if (!is_array($w)) { return array(false, null, dk_t('FEHLER.NAME')); }
            $aus = array();
            foreach ($w as $n) {
                if (!dk_name_gueltig($n)) { return array(false, null, dk_t('FEHLER.NAME')); }
                if (!in_array($n, $aus, true)) { $aus[] = $n; }
            }
            return array(true, $aus, '');
        case 'endpunkt_ein':
        case 'befehle_mqtt_ein':
        case 'befehle_mqtt_steuern':
        case 'ansage_docker':
        case 'ansage_container':
        case 'ansage_platz':
        case 'ansage_wieder':
        case 'mqtt_aktiv':
        case 'melden_aktiv':
        case 'updates_aktiv':
            $ok = in_array($w, array(0, 1, '0', '1'), true);
            return array($ok, $ok ? (int) $w : null, dk_t('EINST.SICH_SCHALTER'));
        case 'mqtt_praefix':
            $ok = is_string($w) && preg_match('/^[A-Za-z0-9_\-]{1,32}\z/', $w) === 1;
            return array($ok, $w, dk_t('FEHLER.MQTT_PRAEFIX'));
        case 'schleife_grenze':
            $n = dk_ganzzahl($w, 1, 100);
            return array($n !== null, $n, dk_t('FEHLER.SCHLEIFE_GRENZE'));
        case 'platz_grenze_mb':
            $n = dk_ganzzahl($w, 0, 1048576);
            return array($n !== null, $n, dk_t('FEHLER.PLATZ_GRENZE'));
    }
    return array(false, null, '');
}

/* Der Zwischenspeicher liegt in einer eigenen Funktion, damit
 * dk_config_schreiben() ihn nachziehen kann.
 *
 * Bis 1.2.3 war es ein 'static' in dk_config() selbst. Nach dem Speichern
 * arbeitete deshalb jede Funktion, die dk_config() erneut aufrief, im selben
 * Aufruf mit dem ALTEN Stand weiter - dk_portainer_laeuft() fragte nach dem
 * alten Containernamen, waehrend das Eingabefeld darueber schon den neuen
 * zeigte. Die Seite widersprach sich genau in dem Moment, in dem der Anwender
 * pruefte, ob seine Aenderung gewirkt hat.
 */
function dk_config_speicher($neu = null)
{
    /* Seit 1.3.19 (N1): false setzt den Zwischenspeicher zurueck - fuer dk_config_neu() im dauerhaften Dienst der
     * Befehlsbruecke, der sonst mit dem Stand seines Starts weiterliefe. */
    static $cfg = null;
    if ($neu === false) { $cfg = null; return null; }
    if ($neu !== null) { $cfg = $neu; }
    return $cfg;
}

function dk_config_normieren($cfg)
{
    // Grenzen durchsetzen, statt Werte ungeprueft weiterzureichen.
    $cfg = array_merge(dk_vorgaben(), is_array($cfg) ? $cfg : array());
    $port = is_scalar($cfg['portainer_port']) ? (int) $cfg['portainer_port'] : 9000;
    $cfg['portainer_port'] = max(1, min(65535, $port));
    // C12: ein unbrauchbarer HTTPS-Port in der Datei gilt als nicht gesetzt.
    $sport = is_scalar($cfg['portainer_https_port']) ? (int) $cfg['portainer_https_port'] : 0;
    $cfg['portainer_https_port'] = ($sport >= 1 && $sport <= 65535) ? $sport : 9443;

    /* is_string statt (string) (C2). Bis 1.3.9 wurde eine Liste hier zu
     * "Array" - der Endpunkt nahm danach ?token=Array an, und das daraus
     * abgeleitete Formularmerkmal war fuer jeden ausrechenbar (gemessen unter
     * PHP 7.4, 8.4 und 8.5). Ein Nicht-Text gilt jetzt als "kein Token". */
    if (!is_string($cfg['aktionstoken'])) {
        dk_log_gebremst('token_kein_text', 'Das Aktionstoken in der Konfiguration ist keine '
            . 'Zeichenkette (' . gettype($cfg['aktionstoken']) . ') - es gilt als nicht gesetzt.');
        $cfg['aktionstoken'] = '';
    }

    /* Die Wachliste kommt aus einer Datei und ist damit fremdbestimmt: was
     * nicht ins Muster passt, faellt heraus - nicht zurechtgebogen, denn ein
     * gekuerzter Name faende den Container nicht und meldete "fehlt". */
    $wache = array();
    foreach ((is_array($cfg['wachliste']) ? $cfg['wachliste'] : array()) as $w) {
        if (dk_name_gueltig($w) && !in_array($w, $wache, true)) {
            $wache[] = $w;
        }
    }
    $cfg['wachliste'] = $wache;

    $cfg['mqtt_aktiv']    = !empty($cfg['mqtt_aktiv']) ? 1 : 0;
    $cfg['melden_aktiv']  = !empty($cfg['melden_aktiv']) ? 1 : 0;
    $cfg['updates_aktiv'] = !empty($cfg['updates_aktiv']) ? 1 : 0;
    // Seit 1.3.19: HTTP-Weg, Befehle aus Loxone, Steuerfreigabe (0/1).
    $cfg['endpunkt_ein']         = !empty($cfg['endpunkt_ein']) ? 1 : 0;
    $cfg['befehle_mqtt_ein']     = !empty($cfg['befehle_mqtt_ein']) ? 1 : 0;
    $cfg['befehle_mqtt_steuern'] = !empty($cfg['befehle_mqtt_steuern']) ? 1 : 0;
    /* Die Neustartliste (V3, E-E6) wie die Wachliste gesaeubert UND auf Namen der ausdruecklichen Wachliste
     * beschraenkt: ein Name, der nicht mehr ueberwacht wird, faellt heraus; leere Wachliste (= alle) heisst
     * keine Neustarts aus Loxone ("nie ohne Eintrag", Entscheidung 3). */
    $dk_ne = array();
    foreach ((is_array($cfg['neustart_erlaubt']) ? $cfg['neustart_erlaubt'] : array()) as $w) {
        if (dk_name_gueltig($w) && in_array($w, $cfg['wachliste'], true) && !in_array($w, $dk_ne, true)) {
            $dk_ne[] = $w;
        }
    }
    $cfg['neustart_erlaubt'] = $dk_ne;
    // Nr. 36 b: die Anlaesse der Ansage; der Block tts wird vor Gebrauch vervollstaendigt (dk_tts()).
    foreach (dk_ansage_anlaesse() as $dk_ak) { $cfg[$dk_ak] = !empty($cfg[$dk_ak]) ? 1 : 0; }
    if (!is_array($cfg['tts'])) { $cfg['tts'] = ansage_vorgaben('aus'); }

    /* Das MQTT-Praefix landet in Themen. Der Gateway ersetzt darin nur / und %
     * durch Unterstrich - Punkte bleiben stehen. Deshalb hier ein enges
     * Muster statt einer Ersetzung. */
    $prae = is_string($cfg['mqtt_praefix']) ? trim($cfg['mqtt_praefix']) : '';
    $cfg['mqtt_praefix'] = preg_match('/^[A-Za-z0-9_\-]{1,32}\z/', $prae) ? $prae : 'dockerng';

    $cfg['schleife_grenze'] = max(1, min(100, is_scalar($cfg['schleife_grenze']) ? (int) $cfg['schleife_grenze'] : 3));
    $cfg['platz_grenze_mb'] = max(0, min(1048576, is_scalar($cfg['platz_grenze_mb']) ? (int) $cfg['platz_grenze_mb'] : 512));

    // Veraltete Schluessel gehoeren nicht in den Arbeitsstand (C1).
    foreach (dk_veraltete_schluessel() as $k) { unset($cfg[$k]); }
    return $cfg;
}

function dk_config($heilen = true)
{
    $gemerkt = dk_config_speicher();
    if ($gemerkt !== null) { return $gemerkt; }
    $p = dk_paths();

    /* Selbstheilung. Der Konfigurationsordner eines Plugins ist beim
     * Neuinstallieren weg, bevor irgendein Skript des Plugins laeuft - und mit
     * ihm das Merkwort, das in den Adressen im Miniserver steckt. Der
     * virtuelle Eingang bekommt danach nur noch 403, ohne erkennbaren Anlass.
     *
     * Die Sicherung liegt deshalb NEBEN dem Ordner, nicht darin:
     *     config/plugins/<ordner>.backup.json   statt
     *     config/plugins/<ordner>/…
     * Ein Geschwister des Ordners uebersteht dessen Loeschung.
     *
     * BERICHTIGT in 1.2.4: entschieden wird nicht an der Form des Textes,
     * sondern daran, ob ein Merkwort darin steht (dk_konfig_taugt). Eine
     * beschaedigte Datei wird vor dem Ueberschreiben zur Seite gelegt.
     *
     * NEU in 1.3.9 (C8): $heilen = false fuer den UNANGEMELDETEN Endpunkt.
     * Er rief bis 1.3.9 dk_config() vor der Tokenpruefung - ein Aufruf mit
     * falschem Token legte die Konfiguration aus der Zweitschrift neu an
     * (gemessen: 403, danach dockerng.json 0600 und eine Protokollzeile).
     * Jetzt liest der Endpunkt die Zweitschrift nur, schreibt nichts und
     * protokolliert nichts; geheilt wird ueber die Oberflaeche und den
     * Minutentakt. Geschrieben wird ueber dk_datei_schreiben(), nicht mehr
     * ueber copy() - Rechte vor dem Inhalt.
     *
     * Die LAGE wird gemerkt, BEVOR geheilt wird (O4, Regeln/05): die
     * Pruefzeile im Reiter Test sah bis 1.3.9 nur die schon geheilte Datei.
     */
    $roh   = @is_file($p['config']) ? @file_get_contents($p['config']) : false;
    $roh   = is_string($roh) ? $roh : '';
    $taugt = dk_konfig_taugt($roh);
    $bkroh = @is_file($p['sicherung']) ? @file_get_contents($p['sicherung']) : false;
    $bkroh = is_string($bkroh) ? $bkroh : '';
    $bk_taugt = dk_konfig_taugt($bkroh);
    $leer  = (trim($roh) === '' || trim($roh) === '{}');

    if (!@is_file($p['config'])) { $lage = 'fehlt'; }
    elseif ($taugt)              { $lage = 'ok'; }
    elseif ($leer)               { $lage = 'leer'; }
    else                         { $lage = 'kaputt'; }

    $quelle = $roh;
    if (!$taugt && $bk_taugt) {
        $quelle = $bkroh;
        if (!$heilen) {
            $lage .= '_zweitschrift_gelesen';
        } else {
            if (!@is_dir($p['configdir'])) { @mkdir($p['configdir'], 0755, true); }
            // Beschaedigtes NICHT wegwerfen: darin koennen Einstellungen
            // stehen, die die Sicherung noch nicht kennt.
            if (!$leer) {
                $beiseite = $p['config'] . '.kaputt';
                if (dk_datei_schreiben($beiseite, $roh, 0600)) {
                    dk_log('Die Konfiguration war unbrauchbar (kein Merkwort lesbar). Sie liegt '
                        . 'zur Ansicht unter ' . $beiseite . '.');
                }
            }
            if (dk_datei_schreiben($p['config'], $bkroh, 0600)) {
                $lage .= '_geheilt';
                dk_log('Konfiguration aus der Sicherung ' . $p['sicherung']
                    . ' wiederhergestellt. Das Merkwort fuer den Endpunkt bleibt damit gueltig.');
            } else {
                $lage .= '_nicht_geheilt';
                dk_log_gebremst('heilen_schreiben', 'Die Konfiguration liess sich aus der Sicherung '
                    . 'nicht zurueckschreiben: ' . $p['config']);
            }
        }
    } elseif (!$taugt && !$leer) {
        $lage = 'kaputt_ohne_zweitschrift';
        if ($heilen) {
            // Kaputt UND keine brauchbare Sicherung. Dann wird gleich ein neues
            // Merkwort entstehen - das gehoert benannt, nicht verschwiegen.
            dk_log('Die Konfiguration ist unbrauchbar und es gibt keine verwertbare '
                . 'Sicherung. Es wird ein NEUES Merkwort erzeugt; alle Adressen im '
                . 'Miniserver muessen danach nachgezogen werden.');
        }
    }
    dk_konfig_lage($lage);

    $d = json_decode($quelle, true);
    // Seit 1.3.19: Bestandsdatei ohne endpunkt_ein -> 1, ohne mqtt_aktiv -> 0 (dk_uebergang()).
    $d = dk_uebergang(is_array($d) ? $d : array(), dk_konfig_taugt($quelle));
    $gemerkt = dk_config_normieren($d);
    dk_config_speicher($gemerkt);
    return $gemerkt;
}

/**
 * Die Lage der Konfiguration beim ERSTEN Lesen dieses Aufrufs (O4).
 * ok | fehlt | leer | kaputt | kaputt_ohne_zweitschrift, bei den ersten drei
 * ggf. mit _geheilt, _nicht_geheilt oder _zweitschrift_gelesen. Ein spaeteres
 * 'ok' ueberschreibt den ersten Stand nicht - ein geheilter Schaden ist kein
 * Nicht-Schaden (Regeln/05).
 */
function dk_konfig_lage($neu = null)
{
    static $lage = null;
    if ($neu !== null && $lage === null) { $lage = (string) $neu; }
    return $lage === null ? '' : $lage;
}

/**
 * Fehlende Einstellungen EINMAL mit ihrer Vorgabe in die Datei schreiben.
 *
 * Am Geraet gemessen (17.09.2026, 1.3.6): dockerng.json trug drei von zehn
 * Schluesseln - den Stand von vor 1.3.0. dk_config_normieren() ergaenzte die
 * uebrigen bei jedem Aufruf im Speicher, geschrieben wurden sie nie. Das
 * wirkt gleich und ist doch eine Annahme statt einer Auskunft: die Datei
 * sagt nicht, womit das Plugin arbeitet, und eine spaetere Aenderung einer
 * Vorgabe haette jede solche Anlage still mitgeaendert. Hausstandard
 * (Regeln/05): vervollstaendigen, nicht nur ergaenzen - einmal, mit
 * Protokollzeile, beim Dienststart. Der Dienst dieses Plugins ist der
 * Minutentakt; weil nur bei FEHLENDEN Schluesseln geschrieben wird, bleibt
 * es bei einem Schreibvorgang.
 *
 * Nur wenn die Datei ein Merkwort traegt. Eine fehlende oder beschaedigte
 * Konfiguration ist Sache der Selbstheilung in dk_config() - hier wird
 * nichts angelegt und nichts ueberdeckt.
 *
 * Geschrieben werden die Werte AUS DER DATEI, nicht die normierten: ein
 * Wert, den dk_config_normieren() beim Lesen begrenzt, bleibt in der Datei,
 * wie er ist - sonst wuerde er hier still ueberschrieben. Fremde Schluessel
 * bleiben ebenfalls stehen.
 *
 * Rueckgabe: Liste der eingetragenen Schluessel (leer = nichts zu tun).
 */
function dk_config_vervollstaendigen()
{
    $p = dk_paths();
    clearstatcache(true, $p['config']);
    $roh = @is_file($p['config']) ? @file_get_contents($p['config']) : false;
    if (!dk_konfig_taugt($roh)) { return array(); }
    $vorher = json_decode($roh, true);
    // Seit 1.3.19: dieselbe Lese-Regel wie dk_config() - sonst schriebe der erste Takt die Vorgabe
    // endpunkt_ein 0 in eine Bestandsdatei, und ihr HTTP-Endpunkt ginge still aus.
    $datei = dk_uebergang($vorher, true);
    /* BERICHTIGT in 1.3.28: gezaehlt wird gegen die Datei VOR der Uebergangsregel. Bis 1.3.27 setzte
     * dk_uebergang() endpunkt_ein und mqtt_aktiv vorher in den Speicher; fehlte nur einer der beiden, wurde
     * nichts geschrieben, und fehlten weitere, nannte die Protokollzeile die beiden nicht. Geschrieben wird
     * weiter der Wert der Uebergangsregel (endpunkt_ein 1, mqtt_aktiv 0), also das, womit das Plugin ohnehin
     * arbeitet. */
    $fehlend = array();
    foreach (dk_vorgaben() as $k => $w) {
        if (!array_key_exists($k, $vorher)) {
            if (!array_key_exists($k, $datei)) { $datei[$k] = $w; }
            $fehlend[] = $k;
        }
    }
    /* Veraltete Schluessel (C1: portainer_name) werden EINMAL aus der Datei
     * genommen - mit einer Zeile, die den alten Wert nennt. Stand dort ein
     * anderer Name als portainer, ist das die Stelle, an der der Anwender
     * erfaehrt, dass dieser Container nicht mehr angefasst wird. */
    $veraltet = array();
    foreach (dk_veraltete_schluessel() as $k) {
        if (array_key_exists($k, $datei)) {
            $veraltet[$k] = $datei[$k];
            unset($datei[$k]);
        }
    }
    if (!$fehlend && !$veraltet) { return array(); }
    if (!dk_config_schreiben($datei)) { return array(); }
    if ($fehlend) {
        dk_log(sprintf(dk_t('LOG.VERVOLLSTAENDIGT'), count($fehlend), implode(', ', $fehlend)));
    }
    foreach ($veraltet as $k => $w) {
        dk_log(sprintf(dk_t('LOG.VERALTET_ENTFERNT'), $k,
            is_string($w) ? $w : (string) json_encode($w)));
    }
    return array_merge($fehlend, array_keys($veraltet));
}

function dk_config_schreiben($cfg, $lade_behalten = true)
{
    $p = dk_paths();
    /* 1.3.33 (Lade-Beanstandungen, Regeln/05, Entscheidung des Hausherrn "Dateiwert behalten"): ein beim Laden
     * beanstandetes Feld, das der neue Stand nicht geaendert hat, behaelt seinen gespeicherten Wert. Nicht beim
     * Zurueckspielen und nicht beim Knopf "Angezeigte Werte uebernehmen" ($lade_behalten = false). */
    if ($lade_behalten && is_array($cfg)) { $cfg = dk_lade_behalten($cfg); }
    if (!@is_dir($p['configdir'])) { @mkdir($p['configdir'], 0755, true); }
    if (!dk_json_schreiben($p['config'], $cfg, 0600)) {
        dk_log('Die Konfiguration liess sich NICHT schreiben: ' . $p['config']);
        return false;
    }
    /* Sicherung mitziehen - aber NUR mit einem Merkwort darin.
     *
     * Sonst ueberschreibt ein Speichervorgang ohne Merkwort die letzte gute
     * Kopie. Die Sicherung ist die Rueckfallebene; sie darf nie schlechter
     * werden als das, was sie sichern soll. is_string statt (string): eine
     * Liste waere sonst "Array" geworden und mitgezogen worden (C2).
     */
    if (isset($cfg['aktionstoken']) && is_string($cfg['aktionstoken'])
        && trim($cfg['aktionstoken']) !== '') {
        if (!dk_json_schreiben($p['sicherung'], $cfg, 0600)) {
            dk_log('Die Zweitschrift liess sich nicht schreiben: ' . $p['sicherung']);
        }
    }
    // Den Zwischenspeicher nachziehen, sonst arbeitet der Rest dieses Aufrufs
    // mit dem alten Stand weiter.
    dk_config_speicher(dk_config_normieren($cfg));
    dk_log('Konfiguration gespeichert (Port '
        . (isset($cfg['portainer_port']) && is_scalar($cfg['portainer_port']) ? (int) $cfg['portainer_port'] : 0) . ').');
    // Das Abo fuer Gateway V1 folgt dem Praefix (M7).
    dk_abo_datei_nachfuehren();
    return true;
}

/* ---------------- Merkwort fuer den Endpunkt ----------------
 *
 * Wird beim ersten Oeffnen der Oberflaeche erzeugt und steckt danach in den
 * Adressen im Miniserver - deshalb nur auf ausdruecklichen Wunsch neu wuerfeln.
 */
function dk_token_neu($laenge = 24)
{
    $zeichen = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $aus = '';
    for ($i = 0; $i < $laenge; $i++) {
        $aus .= $zeichen[random_int(0, strlen($zeichen) - 1)];
    }
    return $aus;
}

/**
 * Das Merkwort, oder Leerstring.
 *
 * Bis 1.2.3 wurde der Rueckgabewert von dk_config_schreiben() verworfen und
 * das frisch gewuerfelte Merkwort trotzdem zurueckgegeben. Gehoerte der
 * Konfigurationsordner nach einer verunglueckten Installation root, dann zeigte
 * der Reiter Test dauerhaft "Merkwort gesetzt, 24 Zeichen" - waehrend auf
 * Platte keines stand, der Endpunkt folgerichtig 403 lieferte und bei JEDEM
 * Seitenaufruf ein anderes Merkwort angezeigt wurde. Der Anwender jagte einem
 * Wert nach, den es nicht gab.
 *
 * Jetzt heisst Leerstring: es gibt keines, und die Oberflaeche sagt das.
 */
/* ---------------- Merkmal gegen fremde Formulare (CSRF) ----------------
 *
 * htmlauth/ schuetzt gegen den unangemeldeten Aufruf - NICHT dagegen, dass der
 * Browser eines angemeldeten Bedieners ein Formular abschickt, das auf einer
 * fremden Seite steht. Die HTTP-Basic-Anmeldung von LoxBerry schickt der
 * Browser bei einem seitenfremden POST automatisch mit; SameSite greift dabei
 * nicht.
 *
 * Was damit bis 1.3.0 moeglich war: eine beliebige fremde Seite konnte
 * 'speichern=1&token_neu=1' absetzen. Danach bekamen saemtliche virtuellen
 * Eingaenge im Miniserver HTTP 403, die Ueberwachung war tot - ohne jede
 * Rueckmeldung. Ueber 'log_leeren=1' liess sich gleich die Spur wegraeumen.
 * Der Angreifer sieht die Antwort nicht, er braucht sie aber auch nicht.
 *
 * Das Merkmal wird aus dem Aktionstoken ABGELEITET, nicht gespeichert: es gibt
 * damit keinen zweiten Wert, der verlorengehen oder auseinanderlaufen kann,
 * und es wechselt automatisch mit, wenn das Merkwort neu gewuerfelt wird.
 */
function dk_formtoken()
{
    $cfg = dk_config();
    $t = trim((string) $cfg['aktionstoken']);
    // Fail closed: ohne Aktionstoken gibt es kein Merkmal. Ein aus dem
    // Leerstring abgeleiteter Wert waere fuer jeden ausrechenbar und damit
    // kein Schutz, sondern nur die Behauptung eines Schutzes.
    if ($t === '') { return ''; }
    return hash_hmac('sha256', 'formular-v1', $t);
}

function dk_token()
{
    $cfg = dk_config();
    if (trim($cfg['aktionstoken']) === '') {
        $cfg['aktionstoken'] = dk_token_neu();
        if (!dk_config_schreiben($cfg)) {
            return '';
        }
    }
    return (string) dk_config()['aktionstoken'];
}

/* ---------------- Sprache ----------------
 *
 * Englisch ist die Rueckfallebene, nicht Deutsch: wer eine dritte Sprache
 * eingestellt hat, versteht eher Englisch. Die Datei wird zweistufig gesucht,
 * damit derselbe Block im installierten Plugin UND im entpackten Archiv traegt.
 */
function dk_sprache()
{
    $sprache = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $sprache = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $sprache = getenv('LBLANG');
    }
    $sprache = strtolower(substr((string) $sprache, 0, 2));
    return in_array($sprache, array('de', 'en'), true) ? $sprache : 'en';
}

function dk_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        $p = dk_paths();
        $pfad = $p['home'] . '/templates/plugins/' . $p['plugin'] . '/lang';
        if (!@is_dir($pfad)) {
            // Archivfall: drei Ebenen ueber dieser Bibliothek liegt die Wurzel.
            $pfad = dirname(dirname(dirname(__FILE__))) . '/templates/lang';
        }
        $texte = @parse_ini_file($pfad . '/language_' . dk_sprache() . '.ini', true, INI_SCANNER_RAW);
        if (!is_array($texte)) { $texte = array(); }
        $rueck = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
        if (is_array($rueck)) { $texte = array_replace_recursive($rueck, $texte); }
    }
    list($a, $s) = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$a][$s]) ? $texte[$a][$s] : $schluessel;
}

function dk_e($wert)
{
    return htmlspecialchars((string) $wert, ENT_QUOTES, 'UTF-8');
}

/* ==================================================================
 * Docker
 *
 * Ein Befehl wird hier NIE mit shell_exec und 2>/dev/null abgesetzt.
 *
 * Der Grund ist der wichtigste Fehler, den dieses Plugin haben kann: nach
 * der Installation steht loxberry zwar in der Gruppe docker, aber der
 * bereits laufende Webserver hat diese Gruppe noch nicht - Linux zieht
 * Gruppen fuer laufende Prozesse nicht nach. 'docker ps' scheitert dann mit
 *
 *     permission denied while trying to connect to the Docker daemon socket
 *
 * und Rueckgabewert 1. Mit 2>/dev/null kam davon nichts an: shell_exec gab
 * einen leeren String zurueck, die Liste war leer, und das Plugin meldete an
 * Loxone in aller Ruhe '0 Container' - waehrend Portainer daneben lief.
 *
 * Eine falsche Null ist schlimmer als eine Fehlermeldung. Deshalb laeuft
 * alles ueber dk_ausfuehren(): Rueckgabewert und Fehlerausgabe werden
 * mitgenommen und ausgewertet.
 * ================================================================== */

/**
 * Einen Befehl ausfuehren und ALLES mitnehmen.
 * Rueckgabe: array(ausgabe, fehlertext, rueckgabewert)
 */
function dk_ausfuehren($befehl, $sekunden = null, $mit_frist = true)
{
    $aus = array();
    $code = 0;
    /* ZEITGRENZE (C3). Bis 1.3.9 lief jeder docker-Aufruf ohne Frist. Hing
     * der Docker-Dienst, hing der Minutentakt mit, hielt die Cron-Sperre, und
     * jeder weitere Takt ging still (gemessen: nach 8 s lebte der Takt noch,
     * der Zaehler stand); jeder Abruf des Miniservers band einen
     * Apache-Arbeiter ohne Ende. Jetzt steht 'timeout -k 2 <n>' vor jedem
     * docker-Aufruf, n setzt der Einstieg (dk_zeitgrenze). Gibt es kein
     * timeout (etwa ein Pruefrechner), laeuft der Befehl wie bisher. */
    if ($mit_frist && strncmp($befehl, 'docker ', 7) === 0) {
        $befehl = dk_zeitvorsatz($sekunden) . $befehl;
    }
    // Die Fehlerausgabe kommt in eine eigene Datei, damit sie sich von der
    // Nutzausgabe trennen laesst - '2>&1' vermischte beides, und dann steht
    // eine Fehlermeldung mitten in der Containerliste.
    $fehlerdatei = tempnam(sys_get_temp_dir(), 'dkng');
    if ($fehlerdatei === false) {
        @exec($befehl . ' 2>/dev/null', $aus, $code);
        return array(implode("\n", $aus), '', (int) $code);
    }
    @exec($befehl . ' 2>' . escapeshellarg($fehlerdatei), $aus, $code);
    $fehler = trim((string) @file_get_contents($fehlerdatei));
    @unlink($fehlerdatei);
    return array(implode("\n", $aus), $fehler, (int) $code);
}

/**
 * Frist fuer docker-Aufrufe in Sekunden (C3). Der Einstieg setzt sie:
 * Endpunkt 8 s (der Miniserver fragt alle 60 s), Minutentakt 30 s,
 * Oberflaeche 15 s, Hakenskripte ueber bin/dk_eigen.php 30 s.
 */
function dk_zeitgrenze($neu = null)
{
    static $s = 20;
    if ($neu !== null) { $s = max(1, min(900, (int) $neu)); }
    return $s;
}

/** 'timeout -k 2 <n> ' vor einem Befehl, oder Leerstring ohne timeout. */
function dk_zeitvorsatz($sekunden = null)
{
    static $bin = null;
    if ($bin === null) {
        $bin = '';
        $a = array();
        $rc = 1;
        @exec('command -v timeout 2>/dev/null', $a, $rc);
        $k = trim(implode('', $a));
        if ($rc === 0 && substr($k, -8) === '/timeout') { $bin = $k; }
    }
    if ($bin === '') { return ''; }
    $n = ($sekunden === null) ? dk_zeitgrenze() : max(1, (int) $sekunden);
    return escapeshellarg($bin) . ' -k 2 ' . $n . ' ';
}

/** Rueckgabewert von timeout: 124 abgelaufen, 137 nach -k getoetet. */
function dk_zeitueberschreitung($code)
{
    return $code === 124 || $code === 137;
}

/**
 * Warum klappt der Zugriff auf Docker nicht?
 *
 * Rueckgabe: array(ok, grund, meldung). 'grund' ist ein kurzes Merkwort fuer
 * den Miniserver, 'meldung' der Klartext fuer die Oberflaeche.
 */
function dk_zustand($frisch = false)
{
    static $z = null;
    if ($frisch) { $z = null; }
    if ($z !== null) {
        return $z;
    }
    /* Die Klartexte stehen seit 1.3.9 in den Sprachdateien (O7, [GRUND]);
     * die Kennung in $z[1] bleibt, sie steht in der Antwortzeile an Loxone. */
    if (dk_bin() === '') {
        $z = array(0, 'KEIN_DOCKER', dk_t('GRUND.KEIN_DOCKER'));
        return $z;
    }
    list($aus, $fehler, $code) = dk_ausfuehren('docker ps --format "{{.Names}}"');
    if ($code === 0) {
        $z = array(1, '', '');
        return $z;
    }
    if (dk_zeitueberschreitung($code)) {
        $z = array(0, 'ZEITUEBERSCHREITUNG', sprintf(dk_t('GRUND.ZEITUEBERSCHREITUNG'), dk_zeitgrenze()));
        dk_log_gebremst('zustand_zeitueberschreitung', 'Docker antwortet nicht in der Frist ('
            . dk_zeitgrenze() . ' s, Rueckgabewert ' . $code . ').');
        return $z;
    }
    $t = strtolower($fehler);
    if (strpos($t, 'permission denied') !== false || strpos($t, 'connect: permission') !== false) {
        $z = array(0, 'KEINE_RECHTE', dk_t('GRUND.KEINE_RECHTE'));
        return $z;
    }
    if (strpos($t, 'cannot connect to the docker daemon') !== false
        || strpos($t, 'is the docker daemon running') !== false) {
        $z = array(0, 'DIENST_AUS', dk_t('GRUND.DIENST_AUS'));
        return $z;
    }
    $z = array(0, 'FEHLER', $fehler !== '' ? $fehler
               : sprintf(dk_t('GRUND.FEHLER_OHNE_TEXT'), $code));
    // Gebremst, weil diese Stelle bei jedem Seitenaufruf und jedem
    // Endpunktabruf durchlaufen wird - ungebremst waere die Logdatei nach
    // einer Stunde Dauerstoerung unlesbar.
    dk_log_gebremst('zustand_' . strtolower($z[1]),
        'Docker antwortet nicht (' . $z[1] . '): ' . $z[2]);
    return $z;
}

/** Pfad zum docker-Programm, oder Leerstring. */
function dk_bin()
{
    static $pfad = null;
    if ($pfad === null) {
        list($aus, $fehler, $code) = dk_ausfuehren('command -v docker');
        $pfad = ($code === 0) ? trim($aus) : '';
    }
    return $pfad;
}

function dk_version()
{
    static $v = null;
    if ($v !== null) { return $v; }
    if (dk_bin() === '') { $v = ''; return $v; }
    list($aus, $fehler, $code) = dk_ausfuehren('docker --version');
    $v = trim($code === 0 ? $aus : $fehler);
    return $v;
}

/**
 * Laeuft dieser Container wirklich?
 *
 * Bis 1.2.3 stand hier stripos($status, 'Up') === 0. Docker gibt einen
 * pausierten Container aber als "Up 4 minutes (Paused)" aus - der Test schlug
 * an, und ein per SIGSTOP eingefrorener Container meldete nach Loxone "laeuft".
 * Wer in Portainer das MQTT-Gateway pausiert, bekam von der Ueberwachung, die
 * genau dafuer gebaut wurde, kein Wort.
 *
 * Massgeblich ist deshalb {{.State}}: created, running, paused, restarting,
 * exited, removing, dead. Der Platzhalter fehlt in sehr alten Docker-Fassungen;
 * dann bleibt die Textauswertung als Rueckfallebene - diesmal aber MIT dem
 * Ausschluss von (Paused).
 */
function dk_zustand_ableiten($state, $status)
{
    $s = strtolower(trim((string) $state));
    if ($s !== '') {
        return $s;
    }
    if (stripos($status, 'Up') === 0) {
        return stripos($status, '(Paused)') !== false ? 'paused' : 'running';
    }
    if (stripos($status, 'Restarting') === 0) { return 'restarting'; }
    if (stripos($status, 'Created')    === 0) { return 'created'; }
    if (stripos($status, 'Dead')       === 0) { return 'dead'; }
    if (stripos($status, 'Removal')    === 0) { return 'removing'; }
    return 'exited';
}

/**
 * Planmaessig beendet oder Stoerung?
 *
 * Ein Sicherungscontainer, der nachts laeuft und mit Code 0 endet, steht
 * danach dauerhaft in der Zaehlung 'gestoppt'. Der im Reiter "Einbindung in
 * Loxone" empfohlene Schwellwertschalter "Ein ab 1" schlaegt dadurch vom
 * ersten Tag an dauerhaft an - und weil der Benachrichtigungs-Baustein nur
 * beim Wechsel von Aus auf Ein sendet, verschluckt diese Dauerstoerung
 * anschliessend ALLE anderen Meldungen an demselben ODER. Die Anleitung warnt
 * vor genau diesem Mechanismus und lief mit ihrem eigenen ersten Baustein
 * hinein.
 *
 * 'Exited (0)' und 'Created' sind deshalb keine Stoerung.
 */
function dk_ist_ausfall($zustand, $status)
{
    if ($zustand === 'running' || $zustand === 'created') { return 0; }
    if ($zustand === 'exited' && preg_match('/Exited \(0\)/i', (string) $status)) { return 0; }
    return 1;
}

/**
 * Liste aller Container.
 *
 * Getrennt wird an Tabulatoren, nicht an Leerzeichen: Abbildnamen und
 * Zustandstexte enthalten selbst welche ("Up 3 hours (healthy)").
 *
 * Gemerkt, weil die Liste je Seitenaufbau bis 1.2.3 zweimal geholt wurde
 * (dk_zaehlung und dk_portainer_laeuft). Das kostete nicht nur einen zweiten
 * Prozessstart, sondern lieferte zwei verschiedene Momentaufnahmen: wurde
 * Portainer dazwischen angehalten, zeigte die Tabelle "Up" und die Kachel
 * daneben "gestoppt".
 */
function dk_container($frisch = false)
{
    static $liste = null;
    if ($frisch) { $liste = null; }
    if ($liste !== null) { return $liste; }
    if (dk_bin() === '') { return array(); }
    // Die gemerkte Antwort (C3): wer frisch fragen will, hat vorher
    // dk_zustand(true) gerufen - ein zweites Nachfragen kostete bei
    // haengendem Docker eine zweite volle Frist.
    list($ok) = dk_zustand();
    if (!$ok) {
        // Nicht so tun, als gaebe es keine Container. Wer hier eine leere
        // Liste bekommt, soll sie an dk_zustand() halten.
        return array();
    }
    // X-5 (Verbesserungsbau 30.09.2026): {{.Labels}} als siebtes Feld -
    // welches Plugin den Container angelegt hat (dk_plugin_zuordnung).
    list($roh, $fehler, $code) = dk_ausfuehren(
        "docker ps -a --format '{{.Names}}\t{{.Image}}\t{{.Status}}\t{{.State}}\t{{.HealthStatus}}\t{{.Ports}}\t{{.Labels}}'");
    if ($code !== 0) {
        return array();
    }
    $liste = array();
    foreach (explode("\n", trim($roh)) as $zeile) {
        if (trim($zeile) === '') { continue; }
        $t = explode("\t", $zeile);
        if (count($t) < 3) { continue; }
        $zustand = dk_zustand_ableiten(isset($t[3]) ? $t[3] : '', $t[2]);
        $liste[] = array(
            'name'      => $t[0],
            'image'     => $t[1],
            'status'    => $t[2],
            'zustand'   => $zustand,
            'laeuft'    => $zustand === 'running' ? 1 : 0,
            'ausfall'   => dk_ist_ausfall($zustand, $t[2]),
            'gesund'    => dk_gesundheit_ableiten(isset($t[4]) ? $t[4] : '', $t[2]),
            // C11: die Portspalte, wie docker ps sie schreibt; zerlegt wird
            // erst bei der Anzeige (dk_ports_zerlegen).
            'ports'     => isset($t[5]) ? trim($t[5]) : '',
            // X-5: Labels de.loxberry.plugin.folder und .name; null = mehrdeutig.
            'lb_ordner' => dk_label_wert(isset($t[6]) ? $t[6] : '', 'de.loxberry.plugin.folder'),
            'lb_name'   => dk_label_wert(isset($t[6]) ? $t[6] : '', 'de.loxberry.plugin.name'),
        );
    }
    // Autostart und Neustartzaehler stehen nur in 'docker inspect' - ein
    // einziger weiterer Aufruf fuer ALLE Container, nicht einer je Container.
    // D13 (1.3.19): mit $frisch - bis 1.3.18 kamen Autostart, Neustarts und OOM aus dem alten Stand.
    $d = dk_details($frisch);
    foreach ($liste as $i => $c) {
        $x = isset($d[$c['name']]) ? $d[$c['name']] : array();
        $liste[$i]['autostart']  = isset($x['autostart']) ? $x['autostart'] : -1;
        $liste[$i]['neustarts']  = isset($x['neustarts']) ? $x['neustarts'] : -1;
        $liste[$i]['seit']       = isset($x['seit']) ? $x['seit'] : 0;
        $liste[$i]['endecode']   = isset($x['endecode']) ? $x['endecode'] : -1;
        $liste[$i]['oom']        = isset($x['oom']) ? $x['oom'] : 0;
    }
    return $liste;
}

/**
 * Den Wert eines Labels aus der Spalte {{.Labels}} von docker ps
 * ("k=v,k=v", Reihenfolge beliebig). '' = nicht gesetzt, null = der
 * Schluessel steht mehr als einmal da (ein fremder Wert mit Komma) - dann
 * wird nichts behauptet. (X-5, Verbesserungsbau 30.09.2026)
 */
function dk_label_wert($roh, $schluessel)
{
    $treffer = array();
    foreach (explode(',', trim((string) $roh)) as $teil) {
        if (strpos($teil, $schluessel . '=') === 0) {
            $treffer[] = substr($teil, strlen($schluessel) + 1);
        }
    }
    if (count($treffer) > 1) { return null; }
    return $treffer ? $treffer[0] : '';
}

/**
 * Zu welchem Plugin gehoert ein Container? (X-5)
 * Rueckgabe array(ordner, name, urteil) mit urteil
 *   KEINS    kein Label de.loxberry.plugin.folder
 *   DIESES   dieses Plugin (Docker NG selbst)
 *   DA       ein Plugin, dessen Ordner es auf diesem LoxBerry gibt
 *   VERWAIST ein Plugin, dessen Ordner es nicht mehr gibt - nur Hinweis
 *   UNKLAR   nicht pruefbar (mehrdeutiges Label, unbrauchbarer Ordnername,
 *            kein LoxBerry-Baum)
 * Installiert heisst: config/plugins/<o>, bin/plugins/<o> oder
 * webfrontend/htmlauth/plugins/<o> ist da. Die legt der Installer fuer jedes
 * Plugin an, und die Deinstallation raeumt sie ab.
 */
function dk_plugin_zuordnung($c)
{
    $o = array_key_exists('lb_ordner', $c) ? $c['lb_ordner'] : '';
    $n = (isset($c['lb_name']) && is_string($c['lb_name'])) ? $c['lb_name'] : '';
    if ($o === '') { return array('', $n, 'KEINS'); }
    if (!is_string($o) || !preg_match('/^[A-Za-z0-9_-]{1,64}\z/', $o)) {
        return array(is_string($o) ? $o : '?', $n, 'UNKLAR');
    }
    $p = dk_paths();
    if ($o === $p['plugin']) { return array($o, $n, 'DIESES'); }
    if ($p['home'] === '' || !@is_dir($p['home'] . '/config/plugins')) { return array($o, $n, 'UNKLAR'); }
    foreach (array('/config/plugins/', '/bin/plugins/', '/webfrontend/htmlauth/plugins/') as $u) {
        if (@is_dir($p['home'] . $u . $o)) { return array($o, $n, 'DA'); }
    }
    return array($o, $n, 'VERWAIST');
}

/** Die Zelle "Plugin" der Containeruebersicht, fertig maskiert (X-5). */
function dk_plugin_html($c)
{
    /* V1 (1.3.19, Entscheidung 3): bei DA mit Oberflaechen-Ordner (htmlauth) ist der Ordnername ein Link auf die
     * Plugin-Seite, im selben Fenster. Der Ordnername ist gegen ^[A-Za-z0-9_-]{1,64} geprueft (dk_plugin_zuordnung)
     * und wird trotzdem maskiert; eine andere fremde Eingabe kommt nicht in die Adresse. */
    list($o, $n, $u) = dk_plugin_zuordnung($c);
    if ($u === 'KEINS') { return '&ndash;'; }
    $t = '<span class="sm-mono">' . dk_e($o) . '</span>';
    if ($u === 'DA') {
        $p = dk_paths();
        if ($p['home'] !== '' && @is_dir($p['home'] . '/webfrontend/htmlauth/plugins/' . $o)) {
            $t = '<a href="/admin/plugins/' . dk_e(rawurlencode($o)) . '/index.php"><span class="sm-mono">' . dk_e($o) . '</span></a>';
        }
    }
    if ($n !== '' && $n !== $o) { $t .= ' (' . dk_e($n) . ')'; }
    if ($u === 'DIESES') { return $t . '<br><span class="sm-hilfe">' . dk_e(dk_t('EINST.PLUGIN_DIESES')) . '</span>'; }
    if ($u === 'VERWAIST') { return $t . '<br><span class="sm-aus">' . dk_e(dk_t('EINST.PLUGIN_FEHLT')) . '</span>'; }
    if ($u === 'UNKLAR') { return $t . '<br><span class="sm-hilfe">' . dk_e(dk_t('EINST.PLUGIN_UNKLAR')) . '</span>'; }
    return $t;
}

/**
 * Gesundheit eines Containers.
 *
 * 0 = kein Healthcheck eingerichtet, 1 = startet gerade, 2 = gesund,
 * 3 = ungesund.
 *
 * Ein Container, der laeuft, aber seinen eigenen Healthcheck nicht besteht,
 * war bis 1.2.4 nicht von einem gesunden zu unterscheiden - LAEUFT=1, fertig.
 * Genau das ist aber der Fall, den die Anleitung als Zweck des Plugins nennt:
 * "das Gateway, das die Auto- oder Wetterdaten liefert. Das faellt sonst erst
 * auf, wenn die Werte tagelang alt sind."
 *
 * {{.HealthStatus}} liefert das ohne zweiten Aufruf. Fehlt der Platzhalter in
 * einer sehr alten Docker-Fassung, bleibt der Zustandstext als Rueckfallebene:
 * er traegt die Angabe in Klammern mit ("Up 3 hours (unhealthy)").
 *
 * NICHT benutzt wird 'docker inspect {{.State.Health.Status}}' ohne
 * {{if .State.Health}}-Waechter: das bricht mit einem Vorlagenfehler ab, wenn
 * gar kein Healthcheck definiert ist, und liefert keinen Leerstring.
 */
function dk_gesundheit_ableiten($feld, $status)
{
    $f = strtolower(trim((string) $feld));
    if ($f === '') {
        if (stripos($status, '(unhealthy)') !== false)       { return 3; }
        if (stripos($status, '(healthy)') !== false)         { return 2; }
        if (stripos($status, '(health: starting)') !== false) { return 1; }
        return 0;
    }
    if ($f === 'unhealthy') { return 3; }
    if ($f === 'healthy')   { return 2; }
    if ($f === 'starting')  { return 1; }
    return 0;                       // 'none' und alles Unbekannte
}

/**
 * 1.3.26: Zeitangabe aus docker inspect (State.StartedAt) als Unix-Zeit, false wenn unlesbar. Docker schreibt bis zu
 * neun Nachkommastellen ("2026-11-07T21:46:20.707384631Z", Endnullen fallen weg); strtotime() von PHP 7.4 - der
 * Fassung von LoxBerry 3.0 bis 4.0 - liefert bei neun Stellen false, bei acht und weniger nicht; PHP 8.4 rechnet beides
 * (am Geraet und unter 7.4.33/8.4.27 gemessen 10.11.2026, Bauart wie Audioserver NG 0.9.8).
 * Die Bruchteile der Sekunde zaehlen hier nicht.
 */
function dk_docker_zeit($s)
{
    if (!is_string($s) || $s === '' || strpos($s, '0001-01-01') === 0) {
        return false;   // Docker meldet einen nie gestarteten Container als 0001-01-01T00:00:00Z
    }
    $t = strtotime(preg_replace('/(\d{2}:\d{2}:\d{2})\.\d+/', '$1', $s));
    return ($t !== false && $t > 0) ? $t : false;
}

/**
 * Einmal 'docker inspect' fuer ALLE Container.
 *
 * Rueckgabe: array(name => array(autostart, neustarts, seit, endecode, oom)).
 *
 * autostart: 1 = kommt nach einem Neustart des LoxBerry von selbst wieder
 * (RestartPolicy always/unless-stopped/on-failure), 0 = nicht, -1 = unbekannt.
 * Das ist der klassische Stolperstein: ein Container mit 'no' ist nach einem
 * Stromausfall fort, und niemand sieht es der Oberflaeche an.
 *
 * seit: Unixzeit des letzten Starts.
 *
 * Die Feldtrennung geschieht mit '|', weil docker inspect --format keine
 * Tabulatoren durchreicht. Namen und Zahlen enthalten kein '|'.
 */
function dk_details($frisch = false)
{
    static $d = null;
    if ($frisch) { $d = null; }
    if ($d !== null) { return $d; }
    $d = array();
    if (dk_bin() === '') { return $d; }
    list($ok) = dk_zustand();
    if (!$ok) { return $d; }

    $vorlage = '{{.Name}}|{{.HostConfig.RestartPolicy.Name}}|{{.RestartCount}}'
             . '|{{.State.StartedAt}}|{{.State.ExitCode}}|{{.State.OOMKilled}}';
    // Beide Glieder der Pfeife bekommen die Frist (C3).
    $v = dk_zeitvorsatz();
    list($roh, $fehler, $code) = dk_ausfuehren(
        $v . 'docker ps -aq | ' . $v . 'xargs -r docker inspect --format ' . escapeshellarg($vorlage),
        null, false);
    if ($code !== 0 || trim($roh) === '') { return $d; }

    foreach (explode("\n", trim($roh)) as $zeile) {
        $t = explode('|', trim($zeile));
        if (count($t) < 6) { continue; }
        $name = ltrim($t[0], '/');          // docker inspect stellt einen / voran
        $pol  = strtolower(trim($t[1]));
        $seit = dk_docker_zeit($t[3]);
        $d[$name] = array(
            'autostart' => $pol === '' ? -1
                           : (in_array($pol, array('always', 'unless-stopped', 'on-failure'), true) ? 1 : 0),
            'neustarts' => (int) $t[2],
            'seit'      => $seit === false ? 0 : $seit,
            'endecode'  => (int) $t[4],
            'oom'       => strtolower(trim($t[5])) === 'true' ? 1 : 0,
        );
    }
    return $d;
}

/**
 * Die Wachliste: welche Container sollen ueberwacht werden?
 *
 * Bis 1.2.4 wurde je GEFUNDENEM Container eine Stelle C_<name> erzeugt. Wurde
 * ein Container geloescht oder umbenannt, verschwand seine Stelle ersatzlos
 * aus der Antwort - die Befehlserkennung des virtuellen Eingangs fand ihr
 * Muster nicht mehr, und der Eingang behielt seinen LETZTEN Wert, also 1. Der
 * Miniserver meldete damit auf Dauer "laeuft" fuer einen Container, den es
 * nicht mehr gibt. Das ist dieselbe stille Falschaussage, gegen die dieses
 * Plugin in 1.1.0 angetreten ist, nur an anderer Stelle.
 *
 * Mit einer Wachliste wird ueber den SOLL-Bestand gezaehlt, nicht ueber den
 * Ist-Bestand. Ein fehlender Container bekommt -1 statt gar nichts.
 *
 * Leere Wachliste = alle gefundenen Container. Das ist das Verhalten bis
 * 1.2.4, und wer nichts einstellt, bekommt es unveraendert.
 */
function dk_wachliste()
{
    $cfg = dk_config();
    $w = (array) $cfg['wachliste'];
    if (!$w) {
        $w = array();
        foreach (dk_container() as $c) { $w[] = $c['name']; }
    }
    return $w;
}

function dk_zaehlung($frisch = false)
{
    return dk_zaehlung_aus(dk_container($frisch));
}

/** Die Zaehlung ueber eine vorliegende Containerliste (Docker selbst oder der Stand aus zustand.json). */
function dk_zaehlung_aus(array $alle)
{
    $nach = array();
    foreach ($alle as $c) { $nach[$c['name']] = $c; }

    $lauf = 0; $paus = 0; $stoer = 0; $ungesund = 0;
    foreach ($alle as $c) {
        $lauf  += $c['laeuft'];
        $stoer += $c['ausfall'];
        if ($c['zustand'] === 'paused') { $paus++; }
        if ($c['gesund'] === 3) { $ungesund++; }
    }

    /* Wachliste getrennt auswerten: ueberwacht wird der SOLL-Bestand.
     * 'wache' traegt je Eintrag -1 (nicht vorhanden), 0 (da, laeuft nicht)
     * oder 1 (laeuft). */
    $wache = array(); $fehlt = 0; $wache_ausfall = 0;
    foreach (dk_config()['wachliste'] ?: array_keys($nach) as $name) {
        if (!isset($nach[$name])) {
            $wache[$name] = -1;
            $fehlt++;
            $wache_ausfall++;
            continue;
        }
        $wache[$name] = $nach[$name]['laeuft'];
        $wache_ausfall += $nach[$name]['ausfall'];
    }

    // Neustartschleifen kommen aus dem Minutentakt (data/zustand.json) - eine
    // Momentaufnahme kann sie gar nicht sehen.
    $z = dk_zustandsdatei();
    $schleife = isset($z['schleife']) ? (int) $z['schleife'] : 0;

    return array('gesamt' => count($alle), 'laeuft' => $lauf,
                 'gestoppt' => count($alle) - $lauf, 'pausiert' => $paus,
                 'ausfall' => $stoer, 'ungesund' => $ungesund,
                 'fehlt' => $fehlt, 'schleife' => $schleife,
                 'schleife_namen' => isset($z['schleife_namen']) && is_array($z['schleife_namen']) ? $z['schleife_namen'] : null,
                 'wache' => $wache, 'wache_ausfall' => $wache_ausfall,
                 'liste' => $alle);
}

/* ==================================================================
 * Zustand ueber die Zeit
 *
 * Alles hier braucht ZWEI Momentaufnahmen und kann deshalb nicht aus einem
 * Seitenaufruf entstehen: der Herzschlag, die Erkennung von Neustartschleifen
 * und die (teure) Plattenbelegung. Fortgeschrieben wird das im Minutentakt
 * (cron/cron.01min -> bin/dockerng_takt.php); Oberflaeche und Endpunkt LESEN
 * die Datei nur.
 *
 * Der Endpunkt schreibt bewusst NICHT selbst: er wird vom Miniserver im
 * Sechzigsekundentakt abgerufen, und jede Schreibung ist ein Schreibvorgang
 * auf der Speicherkarte.
 * ================================================================== */

/** Der Stand des Minutentakts. $takt = true nur im Takt selbst: er liest auch den Ersatz (meld_merker_lesen()). */
function dk_zustandsdatei($frisch = false, $takt = false)
{
    static $z = null;
    if ($frisch) { $z = null; }
    if ($z !== null) { return $z; }
    $f = dk_paths()['zustand'];
    $z = $takt ? json_decode(meld_merker_lesen($f), true) : dk_json_lesen($f);
    if (!is_array($z)) { $z = array(); }
    return $z;
}

/** Rueckgabe wie meld_merker_schreiben(): 'daten', 'ersatz' oder ''. */
function dk_zustandsdatei_schreiben($daten)
{
    $p = dk_paths();
    if (!@is_dir($p['datadir'])) { @mkdir($p['datadir'], 0755, true); }
    $js = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $wo = $js === false ? '' : meld_merker_schreiben($p['zustand'], $js);
    if ($wo !== 'daten') {
        dk_log_gebremst('zustand_schreiben', sprintf(dk_t('LOG.ZUSTAND_NICHT_GESCHRIEBEN'), $p['zustand']));
    }
    return $wo;
}

/**
 * Wie alt ist der Zustand? Sekunden, oder -1 wenn es ihn nicht gibt.
 *
 * Das beantwortet die Frage, die eine Momentaufnahme nicht beantworten kann:
 * laeuft der Minutentakt ueberhaupt noch? Eine Prozessnummer beantwortet das
 * nicht - ein Prozess kann dastehen und nichts mehr tun.
 */
function dk_zustand_alter()
{
    $z = dk_zustandsdatei();
    $ts = isset($z['zeit']) ? (int) $z['zeit'] : 0;
    return $ts > 0 ? max(0, time() - $ts) : -1;
}

/**
 * Die Altersgrenze des Minutentakts (C4, Entscheidung 4): dreimal der Takt
 * von 60 s. EINE Stelle fuer den Endpunkt, bin/healthcheck, die
 * MQTT-Themenliste, den Befund und den Reiter Test. Bis 1.3.9 standen dort
 * 300 s (Endpunkt), 300 s (Healthcheck) und 180 s (Reiter Test) nebeneinander.
 */
function dk_takt_grenze()
{
    return 180;
}

/** Ist der Stand aus dem Minutentakt jung genug, um ihn weiterzugeben? */
function dk_takt_frisch()
{
    $a = dk_zustand_alter();
    return $a >= 0 && $a <= dk_takt_grenze();
}

/* ---------------- Plattenbelegung ----------------
 *
 * Der einzige Punkt in diesem Plugin, der einen LoxBerry unbootbar machen
 * kann. 'docker system df' laeuft Verzeichnisse ab und ist auf einer
 * Speicherkarte spuerbar langsam - deshalb NUR aus dem Minutentakt, und auch
 * dort nur alle 15 Minuten.
 */
function dk_platz_messen()
{
    $aus = array('images_mb' => -1, 'freigebbar_mb' => -1, 'frei_mb' => -1);

    /* Der freie Platz auf der Partition wird ZUERST gemessen und unabhaengig
     * von Docker: er braucht kein docker, und gerade wenn Docker nicht
     * ansprechbar ist, will man wissen, ob die Karte voll ist. Bis zum
     * Probelauf am 22.08.2026 stand diese Messung hinter zwei vorzeitigen
     * Ruecksprungen und lieferte in genau dem Fall -1, in dem sie am meisten
     * gebraucht wird. */
    $ziel = @is_dir('/var/lib/docker') ? '/var/lib/docker' : dk_paths()['home'];
    $frei = @disk_free_space($ziel);
    if ($frei !== false) { $aus['frei_mb'] = (int) round($frei / 1048576); }

    if (dk_bin() === '') { return $aus; }
    list($ok) = dk_zustand();
    if (!$ok) { return $aus; }

    // Eigene Frist: 'docker system df' laeuft Verzeichnisse ab (C3).
    list($roh, $fehler, $code) = dk_ausfuehren('docker system df --format ' . escapeshellarg('{{json .}}'), 60);
    if ($code === 0 && trim($roh) !== '') {
        $bytes = 0; $freigebbar = 0;
        foreach (explode("\n", trim($roh)) as $zeile) {
            $d = json_decode(trim($zeile), true);
            if (!is_array($d)) { continue; }
            $bytes      += dk_groesse_in_bytes(isset($d['Size']) ? $d['Size'] : '0');
            $freigebbar += dk_groesse_in_bytes(isset($d['Reclaimable']) ? $d['Reclaimable'] : '0');
        }
        $aus['images_mb']     = (int) round($bytes / 1048576);
        $aus['freigebbar_mb'] = (int) round($freigebbar / 1048576);
    }
    return $aus;
}

/** "1.234GB", "512.3MB", "0B" -> Bytes. Docker schreibt Groessen als Text. */
function dk_groesse_in_bytes($text)
{
    $t = trim((string) $text);
    if ($t === '' || $t === '0' || $t === '0B') { return 0; }
    if (!preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([KMGTP]?)i?B?$/i', $t, $tr)) { return 0; }
    $faktor = array('' => 1, 'K' => 1024, 'M' => 1048576,
                    'G' => 1073741824, 'T' => 1099511627776, 'P' => 1125899906842624);
    $e = strtoupper($tr[2]);
    return (float) $tr[1] * (isset($faktor[$e]) ? $faktor[$e] : 1);
}

/* ---------------- MQTT ----------------
 *
 * Der Hausweg, uebernommen aus ACTiKamera: eine UDP-Zeile an den UDP-Eingang
 * des MQTT-Gateways, das seit LoxBerry 3 Systembestandteil ist. Kein
 * phpMQTT, kein socket_create() - Letzteres steckt in einer Erweiterung, die
 * nicht garantiert geladen ist, und ihr Fehlen ist KEIN abfangbarer Fehler,
 * sondern ein fataler. Im Cron sieht den niemand.
 *
 * Dieser Teil VEROEFFENTLICHT nur. Seit 1.3.19 (V3) gibt es EINEN Befehl aus
 * Loxone - den Neustart eines freigegebenen Containers - und er kommt nicht
 * hier an, sondern ueber die gemeinsame Befehlsbruecke 1.0.1 (bin/
 * befehlsbruecke.php, Zuordnung bin/befehle_zuordnung.php): zwei Haken ab
 * Werk aus, Neustartliste, fester Broker-Schutz, Sperre je Container.
 */
function dk_mqtt_lage()
{
    /* 'fassung' seit 1.3.4. Sie entscheidet, was der Anwender ueberhaupt
     * tun muss: unter V1 jedes Thema von Hand eintragen, ab V2 erscheint
     * die Themengruppe von selbst in den Subscriptions. 0 heisst NICHT
     * feststellbar - und das ist etwas anderes als Fassung 1. */
    $aus = array('gefunden' => false, 'udpport' => 0, 'autostart' => false,
                 'fassung' => 0);
    $f = dk_paths()['home'] . '/config/system/general.json';
    if (!@is_file($f)) { return $aus; }
    $d = json_decode((string) @file_get_contents($f), true);
    if (!is_array($d) || !isset($d['Mqtt'])) { return $aus; }
    $aus['gefunden'] = true;
    $aus['udpport'] = isset($d['Mqtt']['Udpinport']) ? (int) $d['Mqtt']['Udpinport'] : 0;
    // 'Gatewayautostart' ist der richtige Schluessel. 'Brokerhost' ist immer
    // gesetzt und beantwortet die Frage nicht.
    $aus['autostart'] = gesund_autostart(isset($d['Mqtt']['Gatewayautostart']) ? $d['Mqtt']['Gatewayautostart'] : null);
    $aus['fassung'] = isset($d['Mqtt']['Gatewayversion'])
        ? (int) $d['Mqtt']['Gatewayversion'] : 0;
    return $aus;
}

function dk_mqtt_wert($v)
{
    return trim(preg_replace('/ {2,}/', ' ',
        str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v)));
}

/** Rueckgabe: Zahl der wirklich abgesetzten Meldungen. 0 = nichts ging hinaus. */
function dk_mqtt($werte, $alt = array(), $erzwingen = false)
{
    $aus = array('gesendet' => 0, 'gescheitert' => 0, 'uebersprungen' => 0, 'letzte' => array());
    $cfg = dk_config();
    if (empty($cfg['mqtt_aktiv'])) { return $aus; }
    $lage = dk_mqtt_lage();
    dk_praefix_haus_melden($cfg);   // 1.3.33: Praefix im gemeinsamen Bereich? melden, nicht anhalten
    if (!$lage['udpport']) {
        dk_log_gebremst('mqtt_kein_port',
            'MQTT ist eingeschaltet, aber der LoxBerry nennt keinen UDP-Eingang '
            . 'fuer das MQTT-Gateway. Unter System, MQTT Gateway einrichten.');
        $aus['gescheitert'] = count($werte);
        return $aus;
    }
    $s = @stream_socket_client('udp://127.0.0.1:' . $lage['udpport'], $eno, $estr, 2);
    if (!$s) {
        dk_log_gebremst('mqtt_kein_socket',
            'MQTT: UDP-Eingang ' . $lage['udpport'] . ' nicht erreichbar (' . $estr . ')');
        $aus['gescheitert'] = count($werte);
        return $aus;
    }
    $prae = $cfg['mqtt_praefix'];
    $letzte = (isset($alt['letzte']) && is_array($alt['letzte'])) ? $alt['letzte'] : array();
    $leben = dk_mqtt_lebenszeichen();
    $jetzt = time();
    $erster = true;
    foreach ((array) $werte as $k => $v) {
        $wert = dk_mqtt_wert($v);
        $retain = dk_mqtt_retain_eintrag($k) === 1;
        if ($wert === '') {
            // Eine leere Nutzlast gibt es nur zum Abraeumen (M4). Ein leerer
            // Zustand geht als '-' hinaus (Entscheidung 5), ein leerer
            // Messwert gar nicht.
            if (!$retain) { $aus['uebersprungen']++; continue; }
            $wert = '-';
        }
        /* Sendelast (M6): ein unveraenderter Wert geht hoechstens alle zehn
         * Minuten erneut hinaus - so heilt ein verlorenes Datagramm spaetestens
         * dann. Das Lebenszeichen geht in JEDEM Takt hinaus. */
        $vorher = (isset($letzte[$k]) && is_array($letzte[$k]) && count($letzte[$k]) === 2) ? $letzte[$k] : null;
        if (!$erzwingen && !in_array($k, $leben, true) && $vorher !== null
            && (string) $vorher[0] === $wert && ($jetzt - (int) $vorher[1]) < 600) {
            $aus['letzte'][$k] = $vorher;
            $aus['uebersprungen']++;
            continue;
        }
        // Eine kurze Pause zwischen den Datagrammen (M6, Bauart Bewaesserung
        // 0.9.35): der UDP-Eingang des Gateways verwirft Stoesse.
        if (!$erster) { usleep(5000); }
        $erster = false;
        $zeile = ($retain ? 'retain ' : 'publish ') . $prae . '/' . $k . ' ' . $wert;
        // "Gesendet" heisst: an den UDP-Eingang abgesetzt - nicht "angekommen"
        // (Regeln/07). Nur bei vollstaendiger Schreibung merkt sich das
        // Gedaechtnis den Wert; sonst geht er im naechsten Takt wieder hinaus.
        if (@fwrite($s, $zeile) === strlen($zeile)) {
            $aus['gesendet']++;
            $aus['letzte'][$k] = array($wert, $jetzt);
        } else {
            $aus['gescheitert']++;
        }
    }
    fclose($s);
    return $aus;
}

/**
 * Die Retain-Tabelle (M1, Entscheidung 3) - EINE Quelle fuer den Sender und
 * die Spalte "zurueckbehalten" der Themenliste im Reiter MQTT.
 *
 * Zurueckbehalten: die Zustaende der Container und die Zaehlungen daraus.
 * Fluechtig: das Lebenszeichen (ok, zaehler, ts) - eine Aussage des Dienstes
 * ueber sich selbst, nie retained (Regeln/07, 17. und 19.09.2026) - und die
 * Messwerte mit Zeitbezug (Neustarts der letzten Stunde, Plattenplatz).
 * Ein Thema ohne Eintrag geht fluechtig hinaus. '*' steht fuer genau einen
 * Themenabschnitt (den Containernamen).
 */
function dk_mqtt_retain_tabelle()
{
    return array(
        'status/ok'             => 0,
        'status/zaehler'        => 0,
        'status/ts'             => 0,
        'status/gesamt'         => 1,
        'status/laeuft'         => 1,
        'status/gestoppt'       => 1,
        'status/ausfall'        => 1,
        'status/pausiert'       => 1,
        'status/ungesund'       => 1,
        'status/fehlt'          => 1,
        'status/portainer'      => 1,
        'status/schleife'       => 0,
        'platte/images_mb'      => 0,
        'platte/freigebbar_mb'  => 0,
        'platte/frei_mb'        => 0,
        'container/*/laeuft'    => 1,
        'container/*/gesund'    => 1,
        'container/*/stand'     => 1,
        // V2 (1.3.19): letzte Beendigung durch den Kernel wegen Speichermangel, 0/1, -1 ohne Aussage.
        'container/*/oom'       => 1,
    );
}

/** Eintrag der Tabelle fuer ein Thema: 1 retained, 0 fluechtig, -1 kein Eintrag. */
function dk_mqtt_retain_eintrag($thema)
{
    $t = dk_mqtt_retain_tabelle();
    if (isset($t[$thema])) { return (int) $t[$thema]; }
    foreach ($t as $muster => $r) {
        if (strpos($muster, '*') === false) { continue; }
        $re = '#^' . str_replace('\*', '[^/]+', preg_quote($muster, '#')) . '\z#';
        if (preg_match($re, (string) $thema)) { return (int) $r; }
    }
    return -1;
}

/** Das Lebenszeichen: geht in jedem Takt hinaus, am Aenderungsfilter vorbei. */
function dk_mqtt_lebenszeichen()
{
    return array('status/ok', 'status/zaehler', 'status/ts');
}

/** Der MQTT-Teil des Minutentakts - seit 1.3.19 beschrieben in der Funktion (Entwurf 2.3/2.4). */
function dk_mqtt_takt($alt, $ok, $z)
{
    /* Der MQTT-Teil des Minutentakts (M1-M6; seit 1.3.19 nach Entwurf 2.3/2.4).
     *  - Vorgemerktes Abraeumen (Praefixwechsel, MQTT aus, Zurueckspielen) zuerst - auch bei MQTT aus.
     *  - MQTT aus: das Gedaechtnis BLEIBT (D18; bis 1.3.18 kam ein leeres zurueck, und die zuletzt gemeldeten
     *    Container waren fuer Praefixwechsel und Deinstallation vergessen).
     *  - Themen nach der -1-Regel (dk_mqtt_themen() mit den zuletzt gemeldeten Containern aus dem Gedaechtnis).
     *  - Verschwindet ein Container bzw. wird er abgewaehlt (nur bei antwortendem Docker), wird er abgeraeumt:
     *    kurze TCP-Sitzung mit Ruecklesen (dk_mqtt_weg_abraeumen()), danach der Fehlwert fluechtig ueber UDP.
     * In zustand.json bleibt unter 'mqtt': Praefix, Aenderungsfilter ('letzte') und der letzte Versand; die Namen
     * stehen im Gedaechtnis NEBEN dem Datenordner (E1). */
    $cfg = dk_config();
    dk_mqtt_abraeumen_offen();
    if (empty($cfg['mqtt_aktiv'])) { return is_array($alt) ? $alt : array(); }
    $prae = $cfg['mqtt_praefix'];
    $gleich = is_array($alt) && isset($alt['praefix']) && $alt['praefix'] === $prae;
    $g = dk_mqtt_gedaechtnis();
    if ($g['praefix'] !== $prae) {
        // Ein anderes Praefix: die alten Themen hat die Oberflaeche zum Abraeumen vorgemerkt; hier beginnt es neu.
        $g = array('praefix' => $prae, 'container' => array(), 'weg' => array(), 'zeit' => 0);
    }
    $vorher = $g['container'];
    $werte = dk_mqtt_themen($vorher);
    $gemeldet = $vorher;
    if ($ok) {
        $gemeldet = array_values(array_map('strval', array_keys($z['wache'])));
        foreach ($vorher as $n) {
            if (!in_array($n, $gemeldet, true) && !isset($g['weg'][$n])) {
                $g['weg'][$n] = array('versuche' => 0, 'zeit' => 0);
            }
        }
        // Ist ein vorgemerkter Container wieder da, wird er nicht abgeraeumt.
        foreach (array_keys($g['weg']) as $n) {
            if (in_array((string) $n, $gemeldet, true)) { unset($g['weg'][$n]); }
        }
    }
    $erg = dk_mqtt($werte, $gleich ? $alt : array());
    $letzte = $erg['letzte'];
    if ($g['weg']) {
        $g = dk_mqtt_weg_abraeumen($g, $prae);
        // Abgeraeumte bzw. vorgemerkte Themen aus dem Aenderungsfilter: kommt der Container wieder, geht er sofort.
        foreach (array_keys($letzte) as $t) {
            if (preg_match('#^container/([^/]+)/#', (string) $t, $m)) {
                foreach (array_keys($g['weg']) as $n) {
                    if (dk_container_abschnitt($n) === $m[1]) { unset($letzte[$t]); }
                }
            }
        }
    }
    $g['container'] = array_values(array_unique(array_filter($gemeldet, 'is_string')));
    dk_mqtt_gedaechtnis_schreiben($g);
    return array(
        'praefix'   => $prae,
        'letzte'    => $letzte,
        'versand'   => array('zeit' => time(), 'gesendet' => $erg['gesendet'],
                             'gescheitert' => $erg['gescheitert'], 'uebersprungen' => $erg['uebersprungen']),
    );
}

/** Die retained Themen, die dieses Plugin unter dem Praefix gefuehrt haben kann (seit 1.3.19 mit D11). */
function dk_mqtt_eigene_retained($praefix)
{
    /* Die retained Themen, die dieses Plugin unter dem Praefix gefuehrt haben kann. Seit 1.3.19 (D11): dazu die
     * Container der Wachliste, die Namen aus dem Gedaechtnis (gemeldet und vorgemerkt) und - antwortet Docker in
     * der Frist - die aktuellen Container (leere Wachliste = alle: die Wachliste allein reicht nicht). Je Name die
     * vier Containerthemen (laeuft, gesund, stand, oom). */
    $themen = array();
    $namen = array();
    $zd = dk_zustandsdatei();
    $m = (isset($zd['mqtt']) && is_array($zd['mqtt'])) ? $zd['mqtt'] : array();
    if (isset($m['praefix']) && $m['praefix'] === $praefix) {
        foreach ((isset($m['letzte']) && is_array($m['letzte'])) ? array_keys($m['letzte']) : array() as $t) {
            if (dk_mqtt_retain_eintrag($t) === 1) { $themen[] = (string) $t; }
        }
        // Zustandsdatei einer 1.3.18 (container, strich), falls noch eine liegt.
        foreach (array('container', 'strich') as $k) {
            foreach ((isset($m[$k]) && is_array($m[$k])) ? $m[$k] : array() as $n) { $namen[] = $n; }
        }
    }
    $g = dk_mqtt_gedaechtnis();
    if ($g['praefix'] === $praefix) {
        foreach ($g['container'] as $n) { $namen[] = $n; }
        foreach (array_keys($g['weg']) as $n) { $namen[] = $n; }
    }
    $cfg = dk_config(false);
    foreach ((array) $cfg['wachliste'] as $n) { $namen[] = $n; }
    if (dk_bin() !== '') {
        list($ok) = dk_zustand();
        if ($ok) { foreach (dk_container() as $c) { $namen[] = $c['name']; } }
    }
    foreach (array_unique($namen) as $n) {
        if (!is_string($n) || !dk_name_gueltig($n)) { continue; }
        foreach (array_keys(dk_container_felder()) as $f) { $themen[] = 'container/' . dk_container_abschnitt($n) . '/' . $f; }
    }
    foreach (dk_mqtt_retain_tabelle() as $t => $r) {
        if ($r === 1 && strpos($t, '*') === false) { $themen[] = $t; }
    }
    return array_values(array_unique($themen));
}

/** Abraeumen vormerken (M4, seit 1.3.19 auch N6) - beschrieben in der Funktion. */
function dk_mqtt_abraeumen_vormerken($praefix)
{
    /* Abraeumen vormerken (M4): beim Praefixwechsel, beim Abschalten von MQTT und seit 1.3.19 beim Zurueckspielen
     * einer Sicherung mit anderem Praefix oder MQTT aus (N6). Die Vormerkung liegt seit 1.3.19 NEBEN dem
     * Datenordner (E1). Abgesetzt wird im Minutentakt. Rueckgabe: Zahl der Themen, -1 = nicht vorgemerkt. */
    $p = dk_paths();
    $offen = dk_mqtt_vormerkung_lesen();
    $themen = dk_mqtt_eigene_retained($praefix);
    $bisher = isset($offen[$praefix]['themen']) ? $offen[$praefix]['themen'] : array();
    $offen[$praefix] = array('themen' => array_values(array_unique(array_merge($bisher, $themen))),
                             'versuche' => 0, 'zeit' => 0);
    if (!dk_json_schreiben($p['abraeumen'], $offen, 0644)) {
        dk_log('MQTT: das Abraeumen unter ' . $praefix . '/ liess sich nicht vormerken: ' . $p['abraeumen']);
        return -1;
    }
    dk_log('MQTT: ' . count($offen[$praefix]['themen']) . ' zurueckbehaltene Themen unter ' . $praefix
        . '/ zum Abraeumen vorgemerkt.');
    return count($offen[$praefix]['themen']);
}

/** Leere retain-Nutzlasten absetzen. Rueckgabe: Liste der gescheiterten Themen. */
function dk_mqtt_leer_senden($volle_themen, $wiederholen = 1)
{
    $lage = dk_mqtt_lage();
    if (!$lage['udpport'] || !$volle_themen) { return $volle_themen; }
    $s = @stream_socket_client('udp://127.0.0.1:' . $lage['udpport'], $eno, $estr, 2);
    if (!$s) { return $volle_themen; }
    $fehl = array();
    $erster = true;
    foreach ($volle_themen as $t) {
        $ok = true;
        for ($i = 0; $i < max(1, (int) $wiederholen); $i++) {
            if (!$erster) { usleep(5000); }
            $erster = false;
            // Das Leerzeichen am Ende kuerzt das Gateway selbst; eine leere
            // retain-Nutzlast loescht das Thema im Broker (Regeln/07).
            $zeile = 'retain ' . $t . ' ';
            if (@fwrite($s, $zeile) !== strlen($zeile)) { $ok = false; }
        }
        if (!$ok) { $fehl[] = $t; }
    }
    fclose($s);
    return $fehl;
}

/** Vorgemerktes Abraeumen abarbeiten - seit 1.3.19 mit Ruecklesen (E-E8), beschrieben in der Funktion. */
function dk_mqtt_abraeumen_offen()
{
    /* Vorgemerktes Abraeumen abarbeiten - auch bei ausgeschaltetem MQTT (M4). SEIT 1.3.19 (E-E8, Regeln/07 :215):
     * kein Merker mehr auf den Erfolg des UDP-sendto. Geleert wird in einer kurzen TCP-Sitzung mit Ruecklesen
     * (dk_broker_leeren(), bis zu drei Runden); erst ein bestaetigtes "geleert" bzw. "nichts" nimmt das Praefix aus
     * der Vormerkung, danach geht der Fehlwert fluechtig ueber UDP (-1, bei stand "-"). Bleibt etwas belegt: naechster
     * Versuch frueestens nach 10 Minuten, ab dem sechsten eine gebremste Zeile "bitte von Hand leeren". Ohne
     * Brokerzugang (kein_broker, abgelehnt): der UDP-Weg wie bis 1.3.18, aber in drei Takten, erst dann vergessen.
     * Ein Praefix, das gerade wieder in Gebrauch ist, wird nicht geleert. Rueckgabe: Zahl der geleerten Themen. */
    $p = dk_paths();
    $offen = dk_mqtt_vormerkung_lesen();
    if (!$offen) {
        if (@is_file($p['abraeumen'])) { @unlink($p['abraeumen']); }
        return 0;
    }
    $cfg = dk_config();
    $rest = array();
    $n = 0;
    $jetzt = time();
    foreach ($offen as $prae => $e) {
        if (!empty($cfg['mqtt_aktiv']) && $prae === $cfg['mqtt_praefix']) { continue; }
        $voll = array();
        foreach ($e['themen'] as $t) { $voll[] = $prae . '/' . $t; }
        if (!$voll) { continue; }
        $zeit = (int) $e['zeit'];
        $versuche = (int) $e['versuche'];
        if ($zeit > 0 && $zeit <= $jetzt && $jetzt - $zeit < 600 && empty($e['udp'])) { $rest[$prae] = $e; continue; }
        $r = dk_broker_leeren($voll);
        if ($r['lage'] === 'geleert' || $r['lage'] === 'nichts') {
            dk_mqtt_fehlwerte_senden($voll);
            $n += count($voll);
            dk_log('MQTT: ' . count($voll) . ' zurueckbehaltene Themen unter ' . $prae . '/ abgeraeumt ('
                . ($r['lage'] === 'geleert' ? 'vom Broker bestaetigt' : 'der Broker hielt keines zurueck') . ').');
            continue;
        }
        $versuche++;
        if ($r['lage'] === 'rest') {
            $e['themen'] = array();
            foreach ($r['offen'] as $t) { $e['themen'][] = substr($t, strlen($prae) + 1); }
            $e['versuche'] = $versuche;
            $e['zeit'] = $jetzt;
            unset($e['udp']);
            if ($versuche >= 6) {
                dk_log_gebremst('abraeumen_hand', 'MQTT: noch zurueckbehalten - bitte von Hand leeren: '
                    . implode(', ', $r['offen']) . ' (mosquitto_pub -r -n -t <thema>)', 86400);
            }
            $rest[$prae] = $e;
            continue;
        }
        // Kein Brokerzugang: der UDP-Weg, dreimal in drei Takten, erst dann vergessen.
        dk_mqtt_leer_senden($voll);
        dk_mqtt_fehlwerte_senden($voll);
        if ($versuche >= 3) {
            dk_log('MQTT: ' . count($voll) . ' Themen unter ' . $prae . '/ dreimal ueber den UDP-Eingang abgeraeumt ('
                . 'Broker ohne Zugang: ' . $r['lage'] . ') - ohne Ruecklesen; pruefen mit dem MQTT-Finder.');
            continue;
        }
        $e['versuche'] = $versuche;
        $e['zeit'] = $jetzt;
        $e['udp'] = 1;
        $rest[$prae] = $e;
    }
    if ($rest) {
        dk_json_schreiben($p['abraeumen'], $rest, 0644);
    } else {
        @unlink($p['abraeumen']);
    }
    if (@is_file($p['abraeumen_alt'])) { @unlink($p['abraeumen_alt']); }
    return $n;
}

/** Fuer die Deinstallation - seit 1.3.19 mit Ruecklesen (E-E8, D11), beschrieben in der Funktion. */
function dk_mqtt_leeren_alles()
{
    /* Fuer die Deinstallation (M4, Entscheidung 3; seit 1.3.19 E-E8/D11): alle eigenen retained Themen unter dem
     * eingestellten Praefix (Wachliste, Gedaechtnis, aktuelle Container) und alles Vorgemerkte - in einer kurzen
     * TCP-Sitzung mit Ruecklesen (bis zu drei Runden). Ohne Brokerzugang der UDP-Weg wie bis 1.3.18 (jedes leere
     * Datagramm zweimal), ohne Ruecklesen. Rueckgabe array(lage geleert|nichts|rest|udp, Zahl, offene Themen). */
    $cfg = dk_config(false);
    $voll = array();
    $zd = dk_zustandsdatei();
    $g = dk_mqtt_gedaechtnis();
    $war = !empty($cfg['mqtt_aktiv']) || isset($zd['mqtt']['praefix']) || $g['praefix'] !== '';
    if ($war) {
        foreach (dk_mqtt_eigene_retained($cfg['mqtt_praefix']) as $t) { $voll[] = $cfg['mqtt_praefix'] . '/' . $t; }
    }
    foreach (dk_mqtt_vormerkung_lesen() as $prae => $e) {
        foreach ($e['themen'] as $t) { $voll[] = $prae . '/' . $t; }
    }
    $voll = array_values(array_unique($voll));
    if (!$voll) { return array('nichts', 0, array()); }
    $r = dk_broker_leeren($voll);
    if ($r['lage'] === 'geleert' || $r['lage'] === 'nichts' || $r['lage'] === 'rest') {
        return array($r['lage'], count($voll), $r['offen']);
    }
    $fehl = dk_mqtt_leer_senden($voll, 2);
    return array('udp', count($voll), $fehl);
}

/**
 * Die Abodatei fuer das MQTT-Gateway V1 dem Praefix nachfuehren (M7).
 * Das Gateway liest config/plugins/<ordner>/mqtt_subscriptions.cfg selbst
 * (Regeln/07, am Geraet belegt 13.09.2026). Mitgeliefert wird sie mit
 * 'dockerng/#'; nach einem Upgrade steht dort wieder die Vorgabe - deshalb
 * fuehrt auch der Minutentakt nach. Geschrieben wird nur bei Abweichung.
 */
function dk_abo_datei_nachfuehren()
{
    $p = dk_paths();
    if (!@is_dir($p['configdir'])) { return false; }
    $cfg = dk_config();
    $soll = $cfg['mqtt_praefix'] . "/#\n";
    $ist = @is_file($p['abo']) ? (string) @file_get_contents($p['abo']) : '';
    if ($ist === $soll) { return false; }
    if (!dk_datei_schreiben($p['abo'], $soll, 0644)) {
        dk_log_gebremst('abo_schreiben', 'Die Abodatei fuer das MQTT-Gateway liess sich nicht schreiben: ' . $p['abo']);
        return false;
    }
    dk_log(sprintf(dk_t('LOG.ABO_GESETZT'), trim($soll)));
    return true;
}

/** Alle Themen, die dieses Plugin veroeffentlicht - EINE Quelle; beschrieben in der Funktion. */
function dk_mqtt_themen($merk_container = null)
{
    /* Alle Themen, die dieses Plugin veroeffentlicht - EINE Quelle fuer den Sendecode, die Themenliste und die
     * Namenstabelle (Reiter MQTT und Einbindung) und die Kongruenzprobe im Reiter Test.
     *
     * SEIT 1.3.19 nach der -1-Regel (Entscheidung 2 a-c, Entwurf Tabelle 2.3):
     *  (a) Docker schweigt: alle Zaehl-, Portainer- und Containerthemen -1 (stand "-"), schleife -1, images/
     *      freigebbar -1 - statt die letzten Werte im Broker stehen zu lassen (bis 1.3.18 M2, Entscheidungen 8/9 von
     *      1.3.9; der Grund "-1 sah aus wie ein geloeschter Container" entfaellt: geloescht heisst stand "fehlt" bzw.
     *      Abraeumen, -1 heisst "keine Aussage", status/ok 0 sagt warum). Bei leerer Wachliste kennt nur das
     *      Gedaechtnis die Namen ($merk_container; null = aus dem Gedaechtnis lesen).
     *  (c) platte/*: -1 ohne frischen Messwert (bis 1.3.18 fehlten die Themen, E4); frei_mb misst ohne Docker.
     *  Container der ausdruecklichen Wachliste, den es nicht gibt: laeuft/gesund/oom -1, stand "fehlt" (Aussage).
     *  (b) verschwundene Container raeumt dk_mqtt_takt() ab.
     * Neu: container/<n>/oom (V2). */
    list($ok) = dk_zustand();
    $zd = dk_zustandsdatei();
    $frisch = dk_takt_frisch();
    $cfg = dk_config();
    $werte = array(
        'status/ok'      => $ok ? 1 : 0,
        'status/zaehler' => isset($zd['zaehler']) ? (int) $zd['zaehler'] : 0,
        // Zeitstempel des letzten Takts, Unix-Sekunden, fluechtig (M5).
        'status/ts'      => isset($zd['zeit']) ? (int) $zd['zeit'] : 0,
    );
    if (!$ok) {
        foreach (array('gesamt', 'laeuft', 'gestoppt', 'ausfall', 'pausiert', 'ungesund', 'fehlt', 'schleife', 'portainer') as $k) {
            $werte['status/' . $k] = -1;
        }
        $werte['platte/images_mb'] = -1;
        $werte['platte/freigebbar_mb'] = -1;
        $werte['platte/frei_mb'] = ($frisch && isset($zd['platz']['frei_mb'])) ? (int) $zd['platz']['frei_mb'] : -1;
        if ($merk_container === null) { $merk_container = dk_mqtt_gedaechtnis()['container']; }
        $namen = $cfg['wachliste'] ? $cfg['wachliste'] : array_values(array_filter((array) $merk_container, 'is_string'));
        foreach ($namen as $n) {
            foreach (dk_container_felder() as $f => $fw) { $werte['container/' . dk_container_abschnitt($n) . '/' . $f] = $fw; }
        }
        return $werte;
    }
    $z = dk_zaehlung();
    $werte += array(
        'status/gesamt'    => $z['gesamt'],
        'status/laeuft'    => $z['laeuft'],
        'status/gestoppt'  => $z['gestoppt'],
        'status/ausfall'   => $z['ausfall'],
        'status/pausiert'  => $z['pausiert'],
        'status/ungesund'  => $z['ungesund'],
        'status/fehlt'     => $z['fehlt'],
        // Aus dem Minutentakt: nur so lange, wie er frisch ist (C4).
        'status/schleife'  => $frisch ? $z['schleife'] : -1,
        'status/portainer' => dk_portainer_laeuft() ? 1 : 0,
    );
    foreach (array('images_mb', 'freigebbar_mb', 'frei_mb') as $k) {
        $werte['platte/' . $k] = ($frisch && isset($zd['platz'][$k])) ? (int) $zd['platz'][$k] : -1;
    }
    $nach = array();
    foreach ($z['liste'] as $c) { $nach[$c['name']] = $c; }
    foreach ($z['wache'] as $name => $lauf) {
        $t = dk_container_abschnitt($name);
        $da = isset($nach[$name]);
        $werte['container/' . $t . '/laeuft'] = $lauf;
        $werte['container/' . $t . '/gesund'] = $da ? $nach[$name]['gesund'] : -1;
        $werte['container/' . $t . '/stand']  = $da ? $nach[$name]['zustand'] : 'fehlt';
        $werte['container/' . $t . '/oom']    = $da ? (int) $nach[$name]['oom'] : -1;
    }
    return $werte;
}

/* ---------------- Benachrichtigungszentrum ----------------
 *
 * Der Hausweg ist notify_ext() aus libs/phplib/loxberry_log.php; im Bestand
 * benutzen ihn 41 Fundstellen. Die Wache auf function_exists() gehoert dazu:
 * die Funktion steckt in einer Bibliothek, die nicht jede LoxBerry-Fassung
 * gleich bestueckt, und ein @ hilft gegen "undefined function" nicht.
 *
 * Schwere nach der Skala von LoxBerry: 3 = Fehler, 4 = Warnung, 6 = Hinweis.
 */
function dk_melden($schwere, $text)
{
    $cfg = dk_config();
    if (empty($cfg['melden_aktiv'])) { return false; }
    $p = dk_paths();
    if ($p['home'] === '') { return false; }
    $sdk = $p['home'] . '/libs/phplib/loxberry_log.php';
    if (!@is_file($sdk)) { return false; }
    require_once $p['home'] . '/libs/phplib/loxberry_system.php';
    require_once $sdk;
    if (!function_exists('notify_ext')) { return false; }
    $s = (int) $schwere;
    if ($s < 1 || $s > 7) { $s = 4; }
    /* bis 1.3.20: das erste Laden des SDK laeuft hier im Bereich dieser Funktion, loxberry_system.php setzt dabei $p (Zeile 18). Danach war $p['plugin'] leer,
     * notify_ext() verwarf die Meldung ("Notification: Missing parameters" auf stderr), und im Cron war es immer das erste Laden. */
    $p = dk_paths();
    return meld_glocke(array(
        'PACKAGE'  => $p['plugin'],
        'NAME'     => 'Docker NG',
        'MESSAGE'  => (string) $text,
        'SEVERITY' => $s,
    ), dk_meld_k()['ordner']);
}

/* ---------------- Abbild-Aktualisierungen ----------------
 *
 * Verglichen werden Pruefsummen, nicht Zeitstempel: der lokale RepoDigest
 * gegen den Kopf Docker-Content-Digest eines HEAD auf das Manifest.
 *
 * HEAD ist hier kein Geschmack: Docker Hub zaehlt GET-Abrufe gegen die Grenze
 * von 100 je sechs Stunden, HEAD nicht.
 *
 * Drei Fallen, die alle drei eine DAUERHAFTE Falschmeldung erzeugt haetten -
 * und eine Pruefung, die staendig "Aktualisierung verfuegbar" sagt, wird
 * ignoriert und ist damit schlechter als keine:
 *
 *   1. Ohne die Accept-Koepfe fuer Manifestlisten antwortet die Registry mit
 *      einem plattformabhaengigen Manifest - also mit einer ANDEREN
 *      Pruefsumme als der lokale Listen-Digest. Auf arm64 waere jedes Abbild
 *      dauerhaft "veraltet".
 *   2. Lokal gebaute Abbilder haben gar keinen RepoDigest.
 *   3. Fremde Registries verlangen ein eigenes Merkwort; wo wir keines
 *      bekommen, gibt es keine Antwort - und keine Antwort heisst UNBEKANNT,
 *      nicht "veraltet".
 *
 * Deshalb kennt diese Funktion drei Ausgaenge: 1 = neuer Stand verfuegbar,
 * 0 = aktuell, -1 = nicht messbar. -1 loest nie eine Meldung aus.
 */
function dk_bild_digest_lokal($bild)
{
    list($roh, $fehler, $code) = dk_ausfuehren(
        'docker image inspect --format ' . escapeshellarg('{{range .RepoDigests}}{{.}}{{"\n"}}{{end}}')
        . ' -- ' . escapeshellarg($bild));
    if ($code !== 0) { return ''; }
    foreach (explode("\n", trim($roh)) as $z) {
        if (strpos($z, '@sha256:') !== false) { return substr($z, strpos($z, '@') + 1); }
    }
    return '';
}

/** "portainer/portainer-ce:latest" -> array(registry, pfad, marke) oder null. */
function dk_bild_zerlegen($bild)
{
    $b = trim((string) $bild);
    if ($b === '' || strpos($b, '@') !== false) { return null; }   // Digest-Pin: nichts zu pruefen
    $marke = 'latest';
    $pos = strrpos($b, ':');
    if ($pos !== false && strpos(substr($b, $pos), '/') === false) {
        $marke = substr($b, $pos + 1);
        $b = substr($b, 0, $pos);
    }
    $registry = 'registry-1.docker.io';
    $teile = explode('/', $b);
    if (count($teile) > 1 && (strpos($teile[0], '.') !== false || strpos($teile[0], ':') !== false)) {
        $registry = array_shift($teile);
        $b = implode('/', $teile);
    } elseif (count($teile) === 1) {
        $b = 'library/' . $b;                 // offizielle Abbilder
    }
    return array($registry, $b, $marke);
}

function dk_http_kopf($url, $koepfe, $sekunden = 8)
{
    $ctx = stream_context_create(array('http' => array(
        'method'          => 'HEAD',
        'header'          => implode("\r\n", $koepfe),
        'timeout'         => $sekunden,
        'ignore_errors'   => true,
        // Umleitungen NICHT blind folgen: sonst geht ein Authorization-Kopf
        // an ein fremdbestimmtes Ziel.
        'follow_location' => 0,
        'user_agent'      => 'LoxBerry-Docker-NG',
    )));
    /* Frist fuer den VERBINDUNGSAUFBAU (C3): 'timeout' oben gilt nur fuers
     * Lesen, der Aufbau haengt an default_socket_timeout - ab Werk 60 s. */
    $frist_alt = ini_get('default_socket_timeout');
    @ini_set('default_socket_timeout', (string) (int) $sekunden);
    // Eigener Fehlerbehandler statt @: eine nicht erreichbare Registry ist ein
    // erwarteter Ausgang (-1 = nicht messbar), kein Befund. Siehe die
    // ausfuehrliche Begruendung bei dk_endpunkt_probe().
    set_error_handler(function () { return true; });
    $fp = fopen($url, 'rb', false, $ctx);
    /* Die Kopfzeilen kommen aus stream_get_meta_data(), nicht aus der
     * Zauber-Variable des HTTP-Wrappers (C10): PHP 8.5 meldet schon deren
     * blosse Erwaehnung als verfallen, auch hinter einer Wache (gemessen mit
     * php -l unter 8.5.11). Der Weg traegt von 7.4 bis 8.5. */
    $kopf = array();
    if ($fp) {
        $meta = stream_get_meta_data($fp);
        if (isset($meta['wrapper_data']) && is_array($meta['wrapper_data'])) { $kopf = $meta['wrapper_data']; }
        fclose($fp);
    }
    restore_error_handler();
    @ini_set('default_socket_timeout', (string) $frist_alt);
    return $kopf;
}

function dk_bild_digest_fern($bild)
{
    $t = dk_bild_zerlegen($bild);
    if ($t === null) { return ''; }
    list($registry, $pfad, $marke) = $t;
    $accept = 'Accept: application/vnd.oci.image.index.v1+json, '
            . 'application/vnd.docker.distribution.manifest.list.v2+json, '
            . 'application/vnd.oci.image.manifest.v1+json, '
            . 'application/vnd.docker.distribution.manifest.v2+json';
    $url = 'https://' . $registry . '/v2/' . $pfad . '/manifests/' . rawurlencode($marke);

    $kopf = dk_http_kopf($url, array($accept));
    $merkwort = '';
    foreach ($kopf as $z) {
        if (stripos($z, 'www-authenticate:') === 0 && preg_match('/Bearer\s+(.*)$/i', $z, $m)) {
            $p = array();
            foreach (explode(',', $m[1]) as $paar) {
                if (preg_match('/\s*([a-z_]+)="([^"]*)"/i', $paar, $mm)) { $p[strtolower($mm[1])] = $mm[2]; }
            }
            if (!empty($p['realm'])) {
                $tu = $p['realm'] . '?service=' . rawurlencode(isset($p['service']) ? $p['service'] : '')
                    . '&scope=' . rawurlencode('repository:' . $pfad . ':pull');
                $ctx = stream_context_create(array('http' => array(
                    'timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0,
                    'user_agent' => 'LoxBerry-Docker-NG')));
                // 'timeout' im Kontext gilt nur fuers Lesen; fuer den
                // Verbindungsaufbau gilt default_socket_timeout (C3).
                $dk_frist_alt = ini_get('default_socket_timeout');
                @ini_set('default_socket_timeout', '8');
                set_error_handler(function () { return true; });
                $antwort = file_get_contents($tu, false, $ctx);
                restore_error_handler();
                @ini_set('default_socket_timeout', (string) $dk_frist_alt);
                $d = @json_decode((string) $antwort, true);
                if (isset($d['token']))        { $merkwort = $d['token']; }
                elseif (isset($d['access_token'])) { $merkwort = $d['access_token']; }
            }
            break;
        }
    }
    if ($merkwort !== '') {
        $kopf = dk_http_kopf($url, array($accept, 'Authorization: Bearer ' . $merkwort));
    }
    foreach ($kopf as $z) {
        if (stripos($z, 'docker-content-digest:') === 0) {
            return trim(substr($z, strpos($z, ':') + 1));
        }
    }
    return '';
}

/** Rueckgabe: array(name => 1 neuer Stand / 0 aktuell / -1 nicht messbar). */
function dk_updates_pruefen()
{
    $aus = array();
    foreach (dk_container() as $c) {
        $lokal = dk_bild_digest_lokal($c['image']);
        if ($lokal === '') { $aus[$c['name']] = -1; continue; }   // lokal gebaut
        $fern = dk_bild_digest_fern($c['image']);
        if ($fern === '') { $aus[$c['name']] = -1; continue; }    // keine Antwort
        $aus[$c['name']] = ($lokal === $fern) ? 0 : 1;
    }
    return $aus;
}

/* ==================================================================
 * Der Minutentakt
 *
 * Laeuft aus cron/cron.01min ueber bin/dockerng_takt.php. Er ist die einzige
 * Stelle, die schreibt - Oberflaeche und Endpunkt lesen.
 * ================================================================== */
/**
 * Wann wurde der Rechner gestartet? Unixzeit, oder 0.
 *
 * Aus /proc/uptime, weil das ohne Zusatzrecht lesbar ist. Fehlt die Datei -
 * kein Linux, oder ein sehr enger Container -, gibt es 0, und der Aufrufer
 * behandelt das wie "unbekannt".
 */
function dk_startzeit()
{
    if (!@is_readable('/proc/uptime')) { return 0; }
    $roh = trim((string) @file_get_contents('/proc/uptime'));
    if ($roh === '') { return 0; }
    $teile = explode(' ', $roh);
    $sek = (float) $teile[0];
    return $sek > 0 ? (int) (time() - $sek) : 0;
}

/* ==================================================================
 * Nr. 36 b (Stufe 2, seit 1.3.12): Ansage ueber die gemeinsame Sprachausgabe
 * ==================================================================
 *
 * Ab Werk aus (Ausgabeart 'aus'). Angesagt wird, wenn der Befund WECHSELT - dieselbe Stelle im
 * Minutentakt, an der die LoxBerry-Meldung ausgeloest wird; sie laeuft unabhaengig davon weiter. Anlaesse,
 * je abwaehlbar: Docker nicht erreichbar (KEIN_DOCKER, ZUGRIFF_*), Container gestoert (FEHLT, AUSFALL,
 * SCHLEIFE, UNGESUND, OOM), Speicher knapp (PLATZ) und die Entwarnung. TAKT_* wird nie angesagt: wer ansagt,
 * ist der Takt selbst. Nie ein Wert im Takt. Hoechstens eine Ansage je Befundkennung in 30 min
 * (Wiederholsperre in ansage_regeln.json); haelt die Stoerung laenger an, kommt sie danach
 * (dk_befund_nachholen()). Ins Protokoll kommt nur das Ergebnis, nie der Text (Nr. 18).
 */
if (!defined('DK_ANSAGE_SPERRE_MIN')) { define('DK_ANSAGE_SPERRE_MIN', 30); }

/** Erlaubte Ausgabearten - seit 1.3.19 mit Sonos4Lox und SonoX (E6), beschrieben in der Funktion. Weitere
 *  Ausgabeziele (Tabelle, 'ziele') seit 1.3.20 mit Stamm 1.2.1 - dk_mit_zielen() unten; ohne Tabelle wie bisher. */
function dk_ansage_modi()
{
    /* Erlaubte Ausgabearten: alle des Moduls 1.1.4 ausser 'audioserver' (kein Antwortweg zu Loxone im Takt).
     * Sonos4Lox und SonoX seit 1.3.19 (Pflegewelle 22; ungemessen, kein Sonos im Haus - das Modul prueft
     * Installation und Zone; SonoX schickt Ansagetexte an Google). Bis 1.3.18 stand hier "alle des Moduls" -
     * Sonos4Lox fehlte dabei schon (E6). */
    return array('aus', 'musicserver', 'ms4h', 'custom', 'alexang', 'cc4lox', 'sonos4lox', 'sonox');
}

/** Welle Mehrfach-Ziele (Sprachmodul 1.2.1): bietet diese Linie die Tabelle der weiteren Ausgabeziele an? Nur, wenn die
 *  geladene Abschrift sie kann - laden zwei Abschriften im selben Prozess, gilt die zuerst geladene. */
function dk_mit_zielen() {
    return version_compare(ANSAGE_FASSUNG, '1.2.0', '>=') && function_exists('ansage_ziele_html')
        && function_exists('ansage_ziele_pruefen') && function_exists('ansage_testknoepfe_html');
}

/** Welle Mehrfach-Ziele (Sprachmodul 1.2.1), X-2 mit flachen Schluesseln (name.N): die Felder der Tabelle heissen im
 *  Formular name[N] (N = 2..6, ansage_ziel_feldnamen()). dk_ziele_x2_name() macht daraus name.N (Beanstandung und
 *  Markierung), dk_ziele_x2_post() aus den gesammelten Eingaben wieder das POST der Tabelle (ziele_post). */
function dk_ziele_x2_name($n) {
    return is_string($n) ? (string) preg_replace('/^(tts_ziel_[a-z]+)\[([2-9])\]\z/', '$1.$2', $n) : $n;
}
function dk_ziele_x2_post(array $werte) {
    $p = array();
    foreach ($werte as $k => $v) {
        if (is_string($v) && preg_match('/^(tts_ziel_[a-z]+)\.([2-9])\z/', (string) $k, $m)) { $p[$m[1]][(int) $m[2]] = $v; }
    }
    return isset($p['tts_ziel_art']) ? $p : null;
}

/** Welle Mehrfach-Ziele (1.3.20): die Felder der Tabelle in der Einmalmeldung (X-2), flach name.N fuer N = 2..6 -
 *  nur, wenn die geladene Abschrift die Tabelle kann. */
function dk_ziele_x2_felder()
{
    $f = array();
    if (dk_mit_zielen()) {
        for ($i = 2; $i <= 6; $i++) {
            foreach (array('tts_ziel_art', 'tts_ziel_wo', 'tts_ziel_laut', 'tts_ziel_sprache', 'tts_ziel_ein',
                           'tts_ziel_loeschen') as $n) {
                $f[] = $n . '.' . $i;
            }
        }
    }
    return $f;
}

/** Die Anlaesse: Kennung => Konfigurationsschluessel. */
function dk_ansage_anlaesse()
{
    return array('docker' => 'ansage_docker', 'container' => 'ansage_container',
                 'platz' => 'ansage_platz', 'wieder' => 'ansage_wieder');
}

/** Alle Schluessel der Ansage in der Konfiguration (Sicherungen von vor 1.3.12 tragen sie nicht). */
function dk_ansage_schluessel()
{
    return array_merge(array('tts'), array_values(dk_ansage_anlaesse()));
}

/** Der Block tts, vervollstaendigt (ab Werk 'aus'). */
function dk_tts($cfg = null)
{
    $cfg = is_array($cfg) ? $cfg : dk_config();
    list($t) = ansage_unbekannte_verwerfen(isset($cfg['tts']) && is_array($cfg['tts']) ? $cfg['tts'] : array());
    return ansage_block_oder_aus($t, dk_ansage_modi());
}

/** Ist eine Ausgabeart gewaehlt? */
function dk_ansage_an($cfg = null)
{
    $t = dk_tts($cfg);
    return is_string($t['mode']) && $t['mode'] !== 'aus' && in_array($t['mode'], dk_ansage_modi(), true);
}

/** Der Kontext des Moduls: Webport, Kopfzeile, Datenordner, Texte. */
function dk_ansage_k()
{
    $p = dk_paths();
    return array(
        'port'   => ansage_webport(((string) $p['home'] !== '') ? $p['home'] . '/config/system/general.json' : ''),
        'kopf'   => array('User-Agent: LoxBerry Docker NG'),
        'ordner' => @is_dir($p['datadir']) ? $p['datadir'] : '',
        't'      => function ($s) { return dk_t($s); },
        /* K_TTS_EINTRAG: den Satz bringt das Modul seit 1.1.2 selbst mit; die Umlenkung auf
         * DURCHSAGE.SICH_EINTRAG ist seit 1.3.14 gestrichen (X-10). Ab Werk aus - kein 'werk'. */
    );
}

/**
 * Welcher Anlass, welcher Satz gehoert zu einer Befundkennung? Rueckgabe array(Anlass, Satz) oder null
 * (TAKT_*, OK, Unbekanntes: keine Ansage). Namen werden auf drei gekuerzt. $wert: der freie Platz in MB bei PLATZ.
 */
function dk_ansage_zu($kennung, $wert = 0)
{
    $k = (string) $kennung;
    $teil = strpos($k, ':') !== false ? substr($k, strpos($k, ':') + 1) : '';
    $zahl = ctype_digit($teil) ? (int) $teil : count(array_filter(explode(',', $teil), 'strlen'));
    $namen = function ($t) {
        $n = array_values(array_filter(explode(',', $t), 'strlen'));
        return implode(', ', array_slice($n, 0, 3)) . (count($n) > 3 ? ' …' : '');
    };
    if ($k === 'KEIN_DOCKER' || strncmp($k, 'ZUGRIFF_', 8) === 0) {
        return array('docker', dk_t('DURCHSAGE.TEXT_DOCKER'));
    }
    if (strncmp($k, 'FEHLT:', 6) === 0) {
        return array('container', sprintf(dk_t('DURCHSAGE.TEXT_FEHLT'), $namen($teil)));
    }
    if (strncmp($k, 'UNGESUND:', 9) === 0) {
        return array('container', sprintf(dk_t('DURCHSAGE.TEXT_UNGESUND'), $namen($teil)));
    }
    if (strncmp($k, 'AUSFALL:', 8) === 0) {
        return array('container', sprintf(dk_t('DURCHSAGE.TEXT_AUSFALL'), $zahl));
    }
    if (strncmp($k, 'SCHLEIFE:', 9) === 0) {
        return array('container', sprintf(dk_t('DURCHSAGE.TEXT_SCHLEIFE'), $zahl));
    }
    // V2 (1.3.19): vom System wegen Speichermangel beendet.
    if (strncmp($k, 'OOM:', 4) === 0) {
        return array('container', sprintf(dk_t('DURCHSAGE.TEXT_OOM'), $namen($teil)));
    }
    if (strncmp($k, 'PLATZ', 5) === 0) {
        return array('platz', sprintf(dk_t('DURCHSAGE.TEXT_PLATZ'), (int) $wert));
    }
    return null;
}

/** Einen Eintrag ansagen und an SignalBot melden, je nach Haken. Rueckgabe: die Wege, auf denen er hinausging ('a', 'm'). */
function dk_ansagen(array $e, $jetzt)
{
    $cfg = dk_config();
    $e['text'] = trim(html_entity_decode(strip_tags($e['text']), ENT_QUOTES, 'UTF-8'));
    $m = dk_meld_senden(array($e), $cfg);
    $wege = '';
    if (dk_ansage_an($cfg) && dk_ansage_anlass_sprache($e['anlass'], $cfg) && strpos($e['weg'], 'a') !== false) {
        $k = dk_ansage_k();
        $block = ansage_ziele_bereit(dk_tts($cfg), $k)[0];
        $erg = $block === null ? array('KEIN_ZIEL') : ansage_stand_aendern(function ($st) use ($e, $jetzt) {
            $g = ansage_regel_grund($e, array('nachtruhe' => 0, 'sperre_min' => DK_ANSAGE_SPERRE_MIN), $st, $jetzt);
            if ($g !== '') { return array(null, $g); }
            $st['z'] = array_filter(isset($st['z']) ? (array) $st['z'] : array(), function ($t) use ($jetzt) { return $jetzt - (int) $t < 86400; });
            $st['z'][$e['schluessel']] = $jetzt;
            return array($st, '');
        }, $k);
        $wer = 'Ansage: Befund ' . preg_replace('/^.*\||:.*$/', '', $e['schluessel']);
        if ($erg === null) {
            dk_log($wer . ' nicht angesagt: ansage_regeln.json liess sich nicht schreiben.');
        } elseif ($block === null) {
            dk_log($wer . ' nicht angesagt: Kein Ausgabeziel ist eingerichtet.');
        } elseif ($erg[0] !== '') {
            dk_log($wer . ' innerhalb von ' . DK_ANSAGE_SPERRE_MIN . ' min nach der letzten Ansage dieses Befundes - nicht angesagt (Wiederholsperre).');
        } else {
            $r = ansage_sprechen($e['text'], $block, $k);
            if ($r['stand'] === 1) { $wege = 'a'; }
            dk_log($wer . ($wege !== '' ? ' angesagt (' . ansage_kurz($r) . ').' : ' nicht angesagt: ' . ansage_kennung_text($r['kennung'], $k)
                . '. LoxBerry-Meldung, MQTT und Endpunkt sind davon nicht betroffen; es wird nicht wiederholt.'));
        }
    }
    return $wege . (isset($m['einzeln'][$e['schluessel']]) && $m['einzeln'][$e['schluessel']] === '' && $m['q']['lage'] !== 'kein_broker' ? 'm' : '');
}

function dk_pruefe_ansage($cfg = null, $offen = false)
{
    /* Die Zeile im Reiter Test: 1 Haken, 0 Kreuz, -1 Strich (aus). Der Text ist maskiert (Modul). SEIT 1.3.19
     * (D22, Bauart Abfuhr 1.4.26): die Erreichbarkeit fragt das Modul nur bei ausdruecklich angefordertem Reiter
     * Test ($offen) - bis 1.3.18 bei jedem Seitenaufruf (fest true). */
    list($st, $text) = ansage_pruefzeile(dk_tts($cfg), (bool) $offen, dk_ansage_k());
    return array($st === 1 ? 1 : ($st === -2 ? -1 : 0), $text);
}

/* ---- Wann gilt ein Befund? ---- fuer die Meldung des Minutentakts und den Healthcheck, beide aus zustand.json:
 *   da_seit   seit wann Docker nach einem Ausfall wieder antwortet, stumm_ab  Beginn des beobachteten Ausfalls
 *   seit      Punkt (z. B. 'AUSFALL:name') => seit wann ohne Unterbrechung gesehen
 *   gemeldet  gemeldete Punkte, die noch anstehen ('DOCKER' = Docker nicht erreichbar)
 *   stumm     gemeldete Punkte, fuer die kein Weg an ist => zuletzt so gesehen; nach dem Einschalten zaehlt die Frist ab da
 *   gelegt    die Befunde, die an Ansage und SignalBot gingen und noch anstehen
 *   wege      auf welchen Wegen seit der letzten Entwarnung etwas hinausging (g, a, m): nur dort kommt die Entwarnung */

/** Ist fuer den Anlass dieses Punktes die LoxBerry-Benachrichtigung, die Ansage oder SignalBot an? */
function dk_weg_an($punkt, array $cfg)
{
    if (!empty($cfg['melden_aktiv'])) { return true; }
    $a = dk_ansage_zu($punkt === 'DOCKER' ? 'KEIN_DOCKER' : $punkt);
    return $a !== null && ((dk_ansage_an($cfg) && dk_ansage_anlass_sprache($a[0], $cfg) && ansage_ziele_bereit(dk_tts($cfg), dk_ansage_k())[0] !== null)
        || meld_anlass_an(dk_meld_block($cfg), $a[0]));
}

function dk_stumm(array $stand, $jetzt)
{
    $cfg = dk_config();
    $aus = array();
    foreach (isset($stand['gemeldet']) ? (array) $stand['gemeldet'] : array() as $p) {
        if (!dk_weg_an($p, $cfg)) { $aus[$p] = $jetzt; }
        elseif (isset($stand['stumm'][$p])) { $aus[$p] = (int) $stand['stumm'][$p]; }
    }
    return $aus;
}

/** Die ersten 300 s nach dem Hochfahren oder nachdem Docker wieder antwortet. */
function dk_anlauf(array $stand)
{
    $l = gesund_laufzeit();
    return meld_anlauf(isset($stand['da_seit']) ? (int) $stand['da_seit'] : 0, 300, null, $l >= 0 ? $l : 300);
}

function dk_docker_stumm(array $stand)
{
    $ab = !empty($stand['stumm_ab']) ? (int) $stand['stumm_ab'] : (isset($stand['gut']) ? (int) $stand['gut'] : 0);
    return empty($stand['ok']) && !dk_anlauf(array()) && (int) $stand['zeit'] - $ab >= dk_takt_grenze();
}

/** Gemeldet, solange es ansteht; sonst nach zwei Takten hintereinander, waehrend des Anlaufs nur fehlende Container und der Platz. */
function dk_punkt_gilt(array $stand, $punkt)
{
    if (isset($stand['gemeldet']) && in_array($punkt, (array) $stand['gemeldet'], true)) { return true; }
    if (dk_anlauf($stand) && !preg_match('/^(FEHLT:|PLATZ)/', $punkt)) { return false; }
    return !isset($stand['seit'])
        || (isset($stand['seit'][$punkt]) && (int) $stand['zeit'] - (int) $stand['seit'][$punkt] >= 45);
}

function dk_takt_luecke(array $alt, $jetzt)
{
    $z = isset($alt['zeit']) ? (int) $alt['zeit'] : 0;
    return $jetzt < $z || $jetzt - $z > dk_takt_grenze();
}

function dk_punkte_seit(array $punkte, array $alt, $jetzt)
{
    $seit = isset($alt['seit']) && is_array($alt['seit']) && !dk_takt_luecke($alt, $jetzt) ? $alt['seit'] : array();
    $aus = array();
    foreach ($punkte as $p) { $aus[$p] = isset($seit[$p]) ? min((int) $seit[$p], $jetzt) : $jetzt; }
    return $aus;
}

/** Die gemeldeten Punkte; ein Stand vor 1.3.38 kennt nur die letzte Kennung. */
function dk_gemeldet(array $alt, array $punkte)
{
    if (isset($alt['gemeldet']) && is_array($alt['gemeldet'])) { return $alt['gemeldet']; }
    $k = isset($alt['befund']) ? (string) $alt['befund'] : '';
    if ($k === 'KEIN_DOCKER' || strncmp($k, 'ZUGRIFF_', 8) === 0) { return array('DOCKER'); }
    $art = explode(':', $k)[0];
    return array_values(array_filter($punkte, function ($p) use ($art) { return explode(':', $p)[0] === $art; }));
}

/** Meldung, Ansage und SignalBot: entscheidet, ob $kand (dk_befunde()) etwas Neues enthaelt, und fuehrt den Merker nach. */
function dk_befund_melden(array $kand, array $befund, array $z, array $alt, array $neu)
{
    foreach (dk_stumm($alt, $neu['zeit']) as $p => $t) {
        if ($neu['zeit'] - $t < ($p === 'DOCKER' ? dk_takt_grenze() : 45)) { continue; }
        $neu['gemeldet'] = $alt['gemeldet'] = array_values(array_diff($alt['gemeldet'], array($p)));
        unset($neu['stumm'][$p]);
    }
    if (dk_umbau_laeuft()) { $neu['seit'] = array(); return $neu; }
    $punkte = $kand ? array_values(array_unique(array_merge(...array_column($kand, 'punkte')))) : array();
    $vorher = $neu['befund'];
    if (!$neu['ok']) {
        $stumm = dk_docker_stumm($neu);
        if ($stumm || dk_takt_luecke($alt, $neu['zeit'])) { $neu['seit'] = array(); }
        if (!$stumm) { return $neu; }
        $gem = dk_gemeldet($alt, $punkte);
        $neu['gemeldet'] = array_values(array_unique(array_merge($gem, array('DOCKER'))));
        if (in_array('DOCKER', $gem, true)) { return $neu; }
        return dk_befund_senden($befund, $vorher, $neu);
    }
    $neu['seit'] = dk_punkte_seit($punkte, $alt, $neu['zeit']);
    $gem = dk_gemeldet($alt, $punkte);
    $gut = array('kennung' => 'OK', 'schwere' => 5, 'text' => '');
    $cfg = dk_config();
    $wach = array_values(array_filter($gem, function ($p) use ($cfg) {
        if ($p === 'PLATZ') { return (int) $cfg['platz_grenze_mb'] > 0; }
        $t = explode(':', $p, 2);
        return count($t) < 2 || !$cfg['wachliste'] || in_array($t[1], $cfg['wachliste'], true);
    }));
    if (in_array('DOCKER', $gem, true)) {
        $neu['gemeldet'] = array_values(array_diff($wach, array('DOCKER')));
        return $neu['gemeldet'] ? $neu : dk_befund_senden($gut, $vorher, $neu);
    }
    // Nicht mehr ueberwacht oder nur der Vorfassung bekannt: keine Entwarnung.
    if (!$wach && ($gem || !isset($alt['gemeldet']))) { $vorher = $neu['befund'] = 'OK'; $neu['wege'] = ''; }
    $gem = $wach;
    $anlauf = dk_anlauf($neu);
    if (!$anlauf) {
        // Ein Healthcheck, der nach einem Neustart des Containers erst anlaeuft, hebt "ungesund" nicht auf.
        foreach ($z['liste'] as $c) { if ($c['gesund'] === 1) { $punkte[] = 'UNGESUND:' . $c['name']; } }
        $gem = array_values(array_intersect($gem, $punkte));
    }
    $neu['gemeldet'] = $gem;
    if ($kand) {
        // Ein schon gemeldeter Container bekommt fuer "ungesund", "Speichermangel" und "laeuft nicht" keine zweite Meldung.
        $da = array_map(function ($p) { return preg_replace('/^[A-Z]+:/', '', $p); }, $gem);
        foreach ($kand as $b) {
            foreach ($b['punkte'] as $p) {
                if (in_array($p, $gem, true) || !dk_punkt_gilt($neu, $p)) { continue; }
                if (preg_match('/^(UNGESUND|OOM|AUSFALL):(.*)/', $p, $t) && in_array($t[2], $da, true)) { continue; }
                $neu['gemeldet'] = array_values(array_unique(array_merge($gem, $b['punkte'])));
                return dk_befund_senden($b, $vorher, $neu);
            }
        }
    } elseif (!$gem && !$anlauf && $vorher !== 'OK') {
        return dk_befund_senden($gut, $vorher, $neu);
    }
    return $neu;
}

/** Vor dem Senden festhalten: Bricht der Takt dabei ab, kommt nichts doppelt, und die Entwarnung kennt die Wege. */
function dk_sendet(array $neu, $s)
{
    dk_zustandsdatei_schreiben($neu + array('sendet' => array($s, $neu['zeit'])));
}

function dk_befund_senden(array $befund, $vorher, array $neu)
{
    $neu['befund'] = $befund['kennung'];
    if ($befund['schwere'] <= 4) {
        $a = dk_ansage_zu($befund['kennung']);
        $s = $a === null ? '' : $a[0] . '|' . $befund['kennung'];
        if ($a !== null) {
            $neu['gelegt'] = array_values(array_unique(array_merge($neu['gelegt'], array($befund['kennung']))));
            meld_stand_aendern(function ($st) use ($s, $neu) {     // eine Sekunde frueher: meld_seither() zaehlt es nicht als gesendet
                $st['o'][$s] = 'ma@' . ($neu['zeit'] - 1);
                return array($st, true);
            }, dk_meld_k());
        }
        $g = empty(dk_config()['melden_aktiv']) ? '' : 'g';
        dk_sendet(array('wege' => count_chars($neu['wege'] . $g, 3)) + $neu, $s);
        if (dk_melden($befund['schwere'], $befund['text'])) { $neu['wege'] = count_chars($neu['wege'] . 'g', 3); }
        dk_log('Befund gewechselt: ' . $befund['text']);
        return $a === null ? $neu : dk_befund_legen($befund['kennung'], $befund['kennung'], 2, $neu);
    }
    dk_zustandsdatei_schreiben(array('wege' => '') + $neu);
    if ($vorher !== '') {
        if (strpos($neu['wege'], 'g') !== false) { dk_melden(6, dk_t('MELDUNG.WIEDER_GUT')); }
        dk_log('Befund gewechselt: wieder in Ordnung.');
    }
    if ($neu['wege'] !== '') {
        dk_wieder_ansagen($neu['wege'], $neu['zeit']);
        $neu['wege'] = '';
    }
    return $neu;
}

function dk_wieder_ansagen($weg, $jetzt)
{
    dk_ansagen(array('schluessel' => 'wieder|OK', 'anlass' => 'wieder', 'text' => dk_t('DURCHSAGE.TEXT_WIEDER'), 'sperre_min' => 0, 'weg' => $weg), $jetzt);
}

/** Den Befund $kennung legen ($stand 2) oder nachholen (1); $jetzige: derselbe mit den Containern, die noch betroffen sind. */
function dk_befund_legen($kennung, $jetzige, $stand, array $neu)
{
    list($anlass, $text) = dk_ansage_zu($jetzige, isset($neu['platz']['frei_mb']) ? $neu['platz']['frei_mb'] : 0);
    $e = array('schluessel' => $anlass . '|' . $kennung, 'anlass' => $anlass, 'text' => $text);
    $weg = dk_meld_nachholen($e['schluessel'], $stand, $neu['zeit']);
    $e['weg'] = $stand === 2 ? 'ma' : $weg;
    if ($e['weg'] === '') { return $neu; }
    if ($stand === 1) { dk_sendet($neu, $e['schluessel']); }
    $neu['wege'] = count_chars($neu['wege'] . dk_ansagen($e, $neu['zeit']), 3);
    return $neu;
}

/**
 * In jedem Takt: Was in die Sperre fiel und noch ansteht, kommt nach ihr. Was behoben ist oder in einem spaeteren Befund
 * steckt, wird abgeraeumt; ohne Auskunft (Anlauf, Docker schweigt) bleibt es, wie es ist. Fand die Entwarnung keinen
 * Broker, wartet sie ebenso, bis er wieder da ist oder ein neuer Befund kommt.
 */
function dk_befund_nachholen(array $kand, array $neu)
{
    if (dk_umbau_laeuft()) { return $neu; }
    $punkte = $kand ? array_merge(...array_column($kand, 'punkte')) : array();
    $gem = isset($neu['gemeldet']) ? $neu['gemeldet'] : array();
    if ($gem || (!$kand && $neu['ok'])) {
        $weg = dk_meld_nachholen('wieder|OK', $gem ? 0 : 1, $neu['zeit']);
        if ($weg !== '') { dk_wieder_ansagen($weg, $neu['zeit']); }
    }
    $bleibt = array();
    foreach (array_reverse($neu['gelegt']) as $kennung) {
        list($art, $namen) = explode(':', $kennung, 2) + array('', null);
        if (dk_ansage_zu($kennung)[0] === 'docker') { $art = 'DOCKER'; }
        $offen = array();
        foreach ($namen === null ? array('') : explode(',', $namen) as $n) {
            $p = $namen === null ? $art : $art . ':' . $n;
            if (in_array($p, $gem, true)) { $offen[$p] = $n; }
        }
        $gem = array_diff($gem, array_keys($offen));
        if (!$offen) {
            dk_meld_nachholen(dk_ansage_zu($kennung)[0] . '|' . $kennung, 0, $neu['zeit']);
            continue;
        }
        array_unshift($bleibt, $kennung);
        $da = array_intersect_key($offen, array_flip($punkte));
        if ($da) { $neu = dk_befund_legen($kennung, $namen === null ? $kennung : $art . ':' . implode(',', $da), 1, $neu); }
    }
    $neu['gelegt'] = $bleibt;
    return $neu;
}

function dk_takt()
{
    $p = dk_paths();
    $ergebnis = array('gelaufen' => false, 'geschrieben' => false, 'grund' => '',
                      'zaehler' => -1, 'schleife' => 0, 'mqtt' => 0, 'befund' => null);

    /* ---- Die Sperre steht im Takt selbst (C9) ----
     *
     * Bis 1.3.9 sperrte nur cron/cron.01min. Der Knopf "Minutentakt jetzt
     * ausfuehren" und postinstall.sh riefen dk_takt() an der Sperre vorbei;
     * gemessen: Cron und Knopf gleichzeitig ergaben zwei Laeufe, der Zaehler
     * stieg um eins, ein Herzschlag ging verloren. Jetzt nimmt dk_takt()
     * selbst eine Sperre, nicht blockierend; wer nicht drankommt, bekommt
     * 'BESETZT' zurueck und sagt das.
     *
     * Das 'e' im Modus setzt close-on-exec: die Kindprozesse (docker) erben
     * die Sperre nicht (Fehlerklasse 3). Mit der Frist aus C3 kann ein
     * haengendes Kind sie ohnehin nicht dauerhaft halten.
     */
    if (!@is_dir($p['datadir'])) { @mkdir($p['datadir'], 0755, true); }
    $sperrdatei = @is_dir($p['datadir']) ? $p['datadir'] . '/takt.lock' : $p['datadir'] . '.takt.lock';
    $sperre = @fopen($sperrdatei, 'ce');
    if ($sperre === false) { $sperre = @fopen($sperrdatei, 'c'); }
    if ($sperre === false) {
        dk_log_gebremst('takt_sperre', 'Minutentakt: die Sperrdatei ' . $sperrdatei
            . ' laesst sich nicht oeffnen - der Takt laeuft nicht.');
        $ergebnis['grund'] = 'SPERRE_FEHLT';
        return $ergebnis;
    }
    if (!flock($sperre, LOCK_EX | LOCK_NB)) {
        fclose($sperre);
        $ergebnis['grund'] = 'BESETZT';
        return $ergebnis;
    }
    $ergebnis['gelaufen'] = true;
    dk_zeitgrenze(30);
    /* D19 (1.3.19): cron/cron.01min ruht nur bei einer FRISCHEN Marke (unter 3600 s); eine aeltere (oder eine aus
     * der Zukunft) haelt den Takt nicht mehr still an - er laeuft und sagt es hoechstens stuendlich. */
    list($dk_ml, $dk_mz, $dk_ma) = dk_marke_lage();
    if ($dk_ml && ($dk_ma < 0 || $dk_ma >= 3600 || getenv('DK_MARKE_ALT') !== false)) {
        dk_log_gebremst('marke', sprintf(dk_t('LOG.MARKE_ALT'), date('Y-m-d H:i:s', $dk_mz), $p['marke']), 3600);
    }

    dk_dienst_pflege();     // 1.3.33: vervollstaendigen und Lade-Beanstandungen einmal melden (Regeln/05)
    $cfg = dk_config();
    $alt = dk_zustandsdatei(true, true);
    $jetzt = time();

    /* ---- Eine Zeile je Systemstart ----
     *
     * Am Geraet gemessen (06.09.2026): sieben Stunden nach einem Neustart war
     * log/plugins/dockerng/ leer - bei rund 440 Taktlaeufen. Erkannt wird der
     * erste Lauf daran, dass der Stand aus der Zustandsdatei AELTER ist als
     * der Systemstart.
     */
    $start = dk_startzeit();
    if ($start > 0 && (!isset($alt['zeit']) || (int) $alt['zeit'] < $start)) {
        dk_log(sprintf(dk_t('LOG.TAKT_AUFGENOMMEN'),
            date('Y-m-d H:i:s', $start),
            isset($alt['zaehler']) ? (int) $alt['zaehler'] : 0));
    }

    $neu = array(
        'zeit'    => $jetzt,
        // Umlaufend bei 1000: Loxone bekommt einen Analogwert, der sich bei
        // JEDEM Takt aendert.
        'zaehler' => (isset($alt['zaehler']) ? ((int) $alt['zaehler'] + 1) : 0) % 1000,
    );

    list($ok) = dk_zustand(true);
    dk_container(true);
    dk_details(true);
    $z = dk_zaehlung();
    $neu['ok'] = $ok ? 1 : 0;
    $neu['gut'] = $ok ? $jetzt : (isset($alt['gut']) ? (int) $alt['gut'] : 0);   // letzte Antwort von Docker
    $luecke = dk_takt_luecke($alt, $jetzt);
    $neu['stumm_ab'] = $ok ? 0 : (!empty($alt['stumm_ab']) && !$luecke ? (int) $alt['stumm_ab'] : $jetzt);
    $weg = empty($alt['ok']) && (empty($alt['stumm_ab']) || $luecke || $jetzt - (int) $alt['stumm_ab'] >= dk_takt_grenze());
    $neu['da_seit'] = $ok && $weg ? $jetzt : (isset($alt['da_seit']) ? (int) $alt['da_seit'] : 0);
    // Stand je Container fuer den Reiter Schaubild; er fragt Docker nicht selbst.
    $neu['container'] = array();
    $felder = array_flip(array('name', 'image', 'zustand', 'laeuft', 'ausfall', 'gesund', 'ports', 'lb_ordner', 'autostart', 'neustarts', 'seit', 'endecode', 'oom'));
    foreach ($z['liste'] as $c) { $neu['container'][] = array_intersect_key($c, $felder); }

    /* ---- Neustartschleifen ----
     * Der RestartCount von Docker ist ein Lebenszeitzaehler. Brauchbar ist nur
     * das Delta ueber die Zeit, gezaehlt ueber ein gleitendes Fenster von
     * einer Stunde. Ein Neustart von Hand erhoeht den Zaehler nicht (am
     * Geraet nachgemessen 06.09.2026). Antwortet Docker nicht, bleibt das
     * Fenster stehen - sonst finge es danach von vorn an. Neustarts waehrend
     * des Anlaufs und einer Pause des Takts zaehlen nicht mit.
     */
    $fenster = isset($alt['neustarts']) && is_array($alt['neustarts']) ? $alt['neustarts'] : array();
    $zaehlt = !$luecke && !dk_anlauf($neu);
    $neu['schleife_namen'] = array();
    $neuestand = $ok ? array() : $fenster;
    foreach ($z['liste'] as $c) {
        if ($c['neustarts'] < 0) { continue; }
        $name = $c['name'];
        $vorher = isset($fenster[$name]) ? $fenster[$name] : null;
        $zeiten = array();      // array(Zeit, Neustarts) der letzten Stunde
        if (is_array($vorher) && isset($vorher['wert'])) {
            if (isset($vorher['zeiten']) && is_array($vorher['zeiten'])) { $zeiten = $vorher['zeiten']; }
            elseif (!empty($vorher['delta']) && isset($vorher['seit'])) { $zeiten[] = array((int) $vorher['seit'], (int) $vorher['delta']); }
            $zuwachs = max(0, (int) $c['neustarts'] - (int) $vorher['wert']);
            if ($zuwachs > 0 && $zaehlt) { $zeiten[] = array($jetzt, $zuwachs); }
        }
        $zeiten = array_values(array_filter($zeiten, function ($x) use ($jetzt) {
            return is_array($x) && count($x) === 2 && $jetzt - (int) $x[0] < 3600 && $jetzt >= (int) $x[0];
        }));
        $eintrag = array('wert' => (int) $c['neustarts'], 'seit' => $zeiten ? (int) $zeiten[0][0] : $jetzt,
                         'delta' => (int) array_sum(array_column($zeiten, 1)), 'zeiten' => $zeiten);
        $neuestand[$name] = $eintrag;
        if ($eintrag['delta'] >= (int) $cfg['schleife_grenze']) { $neu['schleife_namen'][] = $name; }
    }
    $schleife = count($neu['schleife_namen']);
    $neu['neustarts'] = $neuestand;
    $neu['schleife']  = $schleife;

    /* ---- Plattenbelegung ---- hoechstens alle 15 Minuten. */
    $platz = isset($alt['platz']) && is_array($alt['platz']) ? $alt['platz'] : array();
    $letzte = isset($alt['platz_zeit']) ? (int) $alt['platz_zeit'] : 0;
    if ($jetzt - $letzte >= 900) {
        $platz = dk_platz_messen();
        $neu['platz_zeit'] = $jetzt;
    } else {
        $neu['platz_zeit'] = $letzte;
    }
    $neu['platz'] = $platz;

    /* ---- Abbild-Aktualisierungen ---- hoechstens einmal am Tag, nur wenn an. */
    $updates = isset($alt['updates']) && is_array($alt['updates']) ? $alt['updates'] : array();
    $uletzte = isset($alt['updates_zeit']) ? (int) $alt['updates_zeit'] : 0;
    if (!empty($cfg['updates_aktiv']) && $jetzt - $uletzte >= 86400) {
        $updates = dk_updates_pruefen();
        $neu['updates_zeit'] = $jetzt;
    } else {
        $neu['updates_zeit'] = $uletzte;
    }
    $neu['updates'] = empty($cfg['updates_aktiv']) ? array() : $updates;
    foreach (array('seit', 'gemeldet', 'stumm') as $f) { if (isset($alt[$f]) && is_array($alt[$f])) { $neu[$f] = $alt[$f]; } }
    $neu['befund'] = isset($alt['befund']) ? (string) $alt['befund'] : '';
    $neu['mqtt'] = isset($alt['mqtt']) && is_array($alt['mqtt']) ? $alt['mqtt'] : array();
    $neu['gelegt'] = isset($alt['gelegt']) && is_array($alt['gelegt']) ? $alt['gelegt'] : array();
    $neu['wege'] = isset($alt['wege']) ? (string) $alt['wege'] : (dk_ansage_zu($neu['befund']) === null ? 'g' : 'agm');
    if (isset($alt['sendet'][1])) {
        $neu['wege'] = count_chars($neu['wege'] . meld_seither($alt['sendet'][0], $alt['sendet'][1], dk_meld_k()['ordner']), 3);
    }

    /* ---- Schreiben, und das Ergebnis ansehen (C7) ----
     * Laesst sich der Datenordner nicht beschreiben, meldet der Takt aus dem Ersatz weiter und nennt den Fehler. */
    if (dk_zustandsdatei_schreiben($neu) === '') {
        $ergebnis['grund'] = 'NICHT_GESCHRIEBEN';
        flock($sperre, LOCK_UN);
        fclose($sperre);
        return $ergebnis;
    }
    dk_zustandsdatei(true, true);

    /* ---- Melden ---- nur bei WECHSEL des Befundes. */
    $kand = dk_befunde();
    $befund = dk_befund($kand);
    $neu = dk_befund_nachholen($kand, dk_befund_melden($kand, $befund, $z, $alt, $neu));
    $neu['stumm'] = dk_stumm($neu, $neu['zeit']);

    /* ---- MQTT ----
     * Das Lebenszeichen geht in JEDEM Takt hinaus; Zustaende nur bei
     * Aenderung und sonst hoechstens alle zehn Minuten (M6).
     */
    dk_abo_datei_nachfuehren();
    $neu['mqtt'] = dk_mqtt_takt($neu['mqtt'], $ok, $z);

    $ergebnis['geschrieben'] = dk_zustandsdatei_schreiben($neu) === 'daten';
    if (!$ergebnis['geschrieben']) { $ergebnis['grund'] = 'NICHT_GESCHRIEBEN'; }
    dk_zustandsdatei(true, true);
    flock($sperre, LOCK_UN);
    fclose($sperre);
    $ergebnis['zaehler'] = $neu['zaehler'];
    $ergebnis['schleife'] = $schleife;
    $ergebnis['mqtt'] = isset($neu['mqtt']['versand']['gesendet']) ? (int) $neu['mqtt']['versand']['gesendet'] : 0;
    $ergebnis['befund'] = $befund;
    return $ergebnis;
}

/**
 * Den EIGENEN Endpunkt wirklich abrufen.
 *
 * Bis 1.3.0 bot der Reiter Test dafuer nur einen Link an, den der Anwender
 * selbst anklicken musste - das ist keine Pruefung, sondern eine Einladung zu
 * einer. Der Hausstandard verlangt einen echten Aufruf mit DREI Ausgaengen.
 *
 * Zwei Vorkehrungen, beide notwendig:
 *
 *   1. GEBREMST. Ein Aufruf bei jedem Seitenaufbau waere ein zweiter
 *      PHP-Prozess je Seitenaufruf - und auf einem Webserver mit wenigen
 *      Arbeitern kann sich das gegenseitig blockieren. Das Ergebnis wird
 *      deshalb 300 Sekunden gemerkt; nur der Knopf im Reiter Test misst neu.
 *   2. KURZE ZEITSCHRANKE. Antwortet der eigene Webserver nicht, darf die
 *      Oberflaeche nicht mit haengen. Vier Sekunden, dann 'nicht messbar'.
 *
 * Rueckgabe: array(stand, text, zeit) mit stand 1 = in Ordnung,
 * 0 = geantwortet, aber falsch, -1 = nicht messbar.
 */
function dk_endpunkt_probe($frisch = false)
{
    $p = dk_paths();
    /* Seit 1.3.19 (N7): ist der HTTP-Weg aus (endpunkt_ein 0), wird nichts aufgerufen - graue Zeile, keine
     * Stoerung (Regeln/04: ausgeschaltet ist eine Entscheidung). */
    if (!dk_endpunkt_an()) {
        return array('stand' => -1, 'text' => dk_t('TEST.A_EP_AUS'), 'zeit' => time());
    }
    $cache = $p['datadir'] . '/endpunktprobe.json';
    if (!$frisch) {
        $d = dk_json_lesen($cache);
        if (isset($d['zeit']) && (time() - (int) $d['zeit']) < 300) { return $d; }
    }

    $token = trim((string) dk_config()['aktionstoken']);
    if ($token === '') {
        $e = array('stand' => -1, 'text' => dk_t('TEST.A_EP_KEIN_TOKEN'), 'zeit' => time());
        dk_zustandsdatei_schreiben_hilf($cache, $e);
        return $e;
    }

    $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
    $schema = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
              || $port === 443 ? 'https' : 'http';
    $url = $schema . '://127.0.0.1:' . $port . '/plugins/' . $p['plugin']
         . '/index.php?token=' . rawurlencode($token) . '&selftest=1';

    $ctx = stream_context_create(array(
        'http' => array('timeout' => 4, 'ignore_errors' => true,
                        'follow_location' => 0, 'user_agent' => 'LoxBerry-Docker-NG'),
        // Der Aufruf geht an 127.0.0.1; ein selbst ausgestelltes Zertifikat ist
        // dort der Regelfall und kein Befund.
        'ssl'  => array('verify_peer' => false, 'verify_peer_name' => false),
    ));
    /* Der Fehlerbehandler wird ausgetauscht, statt sich auf @ zu verlassen:
     * ein nicht erreichbarer Webserver ist hier ein ERWARTETER Ausgang (-1).
     *
     * SEIT 1.3.9 ueber fopen() und stream_get_meta_data() (C10): PHP 8.5
     * meldet die Zauber-Variable fuer die Kopfzeilen als verfallen. Die Frist
     * gilt auch fuer den Verbindungsaufbau (default_socket_timeout, C3).
     */
    $frist_alt = ini_get('default_socket_timeout');
    @ini_set('default_socket_timeout', '4');
    set_error_handler(function () { return true; });
    $fp = fopen($url, 'rb', false, $ctx);
    $antwort = false;
    $kopf = array();
    if ($fp) {
        $meta = stream_get_meta_data($fp);
        if (isset($meta['wrapper_data']) && is_array($meta['wrapper_data'])) { $kopf = $meta['wrapper_data']; }
        $antwort = stream_get_contents($fp, 4096);
        fclose($fp);
    }
    restore_error_handler();
    @ini_set('default_socket_timeout', (string) $frist_alt);
    // Bei einer Umleitung gibt es mehrere Statuszeilen; es gilt die letzte.
    $code = 0;
    foreach ($kopf as $z) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $z, $m)) { $code = (int) $m[1]; }
    }

    if ($antwort === false && $code === 0) {
        $e = array('stand' => -1, 'text' => dk_t('TEST.A_EP_KEINE_ANTWORT'), 'zeit' => time());
    } elseif ($code === 200 && strpos((string) $antwort, 'SELFTEST;OK=1') === 0) {
        $e = array('stand' => 1, 'text' => dk_t('TEST.A_EP_OK'), 'zeit' => time());
    } else {
        $e = array('stand' => 0,
                   'text' => sprintf(dk_t('TEST.A_EP_FALSCH'), $code,
                                     meld_kuerzen(trim((string) $antwort), 60)),
                   'zeit' => time());
    }
    dk_zustandsdatei_schreiben_hilf($cache, $e);
    return $e;
}

/** Kleine Nebendatei unteilbar schreiben. Kein Geheimnis darin - deshalb 0644. */
function dk_zustandsdatei_schreiben_hilf($pfad, $daten)
{
    $p = dk_paths();
    if (!@is_dir($p['datadir'])) { @mkdir($p['datadir'], 0755, true); }
    return dk_json_schreiben($pfad, $daten, 0644);
}

/* ==================================================================
 * Einmalmeldung - der Traeger fuer POST-Redirect-GET
 *
 * WARUM ES DAS BRAUCHT
 *
 * Bis 1.3.4 endete jeder Handler damit, dass die Seite unmittelbar nach dem
 * POST gerendert wurde. Ein Neuladen oder ein zweiter Klick schickte dieselbe
 * Aktion noch einmal - und bei "Portainer neu starten" ist das kein
 * Schoenheitsfehler: der Container geht ein zweites Mal weg.
 *
 * Am Geraet belegt (06.09.2026): EIN beabsichtigter Druck ergab ZWEI
 * Neustarts, zehn Sekunden auseinander. Der Handler wartet nach dem Neustart
 * bis zu zwanzig Sekunden auf einen Setup-Token; in dieser Zeit wirkt die
 * Seite haengend, und ein zweiter Klick liegt nahe.
 *
 * WARUM EINE DATEI UND KEINE SITZUNG
 *
 * Nach einer Umleitung ist das Ergebnis des Handlers fort - Meldung,
 * Setup-Token, Ergebnis des Taktlaufs. Eine PHP-Sitzung waere der uebliche
 * Weg, bringt aber Sitzungsdateien, Sperren und eine Abhaengigkeit mit, die
 * kein anderes Plugin dieses Hauses hat. Die Zustandsablage unter data/ gibt
 * es dagegen schon.
 *
 * Die Datei wird beim Lesen GELOESCHT. Sie traegt gelegentlich den
 * Einrichtungstoken von Portainer, deshalb 0600 - anders als die uebrigen
 * Nebendateien unter data/.
 * ================================================================== */
/* ==================================================================
 * Eingaben nach einer Beanstandung (Verbesserungsbau 30.09.2026, X-2;
 * Regeln/04 "Nach einer Beanstandung stehen die eingetippten Werte wieder
 * im Formular")
 *
 * Nur nach einer Beanstandung, nur das eine Formular und nur seine Felder.
 * Der Haken "neues Merkwort" (token_neu) reist nie mit; er wird nur
 * markiert. Ein Wert, der kein gueltiges UTF-8 ist oder laenger als 256
 * Byte, reist nicht mit (sonst scheiterte json_encode und mit ihm die
 * Einmalmeldung) - das Feld zeigt dann den gespeicherten Stand.
 * ================================================================== */

/** Die Felder je Formular. */
function dk_eingabe_felder($form)
{
    $f = array(
        'settings' => array('text'  => array('portainer_port', 'portainer_https_port',
                                             'schleife_grenze', 'platz_grenze_mb'),
                            'haken' => array('melden_aktiv', 'updates_aktiv'),
                            'liste' => array(), 'nie' => array('token_neu')),
        'mqtt'     => array('text' => array('mqtt_praefix'),
                            'haken' => array('mqtt_aktiv', 'befehle_mqtt_ein', 'befehle_mqtt_steuern'),
                            'liste' => array(), 'nie' => array()),
        'wache'    => array('text' => array(), 'haken' => array('wache_alle'),
                            'liste' => array('wache', 'neustart_erlaubt'), 'nie' => array()),
        // Seit 1.3.19: der HTTP-Weg (Reiter Einbindung, Abschnitt "Bestehende Anlagen").
        'endpunkt' => array('text' => array(), 'haken' => array('endpunkt_ein'),
                            'liste' => array(), 'nie' => array()),
    );
    /* Nr. 36 b: Felder und Anlaesse der Ansage; die Sprechtoken stehen unter 'geheim' - markiert werden
     * duerfen sie, mitreisen nie. */
    $f['settings']['geheim'] = array();
    foreach (ansage_feldnamen() as $dk_id => $dk_n) {
        if (substr($dk_id, -9) === '_loeschen') { $f['settings']['haken'][] = $dk_n; }
        elseif (substr($dk_id, -6) === '_token') { $f['settings']['geheim'][] = $dk_n; }
        else { $f['settings']['text'][] = $dk_n; }
    }
    foreach (dk_ansage_anlaesse() as $dk_n) { $f['settings']['haken'][] = $dk_n; }
    // Welle Mehrfach-Ziele (1.3.20): die Tabelle der weiteren Ziele, flach als name.N (Texte; ein Haken fehlt = aus)
    foreach (dk_ziele_x2_felder() as $dk_n) { $f['settings']['text'][] = $dk_n; }
    return isset($f[$form]) ? $f[$form] : null;
}

function dk_eingabe_taugt($w)
{
    return is_string($w) && strlen($w) <= 256 && preg_match('//u', $w) === 1;
}

/** Die eingetippten Werte eines Formulars aus $_POST, fuer die Einmalmeldung. */
function dk_eingaben_sammeln($form, $beanstandet)
{
    $f = dk_eingabe_felder($form);
    if ($f === null || !$beanstandet) { return null; }
    $werte = array();
    foreach ($f['text'] as $k) {
        if (isset($_POST[$k]) && dk_eingabe_taugt($_POST[$k])) { $werte[$k] = $_POST[$k]; }
        /* Welle Mehrfach-Ziele (1.3.20): die Tabelle kommt als name[N] und reist flach als name.N. */
        $zt = explode('.', $k);
        if (count($zt) === 2 && isset($_POST[$zt[0]]) && is_array($_POST[$zt[0]]) && isset($_POST[$zt[0]][$zt[1]])
            && dk_eingabe_taugt($_POST[$zt[0]][$zt[1]])) {
            $werte[$k] = $_POST[$zt[0]][$zt[1]];
        }
    }
    foreach ($f['haken'] as $k) {
        $werte[$k] = isset($_POST[$k]) ? '1' : '';
    }
    foreach ($f['liste'] as $k) {
        $l = array();
        if (isset($_POST[$k]) && is_array($_POST[$k])) {
            foreach ($_POST[$k] as $w) {
                if (dk_eingabe_taugt($w) && count($l) < 500) { $l[] = $w; }
            }
        }
        $werte[$k] = $l;
    }
    foreach ($f['nie'] as $k) {
        if (isset($_POST[$k])) { $beanstandet[] = $k; }
    }
    return array('form' => $form, 'werte' => $werte,
                 'beanstandet' => array_values(array_unique(array_map('strval', $beanstandet))));
}

/** Eine Einmalmeldung um die Eingaben ergaenzen - nur, wenn ein Feld beanstandet wurde. */
function dk_mit_eingaben($m, $form, $beanstandet)
{
    $e = dk_eingaben_sammeln($form, $beanstandet);
    if ($e !== null) { $m['eingaben'] = $e; }
    return $m;
}

/** Die Eingaben aus der Einmalmeldung annehmen (nur bekannte Felder, nur Text). */
function dk_eingaben_setzen($roh = null)
{
    static $ein = array('form' => '', 'werte' => array(), 'beanstandet' => array());
    if ($roh === null) { return $ein; }
    if (!is_array($roh) || !isset($roh['form']) || !is_string($roh['form'])) { return $ein; }
    $f = dk_eingabe_felder($roh['form']);
    if ($f === null) { return $ein; }
    $w = (isset($roh['werte']) && is_array($roh['werte'])) ? $roh['werte'] : array();
    $werte = array();
    foreach (array_merge($f['text'], $f['haken']) as $k) {
        if (isset($w[$k]) && is_string($w[$k])) { $werte[$k] = $w[$k]; }
    }
    foreach ($f['liste'] as $k) {
        if (isset($w[$k]) && is_array($w[$k])) { $werte[$k] = array_values(array_filter($w[$k], 'is_string')); }
    }
    $erlaubt = array_merge($f['text'], $f['haken'], $f['liste'], $f['nie'],
                           isset($f['geheim']) ? $f['geheim'] : array());
    $roh_b = (isset($roh['beanstandet']) && is_array($roh['beanstandet'])) ? $roh['beanstandet'] : array();
    $bean = array();
    foreach ($roh_b as $b) {
        if (is_string($b) && in_array($b, $erlaubt, true)) { $bean[] = $b; }
    }
    if ($bean) { $ein = array('form' => $roh['form'], 'werte' => $werte, 'beanstandet' => $bean); }
    return $ein;
}

/** Welches Formular zeigt gerade Eingaben ('' = keines)? */
function dk_eingaben_aktiv()
{
    $e = dk_eingaben_setzen();
    return $e['form'];
}

/** Wert eines Textfelds: die Eingabe nach einer Beanstandung, sonst der gespeicherte. */
function dk_eingabe($form, $feld, $gespeichert)
{
    $e = dk_eingaben_setzen();
    if ($e['form'] === $form && isset($e['werte'][$feld]) && is_string($e['werte'][$feld])) {
        return $e['werte'][$feld];
    }
    return $gespeichert;
}

/** Haken: nach einer Beanstandung der abgeschickte Stand, sonst der gespeicherte. */
function dk_eingabe_an($form, $feld, $gespeichert)
{
    $e = dk_eingaben_setzen();
    if ($e['form'] === $form && isset($e['werte'][$feld]) && is_string($e['werte'][$feld])) {
        return $e['werte'][$feld] === '1';
    }
    return (bool) $gespeichert;
}

/** Liste (Wachliste): nach einer Beanstandung die angehakten Namen, sonst null. */
function dk_eingabe_liste($form, $feld)
{
    $e = dk_eingaben_setzen();
    if ($e['form'] === $form && isset($e['werte'][$feld]) && is_array($e['werte'][$feld])) {
        return $e['werte'][$feld];
    }
    return null;
}

/** Das beanstandete Feld wird rot umrandet (Klasse sm-beanstandet). */
function dk_markierung($feld)
{
    $e = dk_eingaben_setzen();
    return in_array($feld, $e['beanstandet'], true) ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

function dk_flash_datei()
{
    /* 1.3.29: am Ort der Hausregel (Regeln/04, Raumklima 0.11.8) - bis 1.3.28 meldung.json. */
    return dk_paths()['datadir'] . '/einmalmeldung.json';
}

function dk_flash_schreiben($daten)
{
    $p = dk_paths();
    if (!@is_dir($p['datadir'])) { @mkdir($p['datadir'], 0755, true); }
    return dk_json_schreiben(dk_flash_datei(), $daten, 0600);
}

/** Liest die Einmalmeldung und entfernt sie. Zweimal lesen ergibt nichts. */
function dk_flash_lesen()
{
    $f = dk_flash_datei();
    if (!@is_file($f)) { return array(); }
    $d = dk_json_lesen($f);
    @unlink($f);
    /* Eine liegengebliebene Meldung waere schlimmer als keine: sie erschiene
     * beim naechsten Oeffnen der Seite als Antwort auf eine Handlung, die
     * niemand ausgeloest hat. Alles aelter als zwei Minuten wird verworfen. */
    if (!isset($d['zeit']) || (time() - (int) $d['zeit']) > 120) { return array(); }
    return $d;
}

/**
 * Handler abschliessen: Ergebnis hinterlegen und auf die Seite umleiten.
 *
 * Danach steht im Browser ein GET. Neuladen wiederholt nichts mehr, und die
 * Rueckfrage "Formular erneut senden?" entfaellt.
 *
 * 303 ist die richtige Nummer: sie sagt ausdruecklich "hole das Ergebnis mit
 * GET ab". 302 ueberlassen manche Browser sich selbst und wiederholen den
 * POST.
 *
 * Die Umleitung ist RELATIV auf index.php und traegt nur den Reiternamen aus
 * der eigenen Positivliste - nichts, was ein Aufrufer beeinflussen koennte.
 */
function dk_weiter($reiter, $meldung = array(), $anhang = '')
{
    $erlaubt = array('settings', 'schaubild', 'mqtt', 'loxone', 'test', 'log');
    if (!in_array($reiter, $erlaubt, true)) { $reiter = 'settings'; }
    if ($meldung) {
        $meldung['zeit'] = time();
        dk_flash_schreiben($meldung);
    }
    header('Location: index.php?form=' . $reiter . $anhang, true, 303);
    exit;
}

/** Befunde ueber Container und Speicherplatz aus einer Zaehlung - fuer dk_befund() und den Healthcheck. */
function dk_container_befunde(array $z, $frisch)
{
    $kand = array();
    if ($z['fehlt'] > 0) {
        $namen = array();
        foreach ($z['wache'] as $n => $w) { if ($w === -1) { $namen[] = $n; } }
        $kand[] = dk_befund_namen('FEHLT', $namen, 3, sprintf(dk_t('BEFUND.FEHLT'), implode(', ', $namen)));
    }
    // Die Neustartschleife stammt aus dem Minutentakt - nur, solange er frisch ist (C4).
    $wache = $z['wache'];
    $namen = array_values(array_filter((array) $z['schleife_namen'], function ($n) use ($wache) { return isset($wache[$n]); }));
    $zahl = $z['schleife_namen'] === null ? $z['schleife'] : count($namen);
    if ($frisch && $zahl > 0) {
        $kand[] = dk_befund_namen('SCHLEIFE', $namen ? $namen : array((string) $zahl), 3, sprintf(dk_t('BEFUND.SCHLEIFE'), $zahl));
    }
    $namen = array();
    foreach ($z['liste'] as $c) { if ($c['gesund'] === 3 && isset($wache[$c['name']])) { $namen[] = $c['name']; } }
    if ($namen) {
        $kand[] = dk_befund_namen('UNGESUND', $namen, 3, sprintf(dk_t('BEFUND.UNGESUND'), implode(', ', $namen)));
    }
    /* V2 (1.3.19): ueberwachte Container, die das System wegen Speichermangel beendet hat und die nicht laufen.
     * Vor AUSFALL, weil ein solcher Container auch als Ausfall zaehlt (Exited 137) - bei gleicher Schwere sagt
     * der Befund so den Grund. */
    $dk_oom = array();
    foreach ($z['liste'] as $c) {
        if (!empty($c['oom']) && empty($c['laeuft']) && isset($z['wache'][$c['name']])) { $dk_oom[] = $c['name']; }
    }
    if ($dk_oom) {
        $kand[] = dk_befund_namen('OOM', $dk_oom, 4, sprintf(dk_t('MELDUNG.OOM'), implode(', ', $dk_oom)));
    }
    if ($z['wache_ausfall'] > 0) {
        $namen = array_keys($wache, -1, true);
        foreach ($z['liste'] as $c) { if ($c['ausfall'] && isset($wache[$c['name']])) { $namen[] = $c['name']; } }
        $kand[] = dk_befund_namen('AUSFALL', $namen, 4, sprintf(dk_t('BEFUND.AUSFALL'), $z['wache_ausfall']));
    }
    $zd = dk_zustandsdatei();
    $grenze = (int) dk_config()['platz_grenze_mb'];
    // Gemeldet bleibt es, bis 10 % ueber der Schwelle frei sind.
    if (isset($zd['gemeldet']) && in_array('PLATZ', (array) $zd['gemeldet'], true)) { $grenze = (int) round($grenze * 1.1); }
    $frei = ($frisch && isset($zd['platz']['frei_mb'])) ? (int) $zd['platz']['frei_mb'] : -1;
    if ($grenze > 0 && $frei >= 0 && $frei < $grenze) {
        $kand[] = array('kennung' => 'PLATZ', 'schwere' => 4, 'wert' => $frei, 'punkte' => array('PLATZ'),
                        'text' => sprintf(dk_t('BEFUND.PLATZ'), $frei));
    }
    return $kand;
}

/** Ein Befund ueber Container. 'punkte': je Container einer - daran erkennt der Minutentakt, was schon gemeldet ist. */
function dk_befund_namen($art, array $namen, $schwere, $text)
{
    $namen = array_map('strval', $namen);
    sort($namen);
    return array('kennung' => $art . ':' . implode(',', $namen), 'schwere' => $schwere, 'text' => $text,
                 'punkte' => array_map(function ($n) use ($art) { return $art . ':' . $n; }, $namen));
}

/** Die Fakten fuer den Healthcheck (gesund.php), nur aus zustand.json; fragt Docker nicht und schreibt nichts. */
function dk_gesund_lage()
{
    $cfg = dk_config(false);
    $stand = dk_zustandsdatei() + array('ok' => 0, 'gut' => 0, 'befund' => '', 'container' => array());
    $alter = dk_zustand_alter();
    $grenze = dk_takt_grenze();
    $z = dk_zaehlung_aus($stand['container']);
    $b = array(gesund_b_alter('LAUF', $alter, $grenze));
    if (dk_takt_frisch()) {
        if (!$stand['ok']) {
            if (dk_docker_stumm($stand)) {
                $b[] = array(3, dk_t($stand['befund'] === 'KEIN_DOCKER' ? 'BEFUND.KEIN_DOCKER' : 'GESUND.DOCKER_STUMM'));
            }
        } else {
            foreach (dk_container_befunde($z, true) as $k) {
                $gilt = array_filter($k['punkte'], function ($p) use ($stand) { return dk_punkt_gilt($stand, $p); });
                if (!$gilt || strpos($k['kennung'], 'AUSFALL') === 0) { continue; }
                $b[] = array(4, rtrim($k['text'], '.') . '.');
            }
            $steht = array();
            foreach ($z['liste'] as $c) {
                if ($c['ausfall'] && !$c['oom'] && isset($z['wache'][$c['name']]) && dk_punkt_gilt($stand, 'AUSFALL:' . $c['name'])) { $steht[] = $c['name']; }
            }
            $b[] = $steht ? array(4, sprintf(dk_t('GESUND.STEHT'), gesund_aufzaehlung($steht))) : null;
        }
    }
    if (!$cfg['wachliste']) { $cfg['wachliste'] = array_keys($z['wache']); }
    $mqtt = !empty($cfg['mqtt_aktiv']);
    return array('bereit' => true, 'befunde' => $b,
        'gut' => gesund_gut('LAUF', $alter, $stand['ok'] ? sprintf(dk_t('GESUND.LAEUFT'), $z['laeuft'], $z['gesamt']) : ''),
        'mqtt' => $mqtt ? 'udp' : '', 'haken' => $mqtt && $cfg['wachliste'] ? dk_v2_soll($cfg) : null);
}

/**
 * Der Gesamtbefund in EINEM Satz - fuer das Benachrichtigungszentrum und
 * den Reiter Test.
 *
 * Schwere nach der LoxBerry-Skala: 3 = Fehler, 4 = Warnung, 5 = in Ordnung.
 */
function dk_befund($kand = null)
{
    if ($kand === null) { $kand = dk_befunde(); }
    if (!$kand) {
        $z = dk_zaehlung();
        return array('kennung' => 'OK', 'schwere' => 5,
                     'text' => sprintf(dk_t('BEFUND.OK'), $z['laeuft'], $z['gesamt']));
    }
    $best = $kand[0];
    foreach ($kand as $k) { if ($k['schwere'] < $best['schwere']) { $best = $k; } }
    return $best;
}

/** Alle Beanstandungen, die gerade anstehen; antwortet Docker nicht, nur diese eine. */
function dk_befunde()
{
    if (dk_bin() === '') {
        return array(array('kennung' => 'KEIN_DOCKER', 'schwere' => 3, 'punkte' => array('DOCKER'),
                           'text' => dk_t('BEFUND.KEIN_DOCKER')));
    }
    list($ok, $grund, $grundtext) = dk_zustand();
    if (!$ok) {
        return array(array('kennung' => 'ZUGRIFF_' . $grund, 'schwere' => 3, 'punkte' => array('DOCKER'),
                           'text' => $grundtext));
    }
    /* SEIT 1.3.9 (O5): der Befund folgt dem SCHLECHTESTEN Punkt, und der
     * Minutentakt gehoert dazu. Bis 1.3.9 stand im Reiter Test "Laeuft der
     * Minutentakt? noch nie gelaufen" und direkt darunter "Gesamtbefund: In
     * Ordnung".
     * Gesammelt wird in der Reihenfolge, gewaehlt wird die hoechste Schwere
     * (kleinste Zahl); bei gleicher Schwere der erste Punkt. */
    $kand = array();
    $alter = dk_zustand_alter();
    $frisch = dk_takt_frisch();
    if ($alter < 0) {
        $kand[] = array('kennung' => 'TAKT_NIE', 'schwere' => 4, 'punkte' => array('TAKT_NIE'), 'text' => dk_t('BEFUND.TAKT_NIE'));
    } elseif (!$frisch) {
        $kand[] = array('kennung' => 'TAKT_ALT', 'schwere' => 3, 'punkte' => array('TAKT_ALT'),
                        'text' => sprintf(dk_t('BEFUND.TAKT_ALT'), (int) round($alter / 60)));
    }
    /* D19/E2 (1.3.19): eine Upgrade-Marke, die laenger als eine Stunde (oder aus der Zukunft) liegt - der Takt
     * laeuft trotzdem (cron/cron.01min), aber eine Aktualisierung ist offenbar nicht zu Ende gelaufen. */
    list($dk_ml, $dk_mz, $dk_ma) = dk_marke_lage();
    if ($dk_ml && ($dk_ma < 0 || $dk_ma >= 3600)) {
        $kand[] = array('kennung' => 'TAKT_MARKE', 'schwere' => 4, 'punkte' => array('TAKT_MARKE'),
                        'text' => sprintf(dk_t('BEFUND.TAKT_MARKE'), date('Y-m-d H:i:s', $dk_mz), dk_paths()['marke']));
    }
    return array_merge($kand, dk_container_befunde(dk_zaehlung(), $frisch));
}

/* ---------------- Portainer ----------------
 *
 * Portainer schreibt FARBIG. Zwischen "setup_token=" und dem Wert steht deshalb
 * eine ANSI-Escape-Sequenz - ohne deren Entfernen findet kein Suchmuster den
 * Token. Das Muster wurde gegen die tatsaechliche Ausgabe geprueft, nicht gegen
 * eine ausgedachte Beispielzeile: die waere farblos gewesen.
 */
/**
 * Das Protokoll EINES Containers.
 *
 * Bis 1.2.4 gab es das nur fuer Portainer, obwohl der Aufruf fuer jeden
 * Container derselbe ist. Der Name wird gegen das uebliche enge Muster
 * geprueft und abgewiesen, nicht zurechtgebogen.
 *
 * Hier ist 2>&1 richtig: viele Container - Portainer eingeschlossen -
 * schreiben ihre Startmeldungen auf die Fehlerausgabe, und genau die wird
 * gebraucht. ANSI-Farbcodes fliegen heraus, sonst findet kein Suchmuster
 * etwas darin.
 */
function dk_container_log($name, $zeilen = 400)
{
    if (!dk_name_gueltig($name)) { return ''; }
    $zeilen = max(1, min(2000, (int) $zeilen));
    list($aus, $fehler, $code) = dk_ausfuehren('docker logs --tail ' . $zeilen . ' -- '
                                . escapeshellarg($name));
    $roh = $aus . "\n" . $fehler;
    return preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $roh);
}

function dk_portainer_log($zeilen = 400)
{
    // Nur das Protokoll des EIGENEN Containers (C1) - nicht das eines
    // fremden, der zufaellig so heisst, wie ein Feld es einmal sagte.
    list($ok, $eigen) = dk_eigener_container();
    if (!$ok || $eigen === null) { return ''; }
    return dk_container_log($eigen[0], $zeilen);
}

/* ---------------- Container-Ports als Links (C11) ----------------
 *
 * Zusatzpunkt vom 30.09.2026. In der Containeruebersicht steht jeder
 * veroeffentlichte Port eines laufenden Containers als Link
 * http(s)://<Adresse des Seitenaufrufs>:<Port>/.
 *
 * Quelle ist die Spalte {{.Ports}} von 'docker ps' - derselbe Aufruf, der
 * die Liste ohnehin holt. Beim Seitenaufbau wird NICHTS im Netz geprobt:
 * ob hinter dem Port wirklich eine Weboberflaeche lauscht, weiss das
 * Plugin nicht, und es behauptet es auch nicht.
 */

/**
 * '0.0.0.0:9000->9000/tcp, :::9000->9000/tcp, 127.0.0.1:10300->10300/tcp,
 *  9443/tcp' -> Liste array(ip, hport, hbis, cport, cbis, proto).
 * Nicht veroeffentlichte Ports (ohne '->') fallen weg.
 */
function dk_ports_zerlegen($roh)
{
    $aus = array();
    foreach (explode(',', (string) $roh) as $teil) {
        $teil = trim($teil);
        if (!preg_match('/^(.*):(\d{1,5})(?:-(\d{1,5}))?->(\d{1,5})(?:-(\d{1,5}))?\/(tcp|udp|sctp)\z/', $teil, $m)) {
            continue;
        }
        $ip = $m[1];
        if (strlen($ip) > 1 && $ip[0] === '[' && substr($ip, -1) === ']') { $ip = substr($ip, 1, -1); }
        $aus[] = array('ip' => $ip, 'hport' => (int) $m[2], 'hbis' => ($m[3] !== '' ? (int) $m[3] : 0),
                       'cport' => (int) $m[4], 'cbis' => (isset($m[5]) && $m[5] !== '' ? (int) $m[5] : 0),
                       'proto' => $m[6]);
    }
    return $aus;
}

/**
 * Der Host des Seitenaufrufs ohne Port - geprueft, nie ungeprueft
 * uebernommen. Rueckgabe array(host fuer die Adresse, blanke Adresse fuer
 * den Vergleich) oder array('', '') wenn er nicht taugt.
 */
function dk_seitenhost($roh = null)
{
    $h = ($roh === null) ? (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '') : $roh;
    if (!is_string($h) || $h === '' || strlen($h) > 260) { return array('', ''); }
    if ($h[0] === '[') {
        // [IPv6] oder [IPv6]:Port
        if (!preg_match('/^\[([0-9A-Fa-f:.]{2,45})\](?::\d{1,5})?\z/', $h, $m)) { return array('', ''); }
        if (filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) { return array('', ''); }
        return array('[' . $m[1] . ']', strtolower($m[1]));
    }
    if (!preg_match('/^([^:]+)(?::\d{1,5})?\z/', $h, $m)) { return array('', ''); }
    $n = $m[1];
    if (filter_var($n, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) { return array($n, $n); }
    if (strlen($n) <= 253
        && preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\.?\z/', $n)) {
        return array(rtrim($n, '.'), strtolower(rtrim($n, '.')));
    }
    return array('', '');
}

/** Ist die Bindung eine Ruecklaufadresse (127.0.0.0/8, ::1)? */
function dk_port_ruecklauf($ip)
{
    return strncmp($ip, '127.', 4) === 0 || $ip === '::1' || strtolower($ip) === 'localhost'
        || strtolower($ip) === '::ffff:127.0.0.1';
}

/**
 * Die Ports eines Containers als fertiges, maskiertes HTML fuer die
 * Uebersicht. $seitenhost = dk_seitenhost().
 */
function dk_ports_html($c, $seitenhost = null)
{
    if (empty($c['laeuft']) || !isset($c['ports']) || $c['ports'] === '') { return ''; }
    list($host, $hostblank) = ($seitenhost === null) ? dk_seitenhost() : $seitenhost;
    $eigene = array();
    if ($hostblank !== '') { $eigene[] = $hostblank; }
    $sa = isset($_SERVER['SERVER_ADDR']) && is_string($_SERVER['SERVER_ADDR']) ? $_SERVER['SERVER_ADDR'] : '';
    if ($sa !== '' && filter_var($sa, FILTER_VALIDATE_IP) !== false) { $eigene[] = strtolower($sa); }

    $links = array();
    $texte = array();
    foreach (dk_ports_zerlegen($c['ports']) as $p) {
        $ip = strtolower($p['ip']);
        $anzeige = ($p['ip'] !== '' ? (strpos($p['ip'], ':') !== false ? '[' . $p['ip'] . ']' : $p['ip']) . ':' : '')
                 . $p['hport'] . ($p['hbis'] ? '-' . $p['hbis'] : '')
                 . '->' . $p['cport'] . ($p['cbis'] ? '-' . $p['cbis'] : '') . '/' . $p['proto'];
        if (dk_port_ruecklauf($ip)) {
            $texte[$anzeige] = sprintf(dk_t('EINST.PORT_LOKAL'), $anzeige);
            continue;
        }
        $offen = ($ip === '' || $ip === '0.0.0.0' || $ip === '::' || in_array($ip, $eigene, true));
        if (!$offen || $p['proto'] !== 'tcp' || $p['hbis'] || $p['cbis'] || $host === ''
            || $p['hport'] < 1 || $p['hport'] > 65535) {
            $texte[$anzeige] = $anzeige;
            continue;
        }
        $schema = in_array($p['cport'], array(443, 8443, 9443), true) ? 'https' : 'http';
        $url = $schema . '://' . $host . ':' . $p['hport'] . '/';
        // 0.0.0.0 und :: nennen denselben Port zweimal - ein Link genuegt.
        $links[$url] = '<a href="' . dk_e($url) . '" target="_blank" rel="noopener">' . dk_e($url) . '</a>';
    }
    $teile = array_values($links);
    foreach ($texte as $t) {
        $teile[] = '<span class="sm-hilfe">' . dk_e($t) . '</span>';
    }
    return implode('<br>', $teile);
}

/* ---------------- Der eigene Container (C1, Entscheidung 9) ----------------
 *
 * Bis 1.3.9 erkannte das Plugin "seinen" Portainer allein am Feld
 * portainer_name. Gemessen im Pruefstand: mit dem Namen des MG-Gateways im
 * Feld startete der Knopf "Portainer neu starten" das Gateway neu, und die
 * Deinstallation hielt es an und loeschte es. Ein Eintrag im Feld oder eine
 * fremde Sicherung genuegte.
 *
 * Seit 1.3.9 gilt (Entscheidung des Hausherrn, 30.09.2026):
 *   - Mit Label de.loxberry.plugin.folder=<ordner> UND
 *     de.loxberry.plugin.name=dockerng: das ist unserer. postroot.sh legt
 *     den Container mit beiden Labels an.
 *   - Ohne Label (Altbestand vor 1.3.9): nur ein Container, der portainer
 *     HEISST und aus einem Abbild portainer/portainer-* STAMMT.
 *   - Alles andere wird nicht angefasst; stattdessen gibt es einen Hinweis
 *     mit Namen und Grund.
 * Dieselbe Funktion benutzen der Knopf, bin/dk_eigen.php (fuer
 * uninstall/uninstall und postroot.sh), der Endpunkt und der Reiter Test.
 */

/** Urteil ueber EINEN Container aus 'docker inspect': array(eigen, grund, name, abbild). */
function dk_eigen_urteil($info, $ordner)
{
    $name = isset($info['Name']) ? ltrim((string) $info['Name'], '/') : '';
    $bild = isset($info['Config']['Image']) ? (string) $info['Config']['Image'] : '';
    $l = (isset($info['Config']['Labels']) && is_array($info['Config']['Labels']))
        ? $info['Config']['Labels'] : array();
    $lf = isset($l['de.loxberry.plugin.folder']) ? (string) $l['de.loxberry.plugin.folder'] : '';
    $ln = isset($l['de.loxberry.plugin.name']) ? (string) $l['de.loxberry.plugin.name'] : '';
    if ($lf === (string) $ordner && $ln === 'dockerng') {
        return array(true, 'LABEL', $name, $bild);
    }
    foreach ($l as $k => $v) {
        if (strpos((string) $k, 'de.loxberry.plugin.') === 0) {
            return array(false, 'FREMDES_LABEL', $name, $bild);
        }
    }
    $portainerbild = preg_match('#^(docker\.io/)?portainer/portainer-[a-z0-9._-]+([:@]\S*)?\z#i', $bild) === 1;
    if ($name === 'portainer' && $portainerbild) {
        return array(true, 'ALTBESTAND', $name, $bild);
    }
    return array(false, $portainerbild ? 'FREMDER_NAME' : 'FREMDES_ABBILD', $name, $bild);
}

/**
 * Den eigenen Container finden.
 * Rueckgabe array(ok, eigen, fremde):
 *   ok     false = Docker war nicht zu fragen - dann wird NICHTS angefasst;
 *   eigen  array(name, grund LABEL|ALTBESTAND, abbild) oder null;
 *   fremde Liste array(name, grund, abbild) - andere Portainer-Abbilder, ein
 *          fremder Container namens portainer, ein zweiter eigener.
 */
function dk_eigener_container($frisch = false, $ordner = null)
{
    static $merk = array();
    $ordner = ($ordner === null) ? dk_paths()['plugin'] : (string) $ordner;
    if (!$frisch && isset($merk[$ordner])) { return $merk[$ordner]; }
    $nicht = array(false, null, array());
    if (dk_bin() === '') { return $merk[$ordner] = $nicht; }
    list($ok) = dk_zustand($frisch);
    if (!$ok) { return $merk[$ordner] = $nicht; }

    // 1. Wer traegt das eigene Label? (Ein Filter ohne Leerzeichen - er
    //    kommt unter jeder Schale heil an.)
    list($roh, $fehler, $code) = dk_ausfuehren('docker ps -a -q --no-trunc --filter '
        . escapeshellarg('label=de.loxberry.plugin.folder=' . $ordner));
    if ($code !== 0) { return $merk[$ordner] = $nicht; }
    $kand = array();
    foreach (preg_split('/\s+/', trim($roh)) as $id) {
        if (preg_match('/^[0-9a-f]{12,64}\z/', $id)) { $kand[] = $id; }
    }
    // 2. Kandidaten fuer den Altbestand und fuer den Hinweis: der Name
    //    portainer und jedes Portainer-Abbild.
    foreach (dk_container($frisch) as $c) {
        if ($c['name'] === 'portainer' || stripos($c['image'], 'portainer/portainer-') !== false) {
            $kand[] = $c['name'];
        }
    }
    $kand = array_values(array_unique($kand));
    if (!$kand) { return $merk[$ordner] = array(true, null, array()); }
    list($js, $fehler, $code) = dk_ausfuehren('docker inspect --type container -- '
        . implode(' ', array_map('escapeshellarg', $kand)));
    $d = json_decode($js, true);
    if (!is_array($d)) { return $merk[$ordner] = $nicht; }
    $eigen = null;
    $fremde = array();
    $gesehen = array();
    foreach ($d as $info) {
        if (!is_array($info)) { continue; }
        list($ist, $grund, $name, $bild) = dk_eigen_urteil($info, $ordner);
        if ($name === '' || isset($gesehen[$name])) { continue; }
        $gesehen[$name] = 1;
        if (!$ist) { $fremde[] = array($name, $grund, $bild); continue; }
        if ($eigen === null) {
            $eigen = array($name, $grund, $bild);
        } elseif ($grund === 'LABEL' && $eigen[1] !== 'LABEL') {
            // Ein Label schlaegt den Altbestand.
            $fremde[] = array($eigen[0], 'ZWEITER', $eigen[2]);
            $eigen = array($name, $grund, $bild);
        } else {
            $fremde[] = array($name, 'ZWEITER', $bild);
        }
    }
    return $merk[$ordner] = array(true, $eigen, $fremde);
}

/** Klartext zu den Containern, die nicht angefasst werden - fuer Meldungen (maskiert). */
function dk_eigen_hinweis($fremde)
{
    $teile = array();
    foreach ((array) $fremde as $f) {
        $teile[] = sprintf(dk_t('EIGEN.FREMD_EINTRAG'), dk_e($f[0]), dk_e($f[2]),
                           dk_e(dk_t('EIGEN.GRUND_' . $f[1])));
    }
    return implode(' ', $teile);
}

/**
 * Der bei der Installation VORGEGEBENE Einrichtungstoken, oder Leerstring.
 *
 * postroot.sh legt ihn mit --setup-token fest und schreibt ihn nach
 * config/plugins/<ordner>/setup_token (0600). Damit entfaellt das Fischen im
 * Containerprotokoll - und der Wert ueberlebt einen Neustart des Containers,
 * weil er in dessen Befehlszeile steht.
 *
 * Eigene Datei, nicht dockerng.json: ein Wert, ein Zweck.
 *
 * BERICHTIGT in 1.3.9 (I5): hier stand, die Datei "darf mit dem Container
 * verschwinden". Verschwunden ist sie aber mit jedem UPGRADE - der Installer
 * raeumt config/plugins/<ordner>/ ab, der Container behaelt den Token in
 * seiner Befehlszeile (in WSL gemessen: vor dem Upgrade vorhanden, danach
 * fehlt). Seit 1.3.9 liegt eine Zweitschrift (0600) neben dem Ordner;
 * preupgrade.sh sichert, postinstall.sh spielt bei einer Aktualisierung
 * zurueck, die Deinstallation raeumt sie ab.
 */
function dk_setup_token_vorgegeben()
{
    $f = dk_paths()['configdir'] . '/setup_token';
    if (!@is_file($f)) { return ''; }
    $t = trim((string) @file_get_contents($f));
    return preg_match('/^[A-Za-z0-9._\-]{6,128}$/', $t) ? $t : '';
}

function dk_setup_token()
{
    $v = dk_setup_token_vorgegeben();
    if ($v !== '') { return $v; }
    $roh = dk_portainer_log(400);
    foreach (array('/setup_token=([A-Za-z0-9._\-]{6,})/i',
                   '/setup[ _-]?token["\']?\s*[:=]\s*["\']?([A-Za-z0-9._\-]{6,})/i') as $muster) {
        if (preg_match_all($muster, $roh, $tr)) { return end($tr[1]); }
    }
    return '';
}

/**
 * Neu starten und einen FRISCHEN Setup-Token holen.
 *
 * Bis 1.2.3 lief das so: docker restart, drei Sekunden warten, docker logs
 * --tail 400 durchsuchen, letzten Treffer nehmen. Ein Neustart loescht das
 * Containerprotokoll aber NICHT - in denselben 400 Zeilen stehen die Ausgaben
 * von vor und nach dem Neustart. Braucht Portainer laenger als drei Sekunden
 * bis zur Ausgabe des neuen Tokens - auf einem Raspberry Pi der Regelfall -,
 * dann war der letzte Treffer der ALTE, laengst abgelaufene Token. Die
 * Oberflaeche zeigte ihn gross an und schrieb darunter, das Einrichten sei
 * jetzt fuenf Minuten lang moeglich. Portainer lehnte ihn ab.
 *
 * Jetzt wird der Token VOR dem Neustart gemerkt und danach so lange gewartet,
 * bis ein ANDERER auftaucht. Ausserdem wird der Rueckgabewert des Neustarts
 * ausgewertet, statt ihn zu verwerfen: "Neustart fehlgeschlagen" und "kein
 * Token gefunden" sind zwei verschiedene Auskuenfte.
 *
 * Rueckgabe: array(neustart_ok, token). Token '' heisst: keiner gefunden -
 * bei einem bereits eingerichteten Portainer der Normalfall, kein Fehler.
 */
function dk_portainer_neustart($wartesekunden = 20)
{
    /* Rueckgabe seit 1.3.9: array(neustart_ok, token, grund, name).
     * grund: OK | NICHT_PRUEFBAR | KEIN_EIGENER | FEHLGESCHLAGEN.
     * Neu gestartet wird NUR der eigene Container (C1) - mit '--' vor dem
     * Namen (C6). Bis 1.3.9 nahm der Knopf den Namen aus dem Feld
     * portainer_name und startete gemessen auch das MG-Gateway neu. */
    list($ok, $eigen) = dk_eigener_container(true);
    if (!$ok) { return array(false, '', 'NICHT_PRUEFBAR', ''); }
    if ($eigen === null) { return array(false, '', 'KEIN_EIGENER', ''); }
    $name = $eigen[0];

    /* Ist der Token vorgegeben (ab 1.3.0 der Regelfall), aendert er sich beim
     * Neustart NICHT - er steht in der Befehlszeile des Containers. */
    $fest = dk_setup_token_vorgegeben();
    $vorher = ($fest !== '') ? $fest : dk_setup_token();

    list($aus, $fehler, $code) = dk_ausfuehren('docker restart -- ' . escapeshellarg($name));
    if ($code !== 0) {
        dk_log('Container ' . $name . ' liess sich nicht neu starten '
            . '(Rueckgabewert ' . $code . '): ' . ($fehler !== '' ? $fehler : 'ohne Meldung'));
        return array(false, '', 'FEHLGESCHLAGEN', $name);
    }
    dk_log('Container ' . $name . ' neu gestartet (' . ($eigen[1] === 'LABEL'
        ? 'am Label erkannt' : 'Altbestand: Name und Abbild') . ').');
    dk_zustand(true);
    dk_container(true);
    if ($fest !== '') {
        sleep(3);
        return array(true, $fest, 'OK', $name);
    }

    $ende = time() + max(3, (int) $wartesekunden);
    do {
        sleep(2);
        $jetzt = dk_setup_token();
        if ($jetzt !== '' && $jetzt !== $vorher) {
            return array(true, $jetzt, 'OK', $name);
        }
    } while (time() < $ende);

    // Nichts Neues aufgetaucht. Den alten NICHT ausgeben - er ist abgelaufen.
    return array(true, '', 'OK', $name);
}

function dk_portainer_laeuft()
{
    // Der EIGENE Container (C1). Ob er laeuft, sagt die Containerliste:
    // ein pausierter Container ist dort nicht 'running' (docker inspect
    // meldete ihn als Running=true).
    list($ok, $eigen) = dk_eigener_container();
    if (!$ok || $eigen === null) { return false; }
    foreach (dk_container() as $c) {
        if ($c['name'] === $eigen[0]) { return $c['laeuft'] === 1; }
    }
    return false;
}

/**
 * Auf welchem Port ist Portainer wirklich erreichbar?
 *
 * Bis 1.2.3 war das Feld "Port der Portainer-Oberflaeche" ein Bedienelement
 * ohne Wirkung: postroot.sh verdrahtet -p=9000:9000 fest, das Feld aenderte
 * ausschliesslich das Ziel des Oeffnen-Knopfes. Wer wegen einer Portbelegung
 * 9001 eintrug und speicherte, bekam beim Klick "Verbindung abgelehnt". Genau
 * das, was die plugin.cfg an anderer Stelle (CUSTOM_LOGLEVELS) als schlimmer
 * als gar kein Bedienelement bezeichnet.
 *
 * Gefragt wird jetzt der Container selbst. Der eingestellte Wert bleibt die
 * Rueckfallebene fuer den Fall, dass Docker nicht ansprechbar ist oder der
 * Container gar nicht laeuft - und die Oberflaeche sagt, welcher der beiden
 * Werte gerade gilt.
 *
 * Rueckgabe: array(port, gemessen, schema) - gemessen=1 heisst: vom Container.
 * Das Schema ergibt sich aus dem CONTAINER-Port, nicht aus dem Hostport:
 * postroot.sh gibt 9000 (HTTP, mit --http-enabled) und 9443 (HTTPS) frei.
 */
function dk_portainer_port()
{
    /* SEIT 1.3.9 (C12) aus dk_portainer_ports_ist(): die Ports, die der
     * eigene Container WIRKLICH gebunden hat (docker inspect, auch bei einem
     * angehaltenen Container). Rueckgabe wie bisher array(port, gemessen,
     * schema): zuerst HTTP, sonst HTTPS, sonst die Einstellung. */
    static $p = null;
    if ($p !== null) { return $p; }
    $cfg = dk_config();
    $vorgabe = (int) $cfg['portainer_port'];
    list($ok, $h, $s) = dk_portainer_ports_ist();
    if ($ok && $h > 0) { return $p = array($h, 1, 'http'); }
    if ($ok && $s > 0) { return $p = array($s, 1, 'https'); }
    return $p = array($vorgabe, 0, 'http');
}

/**
 * Die Ports des EIGENEN Containers aus 'docker inspect' (C12).
 * Rueckgabe array(ok, http, https); -1 = nicht gebunden. ok false: kein
 * eigener Container oder Docker nicht zu fragen.
 */
function dk_portainer_ports_ist()
{
    static $e = null;
    if ($e !== null) { return $e; }
    list($ok, $eigen) = dk_eigener_container();
    if (!$ok || $eigen === null) { return $e = array(false, -1, -1); }
    list($aus, $fehler, $code) = dk_ausfuehren('docker inspect --type container --format '
        . escapeshellarg('{{json .HostConfig.PortBindings}}') . ' -- ' . escapeshellarg($eigen[0]));
    $d = json_decode(trim($aus), true);
    if ($code !== 0 || !is_array($d)) { return $e = array($code === 0 && trim($aus) === 'null', -1, -1); }
    $h = -1;
    $s = -1;
    foreach (array('9000/tcp' => 'h', '9443/tcp' => 's') as $innen => $wohin) {
        if (!isset($d[$innen]) || !is_array($d[$innen])) { continue; }
        foreach ($d[$innen] as $b) {
            $hp = (is_array($b) && isset($b['HostPort']) && is_string($b['HostPort'])) ? $b['HostPort'] : '';
            if (preg_match('/^\d{1,5}\z/', $hp) && (int) $hp >= 1 && (int) $hp <= 65535) {
                if ($wohin === 'h') { $h = (int) $hp; } else { $s = (int) $hp; }
                break;
            }
        }
    }
    return $e = array(true, $h, $s);
}

/**
 * Welche TCP-Ports lauschen auf diesem Rechner? (C12)
 * Zuerst 'ss -ltnH', sonst /proc/net/tcp und tcp6 (Zustand 0A = LISTEN).
 * Keine Probe ins Netz. Rueckgabe array(ok, Liste der Ports).
 */
function dk_ports_belegt()
{
    $a = array();
    $rc = 1;
    @exec(dk_zeitvorsatz(5) . 'ss -ltnH 2>' . (DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null'), $a, $rc);
    if ($rc === 0) {
        $ports = array();
        foreach ($a as $z) {
            $f = preg_split('/\s+/', trim($z));
            if (count($f) >= 4 && preg_match('/:(\d{1,5})\z/', $f[3], $m)) { $ports[] = (int) $m[1]; }
        }
        return array(true, array_values(array_unique($ports)));
    }
    $gelesen = false;
    $ports = array();
    foreach (array('/proc/net/tcp', '/proc/net/tcp6') as $f) {
        $roh = @file_get_contents($f);
        if ($roh === false) { continue; }
        $gelesen = true;
        foreach (explode("\n", $roh) as $z) {
            $t = preg_split('/\s+/', trim($z));
            if (count($t) < 4 || $t[3] !== '0A') { continue; }
            $teil = explode(':', $t[1]);
            if (count($teil) === 2 && preg_match('/^[0-9A-Fa-f]{4}\z/', $teil[1])) { $ports[] = hexdec($teil[1]); }
        }
    }
    return array($gelesen, array_values(array_unique($ports)));
}

/**
 * Den EIGENEN Portainer mit den eingestellten Ports neu anlegen (C12).
 * Nur der eigene Container (Entscheidung 9); /opt/portainer bleibt (die
 * Daten liegen dort, nicht im Container). Kein Ausweichen: ist ein
 * gewuenschter Port belegt, geschieht nichts.
 * Rueckgabe array(ok, grund, name, detail); grund OK | NICHT_PRUEFBAR |
 * KEIN_EIGENER | PORTS | PORTS_UNKLAR | PORT_BELEGT | RM | RUN.
 *
 * $ports (Verbesserungsbau 30.09.2026, a1): array(http, https) statt der
 * Einstellung. Die Aktualisierung des Abbilds legt den Container mit den
 * Ports an, die er WIRKLICH hat - "dieselben Einstellungen" -, nicht mit
 * einer Aenderung der Einstellung, die noch nicht angewandt ist.
 */
function dk_portainer_neu_anlegen($ports = null)
{
    $marke = dk_umbau_datei();
    if (@is_dir(dirname($marke))) { @file_put_contents($marke, (string) time()); }
    try {
        return dk_portainer_ersetzen($ports);
    } finally {
        @unlink($marke);
    }
}

/** Liegt, solange das Plugin seinen Portainer selbst anhaelt und ersetzt; der Minutentakt urteilt dann nicht. */
function dk_umbau_datei()
{
    return dk_paths()['datadir'] . '/portainer_umbau';
}

function dk_umbau_laeuft()
{
    $seit = @is_file(dk_umbau_datei()) ? (int) @file_get_contents(dk_umbau_datei()) : 0;
    return $seit > 0 && abs(time() - $seit) < 300;
}

function dk_portainer_ersetzen($ports)
{
    list($ok, $eigen) = dk_eigener_container(true);
    if (!$ok) { return array(false, 'NICHT_PRUEFBAR', '', ''); }
    if ($eigen === null) { return array(false, 'KEIN_EIGENER', '', ''); }
    $name = $eigen[0];
    $bild = $eigen[2];
    if (!dk_name_gueltig($name) || !preg_match('#^[A-Za-z0-9][A-Za-z0-9._/:@-]{0,254}\z#', $bild)) {
        return array(false, 'RM', $name, 'Name oder Abbild unbrauchbar');
    }
    $cfg = dk_config();
    $h = (int) $cfg['portainer_port'];
    $s = (int) $cfg['portainer_https_port'];
    if (is_array($ports) && count($ports) === 2) {
        $h = (int) $ports[0];
        $s = (int) $ports[1];
    }
    if ($h < 1024 || $h > 65535 || $s < 1024 || $s > 65535 || $h === $s) {
        return array(false, 'PORTS', $name, '');
    }
    list(, $ist_h, $ist_s) = dk_portainer_ports_ist();
    list($bok, $belegt) = dk_ports_belegt();
    if (!$bok) { return array(false, 'PORTS_UNKLAR', $name, ''); }
    foreach (array($h, $s) as $pt) {
        // Was der eigene Container selbst haelt, wird mit ihm frei.
        if (in_array($pt, $belegt, true) && $pt !== $ist_h && $pt !== $ist_s) {
            return array(false, 'PORT_BELEGT', $name, (string) $pt);
        }
    }
    $token = dk_setup_token_vorgegeben();
    /* Nachtrag 01.10.2026: die Volumes des ALTEN Containers (HostConfig.Binds)
     * statt fest /opt/portainer - ein Altbestand mit anderem Datenort behaelt
     * seine Daten. Ohne lesbares Ziel /data wird nichts angefasst. */
    list($aus, $fehler, $code) = dk_ausfuehren('docker inspect --type container --format '
        . escapeshellarg('{{json .HostConfig.Binds}}') . ' -- ' . escapeshellarg($name));
    $binds = json_decode(trim($aus), true);
    $vol = '';
    $daten = false;
    if ($code === 0 && is_array($binds)) {
        foreach ($binds as $b) {
            if (!is_string($b) || !preg_match('#^[A-Za-z0-9_./-]+:(/[A-Za-z0-9_./-]*)(:[a-z,]+)?\z#', $b, $bm)) {
                $daten = false;
                $vol = '';
                break;
            }
            if ($bm[1] === '/data') { $daten = true; }
            $vol .= ' --volume=' . escapeshellarg($b);
        }
    }
    if (!$daten) {
        return array(false, 'VOLUMES', $name, '');
    }
    /* Nachtrag 01.10.2026 (sicheres Neuanlegen): bis hierher stand
     * "docker rm -f" vor "docker run" - scheiterte run, war Portainer fort
     * (gemessen im Verbesserungsbau, Fall F8). Jetzt: anhalten, umbenennen,
     * neu anlegen; erst bei Erfolg den alten entfernen, sonst den neuen
     * entfernen, den alten zurueckbenennen und starten. */
    $altname = substr($name, 0, 40) . '-alt-' . date('YmdHis');
    list($aus, $fehler, $code) = dk_ausfuehren('docker stop -t 20 -- ' . escapeshellarg($name), 60);
    if ($code !== 0) {
        dk_log('Neu anlegen: der Container ' . $name . ' liess sich nicht anhalten (Rueckgabewert '
            . $code . '): ' . ($fehler !== '' ? $fehler : 'ohne Meldung'));
        return array(false, 'RM', $name, $fehler !== '' ? $fehler : 'rc ' . $code);
    }
    list($aus, $fehler, $code) = dk_ausfuehren('docker rename ' . escapeshellarg($name) . ' ' . escapeshellarg($altname), 30);
    if ($code !== 0) {
        dk_ausfuehren('docker start -- ' . escapeshellarg($name), 60);
        dk_log('Neu anlegen: der Container ' . $name . ' liess sich nicht umbenennen (Rueckgabewert '
            . $code . '): ' . ($fehler !== '' ? $fehler : 'ohne Meldung') . ' - wieder gestartet.');
        return array(false, 'RM', $name, $fehler !== '' ? $fehler : 'rc ' . $code);
    }
    $befehl = 'docker run' . $vol
        . ' -p=' . $h . ':9000 -p=' . $s . ':9443 --name=' . escapeshellarg($name)
        . ' --restart=unless-stopped --detach=true'
        . ' --label=' . escapeshellarg('de.loxberry.plugin.folder=' . dk_paths()['plugin'])
        . ' --label=de.loxberry.plugin.name=dockerng '
        . escapeshellarg($bild) . ' --http-enabled'
        . ($token !== '' ? ' --setup-token ' . escapeshellarg($token) : '');
    list($aus, $fehler, $code) = dk_ausfuehren($befehl, 120);
    if ($code !== 0) {
        $grund = ($fehler !== '' ? $fehler : 'rc ' . $code);
        // Zurueck: den neuen (falls halb angelegt) weg, den alten zurueck.
        dk_ausfuehren('docker rm -f -- ' . escapeshellarg($name), 60);
        list(, , $c1) = dk_ausfuehren('docker rename ' . escapeshellarg($altname) . ' ' . escapeshellarg($name), 30);
        list(, , $c2) = ($c1 === 0) ? dk_ausfuehren('docker start -- ' . escapeshellarg($name), 60) : array('', '', 1);
        dk_zustand(true);
        dk_container(true);
        if ($c1 === 0 && $c2 === 0) {
            dk_log('Neu anlegen: docker run scheiterte (Rueckgabewert ' . $code . '): ' . $grund
                . ' - der bisherige Container ' . $name . ' laeuft wieder unveraendert.');
            return array(false, 'RUN', $name, $grund);
        }
        dk_log('Neu anlegen: docker run scheiterte (' . $grund . '), und der bisherige Container liess sich nicht '
            . 'zurueckholen (umbenennen rc ' . $c1 . ', starten rc ' . $c2 . '). Er liegt als ' . ($c1 === 0 ? $name : $altname) . ' bereit.');
        return array(false, 'RUN_ALT', $name, $grund . '; ' . ($c1 === 0 ? $name : $altname));
    }
    list(, $fehler, $code) = dk_ausfuehren('docker rm -f -- ' . escapeshellarg($altname), 60);
    if ($code !== 0) {
        dk_log('Neu anlegen: der alte Container ' . $altname . ' liess sich nicht entfernen (Rueckgabewert '
            . $code . '): ' . ($fehler !== '' ? $fehler : 'ohne Meldung') . ' - bitte in Portainer entfernen.');
    }
    dk_log('Container ' . $name . ' neu angelegt (HTTP ' . $h . ', HTTPS ' . $s . ', Abbild ' . $bild
        . ', Labels gesetzt, Volumes des alten Containers beibehalten).');
    dk_zustand(true);
    dk_container(true);
    return array(true, 'OK', $name, $h . '/' . $s);
}

/* ---------------- Portainer-Abbild aktualisieren (Verbesserungsbau 30.09.2026, a1) ----------------
 *
 * Vorbild MGiSmart 1.1.19 (mg_gw_aktualisieren, bin/gateway_vorgang.php).
 * Nur auf Knopfdruck, im Hintergrund (bin/dk_vorgang.php aktualisieren),
 * nie im Seitenaufruf und nie aus dem Minutentakt: docker pull dauert auf
 * einem Raspberry Pi Minuten. Angefasst wird NUR der eigene Container MIT
 * Label (dk_eigen_urteil: LABEL); ein Altbestand ohne Label und jeder
 * fremde Container bleiben unberuehrt (Entscheidung 9, Bauliste a1).
 *   1. docker pull <Abbild des eigenen Containers>, Frist DK_PULL_SEK.
 *   2. Vorher = die Kennung, mit der der Container laeuft (inspect .Image);
 *      nachher = die Kennung des Abbilds nach dem Holen (image inspect .Id).
 *      Gleich -> "schon aktuell", nichts neu angelegt.
 *   3. Sonst dk_portainer_neu_anlegen() mit den Ports, die der Container
 *      jetzt hat: derselbe Name, dieselben Ports, Labels, Einrichtungstoken,
 *      /opt/portainer bleibt.
 * ================================================================== */

define('DK_PULL_SEK', 900);

/** Die Zustandsdatei des Hintergrundvorgangs (0600, Datenordner). */
function dk_vorgang_datei()
{
    return dk_paths()['datadir'] . '/portainer_vorgang.json';
}

function dk_vorgang_schreiben(array $d)
{
    $p = dk_paths();
    if (!@is_dir($p['datadir'])) { @mkdir($p['datadir'], 0755, true); }
    return dk_json_schreiben(dk_vorgang_datei(), $d, 0600);
}

/** Laeuft der Prozess $pid wirklich als bin/dk_vorgang.php? (argumentweise) */
function dk_vorgang_prozess($pid)
{
    $pid = (int) $pid;
    if ($pid <= 0 || !@is_readable('/proc/' . $pid . '/cmdline')) { return false; }
    $a = explode("\0", (string) @file_get_contents('/proc/' . $pid . '/cmdline'));
    return isset($a[1]) && basename($a[1]) === 'dk_vorgang.php'
        && preg_match('#(^|/)php[0-9.]*\z#', (string) $a[0]) === 1;
}

/**
 * Der Stand des Vorgangs. zustand: keiner | gestartet | laeuft | fertig |
 * fehler | abgebrochen. "abgebrochen": die Datei sagt "laeuft", der Prozess
 * ist aber fort - oder er ist nach 20 s nie angelaufen.
 */
function dk_vorgang()
{
    $d = dk_json_lesen(dk_vorgang_datei());
    if (!isset($d['zustand']) || !is_string($d['zustand'])) { return array('zustand' => 'keiner'); }
    $d += array('start' => 0, 'ende' => 0, 'pid' => 0, 'meldung' => '', 'art' => '');
    if ($d['zustand'] === 'laeuft' && !dk_vorgang_prozess($d['pid'])) { $d['zustand'] = 'abgebrochen'; }
    if ($d['zustand'] === 'gestartet' && time() - (int) $d['start'] > 20) { $d['zustand'] = 'abgebrochen'; }
    return $d;
}

function dk_vorgang_laeuft()
{
    return in_array(dk_vorgang()['zustand'], array('gestartet', 'laeuft'), true);
}

/** Das Programm des Vorgangs: installiert unter bin/plugins/<ordner>/, sonst im Archiv. */
function dk_vorgang_programm()
{
    $p = dk_paths();
    $k = $p['home'] . '/bin/plugins/' . $p['plugin'] . '/dk_vorgang.php';
    if (@is_file($k)) { return $k; }
    return dirname(dirname(__DIR__)) . '/bin/dk_vorgang.php';
}

/**
 * Den Vorgang im Hintergrund starten. Kein Warten im Seitenaufbau. Die
 * Pruefung "laeuft schon?" und das Anlegen der Zustandsdatei stehen unter
 * einer kurzen Sperre (zwei Klicks nacheinander starten nicht zwei
 * Vorgaenge); freigegeben wird sie VOR dem Abzweigen, damit der Vorgang
 * sie nicht erbt. Rueckgabe array(ok, satz) - Klartext ohne Auszeichnung.
 */
function dk_vorgang_starten($auftrag = 'aktualisieren')
{
    // Nachtrag 01.10.2026: zweiter Auftrag "label" (Altbestand mit Label neu anlegen).
    if (!in_array($auftrag, array('aktualisieren', 'label'), true)) {
        return array(false, dk_t('VORGANG.START'));
    }
    $p = dk_paths();
    if (!@is_dir($p['datadir'])) { @mkdir($p['datadir'], 0755, true); }
    $sperrdatei = $p['datadir'] . '/portainer_vorgang.lock';
    $sperre = @fopen($sperrdatei, 'ce');
    if ($sperre === false) { $sperre = @fopen($sperrdatei, 'c'); }
    if ($sperre === false) { return array(false, dk_t('VORGANG.DATEI')); }
    if (!flock($sperre, LOCK_EX | LOCK_NB)) {
        fclose($sperre);
        return array(false, dk_t('VORGANG.LAEUFT_SCHON'));
    }
    $grund = '';
    $prog = dk_vorgang_programm();
    if (dk_vorgang_laeuft()) {
        $grund = dk_t('VORGANG.LAEUFT_SCHON');
    } elseif (!@is_file($prog) || !function_exists('proc_open')) {
        $grund = sprintf(dk_t('VORGANG.FEHLT'), $prog);
    } elseif (!dk_vorgang_schreiben(array('vorgang' => $auftrag, 'zustand' => 'gestartet',
            'start' => time(), 'pid' => 0, 'meldung' => ''))) {
        $grund = dk_t('VORGANG.DATEI');
    }
    flock($sperre, LOCK_UN);
    fclose($sperre);
    if ($grund !== '') { return array(false, $grund); }
    $desk = array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'),
                  2 => array('file', '/dev/null', 'w'));
    $pipes = array();
    // setsid loest den Vorgang vom Webserver; "&" laesst die Schale sofort enden.
    $proc = @proc_open(array('sh', '-c', 'setsid "$0" "$@" </dev/null >/dev/null 2>&1 &',
        'php', $prog, $auftrag), $desk, $pipes);
    if (!is_resource($proc)) {
        dk_vorgang_schreiben(array('vorgang' => $auftrag, 'zustand' => 'fehler', 'start' => time(),
            'ende' => time(), 'pid' => 0, 'art' => 'fehler', 'meldung' => dk_t('VORGANG.START')));
        return array(false, dk_t('VORGANG.START'));
    }
    proc_close($proc);
    dk_log('Portainer ' . ($auftrag === 'label' ? 'mit Label neu anlegen' : 'aktualisieren')
        . ': Hintergrundvorgang gestartet.');
    for ($i = 0; $i < 20; $i++) {
        if (dk_vorgang()['zustand'] !== 'gestartet') { break; }
        usleep(100000);
    }
    return array(true, dk_t($auftrag === 'label' ? 'VORGANG.GESTARTET_LABEL' : 'VORGANG.GESTARTET'));
}

/**
 * Nachtrag 01.10.2026 (Offen 1): den eigenen ALTBESTAND ohne Label mit
 * denselben Ports, Volumes und Token neu anlegen und dabei die Labels
 * vergeben - danach gibt es den Knopf zum Aktualisieren. Vom
 * Hintergrundvorgang gerufen (bin/dk_vorgang.php label). Nur ein
 * Altbestand nach Entscheidung 9 (Name portainer UND Abbild
 * portainer/portainer-*); jeder andere Container bleibt unberuehrt.
 * Rueckgabe array(ok, satz, art) wie dk_portainer_aktualisieren().
 */
function dk_portainer_label_anlegen()
{
    list($ok, , $grundtext) = dk_zustand(true);
    if (!$ok) { return array(false, sprintf(dk_t('AKT.DOCKER'), $grundtext), 'fehler'); }
    list($eok, $eigen) = dk_eigener_container(true);
    if (!$eok) { return array(false, dk_t('AKT.NICHT_PRUEFBAR'), 'fehler'); }
    if ($eigen === null) { return array(false, dk_t('AKT.KEIN_EIGENER'), 'fehler'); }
    if ($eigen[1] === 'LABEL') { return array(true, sprintf(dk_t('AKT.LABEL_SCHON'), $eigen[0]), 'aktuell'); }
    if ($eigen[1] !== 'ALTBESTAND') { return array(false, dk_t('AKT.KEIN_EIGENER'), 'fehler'); }
    list($pi_ok, $pi_h, $pi_s) = dk_portainer_ports_ist();
    $ports = ($pi_ok && $pi_h > 0 && $pi_s > 0) ? array($pi_h, $pi_s) : null;
    list($na_ok, $na_grund, $na_name, $na_detail) = dk_portainer_neu_anlegen($ports);
    if (!$na_ok) {
        $t = dk_t('FEHLER.NEU_ANLEGEN_' . $na_grund);
        $t = ($na_grund === 'PORT_BELEGT') ? sprintf($t, (int) $na_detail) : sprintf($t, $na_name, $na_detail);
        return array(false, sprintf(dk_t('AKT.LABEL_FEHLER'), trim(strip_tags($t))), 'fehler');
    }
    $np = explode('/', $na_detail);
    return array(true, sprintf(dk_t('AKT.LABEL_NEU'), $na_name, (int) $np[0],
        (int) (isset($np[1]) ? $np[1] : 0)), 'neu');
}

/** Die Kennung eines Abbilds (docker image inspect), oder ''. */
function dk_abbild_kennung($bild)
{
    list($aus, $fehler, $code) = dk_ausfuehren('docker image inspect --format '
        . escapeshellarg('{{.Id}}') . ' -- ' . escapeshellarg($bild));
    $id = trim($aus);
    return ($code === 0 && preg_match('/^(sha256:)?[0-9a-f]{12,64}\z/', $id)) ? $id : '';
}

/** Eine Kennung kurz fuer Menschen: sha256: und zwoelf Zeichen. */
function dk_kennung_kurz($id)
{
    if (preg_match('/^(sha256:)?([0-9a-f]{12})[0-9a-f]*\z/', (string) $id, $m)) {
        return 'sha256:' . $m[2];
    }
    return dk_t('AKT.UNBEKANNT');
}

/**
 * Das Abbild holen und den eigenen Container bei neuer Kennung neu anlegen.
 * Vom Hintergrundvorgang gerufen. Rueckgabe array(ok, satz, art) mit art
 * aktuell | neu | fehler; der Satz ist Klartext ohne Auszeichnung.
 */
function dk_portainer_aktualisieren()
{
    list($ok, , $grundtext) = dk_zustand(true);
    if (!$ok) { return array(false, sprintf(dk_t('AKT.DOCKER'), $grundtext), 'fehler'); }
    list($eok, $eigen) = dk_eigener_container(true);
    if (!$eok) { return array(false, dk_t('AKT.NICHT_PRUEFBAR'), 'fehler'); }
    if ($eigen === null) { return array(false, dk_t('AKT.KEIN_EIGENER'), 'fehler'); }
    if ($eigen[1] !== 'LABEL') { return array(false, sprintf(dk_t('AKT.OHNE_LABEL'), $eigen[0]), 'fehler'); }
    $name = $eigen[0];
    $bild = $eigen[2];
    if (!dk_name_gueltig($name) || !preg_match('#^[A-Za-z0-9][A-Za-z0-9._/:@-]{0,254}\z#', $bild)) {
        return array(false, dk_t('AKT.UNBRAUCHBAR'), 'fehler');
    }
    list($aus, , $code) = dk_ausfuehren('docker inspect --type container --format '
        . escapeshellarg('{{.Image}}') . ' -- ' . escapeshellarg($name));
    $vorher = ($code === 0 && preg_match('/^(sha256:)?[0-9a-f]{12,64}\z/', trim($aus))) ? trim($aus) : '';
    // Die Ports, die er jetzt hat - VOR dem Neuanlegen gelesen.
    list($pi_ok, $pi_h, $pi_s) = dk_portainer_ports_ist();
    list($aus, $fehler, $code) = dk_ausfuehren('docker pull -- ' . escapeshellarg($bild), DK_PULL_SEK);
    if (dk_zeitueberschreitung($code)) {
        return array(false, sprintf(dk_t('AKT.PULL_ZEIT'), DK_PULL_SEK), 'fehler');
    }
    if ($code !== 0) {
        $f = preg_replace('/\s+/', ' ', trim($fehler));
        return array(false, sprintf(dk_t('AKT.PULL_FEHLER'), $code,
            meld_kuerzen($f, 200)), 'fehler');
    }
    $nachher = dk_abbild_kennung($bild);
    if ($nachher === '') { return array(false, dk_t('AKT.KEINE_KENNUNG'), 'fehler'); }
    if ($vorher !== '' && $vorher === $nachher) {
        dk_log('Portainer aktualisieren: ' . $bild . ' ist schon aktuell (' . dk_kennung_kurz($nachher)
            . '), nichts neu angelegt.');
        return array(true, sprintf(dk_t('AKT.AKTUELL'), dk_kennung_kurz($nachher)), 'aktuell');
    }
    $ports = ($pi_ok && $pi_h > 0 && $pi_s > 0) ? array($pi_h, $pi_s) : null;
    list($na_ok, $na_grund, $na_name, $na_detail) = dk_portainer_neu_anlegen($ports);
    if (!$na_ok) {
        $t = dk_t('FEHLER.NEU_ANLEGEN_' . $na_grund);
        $t = ($na_grund === 'PORT_BELEGT') ? sprintf($t, (int) $na_detail) : sprintf($t, $na_name, $na_detail);
        return array(false, sprintf(dk_t('AKT.NEU_FEHLER'), trim(strip_tags($t))), 'fehler');
    }
    $np = explode('/', $na_detail);
    dk_log('Portainer aktualisieren: neues Abbild ' . dk_kennung_kurz($nachher) . ' statt '
        . ($vorher !== '' ? dk_kennung_kurz($vorher) : 'unbekannt') . ', Container ' . $na_name . ' neu angelegt.');
    return array(true, sprintf(dk_t('AKT.NEU'), dk_kennung_kurz($nachher),
        $vorher !== '' ? dk_kennung_kurz($vorher) : dk_t('AKT.UNBEKANNT'), $na_name,
        (int) $np[0], (int) (isset($np[1]) ? $np[1] : 0)), 'neu');
}

/* ---------------- Protokoll ----------------
 *
 * Bis 1.1.0 gab es nur dk_log_lesen(). Geschrieben hat die Datei NIEMAND - der
 * Reiter Logdateien blieb deshalb dauerhaft leer, und zwar ohne dass irgendwo
 * ein Fehler sichtbar wurde. Gemeldet von einem Mitleser, am Quelltext
 * nachgeprueft und zutreffend.
 *
 * ACHTUNG, und das gehoert auch in den Reiter: <home>/log/ liegt auf dem
 * LoxBerry auf einer RAMDISK. Diese Datei ueberlebt keinen Neustart. Sie ist
 * eine Spur fuer die Fehlersuche im laufenden Betrieb, kein Archiv.
 */
function dk_log($text)
{
    /* SEIT 1.3.19 (D14): anhaengen mit LOCK_EX; gekuerzt wird ueber eine Nebendatei mit Prozessnummer und rename()
     * statt file_put_contents() auf die Datei selbst (bis 1.3.18 konnten Takt und Oberflaeche einander die
     * gekuerzte Datei halb ueberschreiben). Rotation, damit eine Dauerstoerung die Ramdisk nicht vollschreibt. */
    if (dk_log_aus()) { return false; }
    $p = dk_paths();
    if (!@is_dir($p['logdir'])) { @mkdir($p['logdir'], 0775, true); }
    clearstatcache(true, $p['log']);
    if (@is_file($p['log']) && @filesize($p['log']) > 262144) {
        $rest = array_slice(@file($p['log'], FILE_IGNORE_NEW_LINES) ?: array(), -300);
        $tmp = $p['log'] . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, implode("\n", $rest) . "\n") !== false) {
            if (!@rename($tmp, $p['log'])) { @unlink($tmp); }
        }
    }
    return @file_put_contents($p['log'],
        '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n", FILE_APPEND | LOCK_EX) !== false;
}

/**
 * Protokoll abschalten - fuer die Aufrufe als root aus den Hakenskripten
 * (bin/dk_eigen.php, --mqtt-leeren): eine Zeile von dort legte die
 * Protokolldatei root-eigen an, und danach schrieb der Minutentakt als
 * loxberry nichts mehr hinein (Installer-Pruefer J4).
 */
function dk_log_aus($setzen = null)
{
    static $aus = false;
    if ($setzen !== null) { $aus = (bool) $setzen; }
    return $aus;
}

/** Dieselbe Meldung hoechstens einmal je Zeitfenster. */
function dk_log_gebremst($schluessel, $text, $sekunden = 3600)
{
    if (dk_log_aus()) { return; }
    $p = dk_paths();
    $f = $p['logdir'] . '/.meld_' . preg_replace('/[^a-z0-9_]/i', '', $schluessel);
    $letzte = @is_file($f) ? (int) @file_get_contents($f) : 0;
    if (time() - $letzte >= $sekunden) {
        if (!@is_dir($p['logdir'])) { @mkdir($p['logdir'], 0775, true); }
        @file_put_contents($f, (string) time());
        dk_log($text);
    }
}

/**
 * Die letzten Zeilen einer Datei - rueckwaerts gelesen.
 *
 * Der Hausstandard verbietet fuer die Protokollanzeige ausdruecklich beides:
 * die ganze Datei einlesen UND exec("tail"). Gemessen an 12.000 Zeilen
 * (610 kB), je 20 Durchlaeufe, Spitzenspeicher in einem eigenen Prozess:
 *
 *     file() + array_reverse    0,37 ms   zusaetzlich 2048 kB
 *     exec("tail -n 400")       2,17 ms   zusaetzlich    0 kB
 *     rueckwaerts mit fseek     0,05 ms   zusaetzlich    0 kB
 *
 * Ein Prozessstart kostet mehr, als das Einlesen je gespart hat.
 *
 * Bis 1.3.0 stand hier file() - die Rotation begrenzt die Datei zwar auf
 * 256 kB, aber die lagen bei jedem Seitenaufruf im Arbeitsspeicher, und
 * log/ liegt auf dem LoxBerry auf einer Ramdisk.
 *
 * Erst fragen, dann oeffnen: ein @fopen() auf eine fehlende Datei ist stumm,
 * aber nicht folgenlos - ein gesetzter Fehlerbehandler sieht die Warnung
 * trotzdem. Die Protokolldatei fehlt regelmaessig, vor dem ersten Start gibt
 * es sie noch gar nicht.
 */
function dk_log_ende($datei, $anzahl = 200, $block = 8192)
{
    if (!@is_file($datei)) { return array(); }
    $fp = @fopen($datei, 'rb');
    if ($fp === false) { return array(); }
    fseek($fp, 0, SEEK_END);
    $pos = ftell($fp);
    $puffer = '';
    $zeilen = array();
    while ($pos > 0 && count($zeilen) <= $anzahl) {
        $lese = (int) min($block, $pos);
        $pos -= $lese;
        fseek($fp, $pos, SEEK_SET);
        $puffer = fread($fp, $lese) . $puffer;
        $zeilen = explode("\n", $puffer);
    }
    fclose($fp);
    $zeilen = array_values(array_filter(array_map('rtrim', $zeilen), 'strlen'));
    return array_slice($zeilen, -$anzahl);
}

function dk_log_lesen($zeilen = 200)
{
    $z = dk_log_ende(dk_paths()['log'], $zeilen);
    return $z ? implode("\n", $z) . "\n" : '';
}

function dk_log_leeren()
{
    $p = dk_paths();
    if (!@is_dir($p['logdir'])) { @mkdir($p['logdir'], 0775, true); }
    return @file_put_contents($p['log'],
        '[' . date('Y-m-d H:i:s') . '] ' . dk_t('LOG.GELEERT') . "\n") !== false;
}

/* ---------------- Loxone-Vorlage ----------------
 *
 * Nachbau der Bausteine aus LoxBerry::LoxoneTemplateBuilder; das Modul gibt es
 * nur in Perl. Attributreihenfolge, CRLF als Zeilenende und der Tabulator vor
 * den Kindelementen entsprechen dem Original - Vorlage ist
 * ap_xml_virtual_in_http() aus dem APC-UPS-Plugin.
 *
 * Maskiert wird mit ENT_XML1: ein Anfuehrungszeichen im Containernamen zerlegt
 * die Datei sonst, und Loxone Config meldet dazu nichts Brauchbares.
 */
function dk_x($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * Die Sammelfelder der Statuszeile - EINE Quelle.
 *
 * Bis 1.2.3 stand die Liste dreimal da: im XML-Erzeuger, in der Tabelle der
 * Befehlserkennungen und als von Hand getippte Beispielzeile. Die drei sind
 * auseinandergelaufen: PORTAINER wurde gesendet, stand aber weder in der
 * Tabelle noch in der Vorlage, und GRUND fehlte in der Beispielzeile. Wer
 * eine Liste dreimal fuehrt, fuehrt sie zweimal falsch.
 *
 * Grenzen realistisch: Loxone zieht daraus Reglerbereiche und die
 * Plausibilitaetspruefung. Alles offen zu lassen verschenkt beides.
 *
 * Feld: array(Schluessel, Bedeutung, MinVal, MaxVal, Beispielwert)
 */
function dk_lox_felder()
{
    /* Feld: array(Schluessel, Kachelname, MinVal, MaxVal, Beispielwert, Einheit)
     *
     * SEIT 1.3.9 (O8): Kachelnamen hoechstens 40 Zeichen - der Comment wird
     * in Loxone Config zum Anzeigenamen (Regeln/07). Unit mit Einheit oder
     * '<v>'. ZAEHLER, SCHLEIFE und PLATZFREI koennen -1 senden (Takt steht,
     * C4) - MinVal traegt das, sonst wuerde -1 zur 0 (Regeln/07). TAKTALTER
     * ist neu und steht hinten.
     *
     * SEIT 1.3.16 (Entwurf Welle 13 dk, Entscheidung 7): PLATZFREI MaxVal
     * 99999999 statt 999999. MaxVal ist in Loxone eine Validierungsgrenze -
     * ein Wert darueber wird zu 0 (Regeln/07); ab knapp 1 TB freiem Platz
     * (LoxBerry auf SSD/USB-Platte) kam 0 an, und "Speicher knapp" meldete
     * faelschlich. Reine Vorlagengrenze wie TAKTALTER, kein Verhalten.
     */
    return array(
        array('OK',        dk_t('LOX.F_OK'),        0, 1,   1, '<v>'),
        array('GESAMT',    dk_t('LOX.F_GESAMT'),    0, 999, 3, '<v>'),
        array('LAEUFT',    dk_t('LOX.F_LAEUFT'),    0, 999, 3, '<v>'),
        array('GESTOPPT',  dk_t('LOX.F_GESTOPPT'),  0, 999, 0, '<v>'),
        array('AUSFALL',   dk_t('LOX.F_AUSFALL'),   0, 999, 0, '<v>'),
        array('PAUSIERT',  dk_t('LOX.F_PAUSIERT'),  0, 999, 0, '<v>'),
        array('UNGESUND',  dk_t('LOX.F_UNGESUND'),  0, 999, 0, '<v>'),
        array('FEHLT',     dk_t('LOX.F_FEHLT'),     0, 999, 0, '<v>'),
        array('SCHLEIFE',  dk_t('LOX.F_SCHLEIFE'),  -1, 999, 0, '<v>'),
        array('PORTAINER', dk_t('LOX.F_PORTAINER'), 0, 1,   1, '<v>'),
        // Der Herzschlag. Er MUSS sich bei jedem Takt aendern - daran und nur
        // daran erkennt Loxone, dass der LoxBerry noch antwortet.
        array('ZAEHLER',   dk_t('LOX.F_ZAEHLER'),   -1, 999, 42, '<v>'),
        array('PLATZFREI', dk_t('LOX.F_PLATZFREI'), -1, 99999999, 4096, '<v> MB'),
        array('TAKTALTER', dk_t('LOX.F_TAKTALTER'), -1, 99999999, 12, '<v> s'),
    );
}

/**
 * Die Beispielzeile fuer die Anleitung - aus demselben Bauplan wie die echte
 * Antwort in webfrontend/html/index.php. Wer hier ein Feld ergaenzt, ergaenzt
 * es dort mit; die Kongruenzprobe im Reiter Test zaehlt beides nach.
 */
function dk_beispielzeile()
{
    $teile = array('DOCKERNG');
    foreach (dk_lox_felder() as $f) {
        if ($f[0] === 'TAKTALTER') { continue; }   // steht hinten, wie im Endpunkt
        $teile[] = $f[0] . '=' . $f[4];
    }
    $teile[] = 'GRUND=-';
    $teile[] = 'C_portainer=1';
    $teile[] = 'H_portainer=2';
    $teile[] = 'TAKTALTER=12';
    $teile[] = 'O_portainer=0';      // V2 (1.3.19): hinten, wie im Endpunkt
    return implode(';', $teile);
}

function dk_xml_virtual_in_http($host, $token)
{
    $crlf = "\r\n";
    $z = dk_zaehlung();

    // Der Rechnername stammt aus HTTP_HOST und ist damit vom Aufrufer
    // beeinflussbar - er MUSS maskiert werden, sonst zerlegt ein
    // Anfuehrungszeichen die Datei, und Loxone Config meldet dazu nichts
    // Brauchbares. Das kaufmaennische Und bleibt danach als &amp; stehen,
    // weil es in einem XML-Attribut so gehoert.
    // http oder https - danach, wie DIESE Seite gerade aufgerufen wurde.
    //
    // Der Miniserver spricht den LoxBerry im eigenen Netz an und nimmt
    // dafuer fast immer http. Wer seinen LoxBerry aber ausschliesslich ueber
    // https erreichbar gemacht hat, bekam bis 1.0.0 eine Vorlage mit einer
    // Adresse, die es nicht gibt - und der virtuelle Eingang blieb stumm,
    // ohne dass man der Vorlage etwas ansieht.
    $schema = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
              || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
        ? 'https' : 'http';
    $adresse = dk_x($schema . '://' . $host . '/plugins/' . dk_paths()['plugin']
                    . '/index.php?token=' . $token . '&aktion=status');

    $felder = dk_lox_felder();

    /* Kopf und Eintraege sind gegen ap_xml_virtual_in_http() aus dem
     * APC-UPS-Plugin gebaut - dem Nachbau, der gegen die massgeblichen
     * Ausfuhren aus Loxone Config geprueft wurde.
     *
     * ERGAENZT in 1.2.4: bis 1.2.3 folgte diese Vorlage dem Stand der Referenz
     * VOR deren 1.2.0. Es fehlten HintText am Wurzelelement, das Kindelement
     * <Info templateType="2" minVersion="17010727"/> an erster Stelle sowie
     * Unit und HintText je Eintrag. Nachgezaehlt im Arbeitsordner: 36
     * Plugin-Ordner setzen das Info-Element, Docker NG war nicht darunter.
     */
    $o  = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInHttp HintText=""'
        . ' Title="' . dk_x('Docker NG') . '"'
        . ' Comment="' . dk_x(dk_t('LOX.XML_KOMMENTAR')) . '"'
        . ' Address="' . $adresse . '"'
        . ' PollingTime="60">' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($felder as $f) {
        list($schluessel, $titel, $min, $max, , $einheit) = $f;
        $o .= "\t" . '<VirtualInHttpCmd Title="' . dk_x('DOCKERNG_' . $schluessel) . '"'
            . ' Comment="' . dk_x($titel) . '"'
            . ' Check="' . dk_x($schluessel . '=\v') . '"'
            . ' Signed="true" Analog="true"'
            . ' SourceValLow="0" DestValLow="0"'
            . ' SourceValHigh="100" DestValHigh="100"'
            . ' DefVal="0"'
            . ' MinVal="' . (int) $min . '"'
            . ' MaxVal="' . (int) $max . '"'
            . ' Unit="' . dk_x($einheit) . '"'
            . ' HintText=""'
            . '/>' . $crlf;
    }
    /* Je erkanntem Container eine eigene Zeile - Titel je Geraet, keine
     * Platzhalter. Ohne Container bleibt es bei den Sammelwerten.
     *
     * BERICHTIGT in 1.2.4: hier stand Analog="false" zusammen mit dem
     * Analog-Platzhalter \v und der vollstaendigen Analog-Skalierung. Das ist
     * in sich widerspruechlich - \v liest den Zahlenwert eines ANALOGEN
     * Befehls aus. Im gesamten Arbeitsordner war das die einzige Fundstelle
     * von Analog="false" an einem VirtualInHttpCmd; alle 15 uebrigen
     * Fundstellen sitzen an VirtualOutCmd, wo sie hingehoeren. Der Wert ist
     * 0 oder 1, gelesen wird er wie jeder andere Zahlenwert.
     */
    /* Erzeugt wird ueber die WACHLISTE, nicht ueber den Fundbestand.
     *
     * Das ist nicht nur folgerichtig, sondern der eigentliche Gewinn: bis
     * 1.2.4 richtete sich die Importdatei nach dem MOMENTANEN Bestand, aenderte
     * sich also bei jedem neuen Container - und Loxone Config legt beim Import
     * neu an und ueberschreibt nichts. Zweimal importiert hiess doppelte
     * Objekte. Ueber eine Wachliste bleibt die Datei stabil.
     *
     * MinVal steht auf -1, weil ein Container der Wachliste, den es nicht
     * mehr gibt, genau diesen Wert bekommt.
     */
    foreach (dk_wachliste() as $name) {
        $sicher = preg_replace('/[^A-Za-z0-9_]/', '_', $name);
        $o .= "\t" . '<VirtualInHttpCmd Title="' . dk_x('DOCKERNG_C_' . $sicher) . '"'
            // Der Containername steht im Titel; der Kommentar wird in Loxone
            // Config zum Kachelnamen und bleibt deshalb kurz (O8).
            . ' Comment="' . dk_x(dk_t('LOX.F_CONTAINER_KURZ')) . '"'
            . ' Check="' . dk_x('C_' . $sicher . '=\v') . '"'
            . ' Signed="true" Analog="true"'
            . ' SourceValLow="0" DestValLow="0"'
            . ' SourceValHigh="100" DestValHigh="100"'
            . ' DefVal="0" MinVal="-1" MaxVal="1"'
            . ' Unit="' . dk_x('<v>') . '"'
            . ' HintText=""'
            . '/>' . $crlf;
        $o .= "\t" . '<VirtualInHttpCmd Title="' . dk_x('DOCKERNG_H_' . $sicher) . '"'
            . ' Comment="' . dk_x(dk_t('LOX.F_GESUND_KURZ')) . '"'
            . ' Check="' . dk_x('H_' . $sicher . '=\v') . '"'
            . ' Signed="true" Analog="true"'
            . ' SourceValLow="0" DestValLow="0"'
            . ' SourceValHigh="100" DestValHigh="100"'
            . ' DefVal="0" MinVal="-1" MaxVal="3"'
            . ' Unit="' . dk_x('<v>') . '"'
            . ' HintText=""'
            . '/>' . $crlf;
        // V2 (1.3.19, E-E15): OOM je Container, 1/0, -1 fehlt - im Endpunkt hinten hinter TAKTALTER.
        $o .= "\t" . '<VirtualInHttpCmd Title="' . dk_x('DOCKERNG_O_' . $sicher) . '"'
            . ' Comment="' . dk_x(dk_t('LOX.F_OOM_KURZ')) . '"'
            . ' Check="' . dk_x('O_' . $sicher . '=\v') . '"'
            . ' Signed="true" Analog="true"'
            . ' SourceValLow="0" DestValLow="0"'
            . ' SourceValHigh="100" DestValHigh="100"'
            . ' DefVal="0" MinVal="-1" MaxVal="1"'
            . ' Unit="' . dk_x('<v>') . '"'
            . ' HintText=""'
            . '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

/**
 * Container, deren Name nach der Saeuberung auf denselben Loxone-Schluessel
 * faellt.
 *
 * preg_replace('/[^A-Za-z0-9_]/','_') bildet 'mein-dienst' und 'mein.dienst'
 * auf 'mein_dienst' ab. Die Statuszeile enthaelt dann zweimal denselben
 * Schluessel, Loxone nimmt das erste Vorkommen, und der zweite Container ist
 * unbeobachtet - unsichtbar, denn in der Tabelle stehen zwei Zeilen, die wie
 * zwei getrennte Eingaenge aussehen. Gemeldet wird das jetzt, statt es
 * geschehen zu lassen.
 *
 * Rueckgabe: array(schluessel => array(name, name, …)) nur fuer Kollisionen.
 */
function dk_schluesselkollisionen($liste = null)
{
    if ($liste === null) { $liste = dk_container(); }
    $nach = array();
    foreach ($liste as $c) {
        $s = preg_replace('/[^A-Za-z0-9_]/', '_', $c['name']);
        $nach[$s][] = $c['name'];
    }
    $aus = array();
    foreach ($nach as $s => $namen) {
        if (count($namen) > 1) { $aus[$s] = $namen; }
    }
    return $aus;
}


/* ==================================================================
 * Einstellungen sichern und zurueckspielen (1.3.29)
 *
 * Seit 1.3.29 ueber das gemeinsame Sicherungsmodul (sicherung.php neben dieser
 * Datei, Abschrift von Werkzeuge/gemeinsam/sicherung.php; Auftrag des
 * Hausherrn 12.11.2026 "eine gemeinsame Vorlage ... fuer alle Plugins", Umbau
 * dieser Linie 18.11.2026). Lesen, Pruefen, Kopf, Kennzeichen, Haken und
 * Meldungen macht das Modul fuer alle Linien gleich; diese Linie uebergibt nur
 * ihre Beschreibung (dk_sicherung_beschreibung()). Bis 1.3.28 stand hier eine
 * eigene Lesefunktion (dk_sicherung_lesen()) mit eigenem Kopf.
 *
 * Was sich dadurch aendert, steht im README unter "Neu in 1.3.29". Kurz:
 *   - Kennzeichen _plugin = Name des Repositorys; "Docker NG" (1.3.9 bis
 *     1.3.28) wird als frueheres Kennzeichen weiter angenommen. Eine Datei
 *     ohne _plugin (bis 1.3.8 die rohe Konfiguration ohne Kopf) wird
 *     abgewiesen - sie ist von einer fremden nicht sicher zu unterscheiden
 *     (Regeln/05, Regel 1).
 *   - Ein unbekannter Schluessel weist die Datei nicht mehr ab; er wird
 *     verworfen und mit Namen genannt.
 *   - Der Einrichtungstoken von Portainer (config/plugins/<ordner>/setup_token)
 *     reist als Teil setup_token mit (Entscheidung des Hausherrn 18.11.2026)
 *     und wird beim Zurueckspielen samt Zweitschrift geschrieben - nur, wenn
 *     auf dem Geraet noch keiner liegt; sonst bleibt der geltende, und die
 *     Meldung sagt es (dk_sicherung_setup_token_lesen()).
 *   - Steuerfreigabe und Neustartliste (E-E12) kommen weiter nie aus einer
 *     Sicherung; seit 1.3.29 stehen sie auch nicht mehr darin ('nie_aus_datei').
 * ================================================================== */

/**
 * Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul.
 *
 * 'pflicht' (ab Werk) gilt fuer die zehn Schluessel, die jede Sicherung mit
 * Kopf seit 1.3.9 traegt (gemessen 18.11.2026 an dk_vorgaben() der Archive
 * 1.3.9 bis 1.3.28). Spaeter hinzugekommen und deshalb 'behalten': die
 * Ansage (tts und die vier Anlaesse, seit 1.3.12) und endpunkt_ein,
 * befehle_mqtt_ein (seit 1.3.19) - der geltende Wert bleibt und wird genannt
 * (Regeln/05, Welle 1 Nr. 6; bis 1.3.28 dk_spaet_schluessel() und
 * dk_ansage_schluessel() in der eigenen Lesefunktion).
 */
function dk_sicherung_beschreibung()
{
    $p = dk_paths();
    $tts = array_merge(array_keys(ansage_vorgaben('aus')), dk_mit_zielen() ? array('ziele') : array(), ansage_geheim());
    $tts_knoten = in_array('ziele', $tts, true)
        ? array('ziele' => sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein'))) : array();
    $behalten = array_merge(dk_ansage_schluessel(), array_diff(dk_spaet_schluessel(), dk_nie_aus_sicherung()));
    $schluessel = array();
    foreach (dk_vorgaben() as $k => $v) {
        if ($k === 'tts' || in_array($k, dk_nie_aus_sicherung(), true)) { continue; }
        /* Die Normalform des Formulars (Zahl statt Text, Liste ohne Doppel) - dieselbe Pruefung wie bis 1.3.28. */
        $schluessel[$k] = array('wandeln' => function ($w) use ($k) {
            list($ok, $norm) = dk_wert_pruefen($k, $w);
            return $ok ? $norm : $w;
        });
    }
    $schluessel['tts'] = sicherung_block($tts, $tts_knoten) + array(
        'sichern' => 'ansage_sicherung_bereinigen',
        'pruefen' => 'dk_sicherung_tts_pruefen',
        'wandeln' => function ($w) {
            $g = '';
            $t = ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, dk_ansage_modi());
            return is_array($t) ? $t : $w;
        });
    foreach ($behalten as $k) { $schluessel[$k]['fehlt'] = 'behalten'; }
    $schluessel['meldung'] = meld_sicherung_knoten(dk_meld_anlaesse(), dk_meld_k());     // 1.3.33: fehlt -> behalten
    $schluessel['schaubild'] = schaubild_sicherung_knoten(array('t' => 'dk_t'));
    return array(
        'kennzeichen' => 'LoxBerry-Plugin-Docker-NG',
        // 1.3.9 bis 1.3.28: "Docker NG" (Leerzeichen, keine Namensform des Moduls)
        'kennzeichen_frueher' => array('Docker NG'),
        'hinweis' => dk_t('EINST.SICH_KOPF'),
        'home' => (string) $p['home'], 'ordner' => (string) $p['plugin'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => dk_vorgaben(),
        'schluessel' => $schluessel,
        'alt' => dk_veraltete_schluessel(),
        'nie_aus_datei' => dk_nie_aus_sicherung(),
        'teile' => array('setup_token' => 'dk_sicherung_setup_token_lesen'),
        /* 1.3.33: nie mit Wert in den Lade-Beanstandungen (Modul 1.3.0) - die Sprechtoken. */
        'geheim' => array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim()),
        'pruefen' => function ($k, $w) {
            list($ok, , $warum) = dk_wert_pruefen($k, $w);
            return $ok ? '' : sprintf(dk_t('EINST.SICH_WERT'), dk_e($k), $warum);
        },
        'quer' => function ($neu) {
            if (isset($neu['portainer_port'], $neu['portainer_https_port'])
                && (int) $neu['portainer_port'] === (int) $neu['portainer_https_port']) {
                return array(array('portainer_port', dk_t('FEHLER.PORT_GLEICH')));
            }
            return array();
        },
        'jetzt' => function () { return dk_config(); },
        't' => 'dk_t',
        'e' => 'dk_e',
        'log' => 'dk_log',
    );
}

/**
 * Der Block tts einer Sicherung: ein Sprechtoken weist die Datei ab (am Wert,
 * wie er in der Datei steht - Modul 1.2.0, $roh); Ausgabeart, Adresse und
 * Vorlage wie im Formular. Der Text nennt nie einen Wert. Bis 1.3.28 im Zweig
 * 'tts' von dk_wert_pruefen().
 */
function dk_sicherung_tts_pruefen($w, $k, $neu, $roh)
{
    $tm = ansage_sicherung_mangel($roh);
    if ($tm) { return sprintf(dk_t('DURCHSAGE.SICH_TOKEN'), dk_e(implode(', ', $tm))); }
    $g = '';
    if (ansage_wert_pruefen(is_array($w) ? ansage_sicherung_bereinigen($w) : $w, $g, dk_ansage_modi()) === null) {
        return sprintf(dk_t('DURCHSAGE.SICH_WERT'), dk_e(ansage_kennung_text($g, dk_ansage_k())));
    }
    return '';
}

/**
 * Der Teil setup_token einer Sicherung: der Einrichtungstoken von Portainer
 * (Entscheidung des Hausherrn 18.11.2026, mitsichern). Er gehoert nicht in
 * dockerng.json, sondern in seine eigene Datei (0600) mit Zweitschrift
 * daneben - geschrieben in dk_sicherung_speichern(). Leer heisst "keiner
 * gesichert": der geltende bleibt. Eine andere Form als die, die
 * dk_setup_token_vorgegeben() liest, wird abgewiesen, nicht zurechtgebogen.
 * Liegt auf diesem Geraet schon ein Einrichtungstoken, bleibt er, und die
 * Meldung sagt es (Frage 15 der Nacht 18.11.2026, Entscheidung des Hausherrn
 * 18.11.2026 "Ich folge deinen Empfehlungen"): postroot.sh legt ihn bei der
 * Installation fest, und der laufende Portainer-Container fuehrt genau ihn in
 * seiner Befehlszeile - der Token eines anderen Geraets passte nicht dazu.
 * Uebernommen wird der Token der Sicherung nur, wenn hier noch keiner liegt.
 * Gleicht er dem geltenden, gibt es nichts zu sagen.
 * Rueckgabe fuer das Modul: array(Token|'', Beanstandungen[], Hinweise[]).
 */
function dk_sicherung_setup_token_lesen($w)
{
    if ($w === '') {
        return array('', array(), dk_setup_token_vorgegeben() !== '' ? array(dk_t('EINST.SICH_SETUP_BLEIBT')) : array());
    }
    if (!is_string($w) || preg_match('/^[A-Za-z0-9._\-]{6,128}\z/', $w) !== 1) {
        return array(null, array(dk_t('EINST.SICH_SETUP_FORM')));
    }
    $fest = dk_setup_token_vorgegeben();
    if ($fest !== '') {
        return array('', array(), $fest !== $w ? array(dk_t('EINST.SICH_SETUP_GERAET')) : array());
    }
    return array($w, array());
}

/**
 * Speichern beim Zurueckspielen (Rueckruf 'speichern' des Moduls): erst der
 * Einrichtungstoken samt Zweitschrift, dann die Konfiguration samt
 * Zweitschrift (dk_config_schreiben()). Schlaegt die Konfiguration fehl,
 * wird der Token auf den Stand davor zurueckgesetzt - es bleibt nichts halb.
 * Gespeichert wird genau der Stand, den das Modul liefert (Bauform des
 * Hausherrn 15.11.2026).
 */
function dk_sicherung_speichern(array $neu, array $r)
{
    $tok = (isset($r['teile']['setup_token']) && is_string($r['teile']['setup_token'])) ? $r['teile']['setup_token'] : '';
    $p = dk_paths();
    $datei = $p['configdir'] . '/setup_token';
    $vorher = array();
    if ($tok !== '') {
        foreach (array($datei, $p['setup_zweit']) as $f) {
            $vorher[$f] = @is_file($f) ? @file_get_contents($f) : null;
        }
        if (!@is_dir($p['configdir'])) { @mkdir($p['configdir'], 0755, true); }
        if (!dk_datei_schreiben($datei, $tok, 0600) || !dk_datei_schreiben($p['setup_zweit'], $tok, 0600)) {
            dk_log('Der Einrichtungstoken aus der Sicherung liess sich nicht schreiben - nichts zurueckgespielt.');
            dk_sicherung_token_zurueck($vorher);
            return false;
        }
    }
    if (!dk_config_schreiben($neu, false)) {     // 1.3.33: Werte einer Sicherung sind ausdruecklich (Regeln/05)
        dk_sicherung_token_zurueck($vorher);
        return false;
    }
    /* Traegt die Datei keinen Token, bleibt der geltende - seine Zweitschrift wird mitgezogen wie die der
     * Konfiguration (dk_config_schreiben()), damit das Modul danach beide Paare inhaltsgleich misst. */
    $fest = dk_setup_token_vorgegeben();
    if ($tok === '' && $fest !== '' && (!@is_file($p['setup_zweit']) || (string) @file_get_contents($p['setup_zweit']) !== (string) @file_get_contents($datei))) {
        if (!dk_datei_schreiben($p['setup_zweit'], (string) @file_get_contents($datei), 0600)) {
            dk_log('Die Zweitschrift des Einrichtungstokens liess sich nicht schreiben: ' . $p['setup_zweit']);
        }
    }
    return true;
}

/** Den Einrichtungstoken und seine Zweitschrift auf den Stand vor dem Zurueckspielen setzen. */
function dk_sicherung_token_zurueck(array $vorher)
{
    foreach ($vorher as $f => $inhalt) {
        if ($inhalt === null) { @unlink($f); } elseif (is_string($inhalt)) { dk_datei_schreiben($f, $inhalt, 0600); }
    }
}

/**
 * Die Paare Datei/Zweitschrift, die das Modul nach dem Zurueckspielen misst
 * (Rueckruf 'zweitschrift', Modul 1.2.7): die Konfiguration und - wenn es ihn
 * gibt - der Einrichtungstoken.
 */
function dk_sicherung_zweitschriften()
{
    $p = dk_paths();
    $paare = array(array($p['config'], $p['sicherung']));
    if (@is_file($p['configdir'] . '/setup_token')) { $paare[] = array($p['configdir'] . '/setup_token', $p['setup_zweit']); }
    return $paare;
}

/**
 * Die Sicherungsdatei als Feld (Knopf "Einstellungen sichern"): Kopf und
 * Inhalt baut das Modul aus der geltenden Konfiguration, dazu der
 * Einrichtungstoken, wenn einer vorgegeben ist. Das Aktionstoken ist dabei -
 * ohne es waere die Datei nach dem Zurueckspielen wertlos; das
 * Formularmerkmal, die Sprechtoken und Steuerfreigabe/Neustartliste nicht.
 * Wuerde das eigene Zurueckspielen die Datei abweisen, sagt es _warnung (nur
 * Namen).
 */
function dk_sicherung_bauen()
{
    $st = dk_setup_token_vorgegeben();
    return sicherung_bauen(dk_sicherung_beschreibung(), dk_config(), $st !== '' ? array('setup_token' => $st) : array());
}

/**
 * X-3 (Verbesserungsbau 30.09.2026): Wuerde die EIGENE Sicherung das eigene
 * Zurueckspielen bestehen? Seit 1.3.29 dieselbe Pruefung des Moduls
 * (sicherung_selbstpruefung()). Rueckgabe: die Namen der beanstandeten
 * Schluessel, nie Werte; leer = sie besteht.
 */
function dk_rueckspiel_maengel($aus = null)
{
    if ($aus === null) { $aus = dk_sicherung_bauen(); }
    return sicherung_selbstpruefung(dk_sicherung_beschreibung(), $aus, dk_config());
}

/* ==================================================================
 * Gruppe 21 (Docker NG 1.3.19, 25.10.2026) - neue Funktionen
 *
 * Entwurf entwurf_gruppe21_dk.txt (md5 1ac16cf7), Abschnitte 2, 3 und 7;
 * Entscheidungen ENTSCHEIDUNGEN_GRUPPE21_DOCKER.md 1-4, E-E1 bis E-E20.
 * ================================================================== */

/**
 * Uebergang fuer Bestandsdateien (Entwurf 2.6/3.2, E-E3): eine Konfiguration MIT Merkwort, der ein Schluessel
 * fehlt, bekommt nicht die neue Vorgabe, sondern das Verhalten der Fassung, die sie schrieb:
 *   endpunkt_ein fehlt -> 1 (der HTTP-Endpunkt einer Bestandsanlage antwortet weiter),
 *   mqtt_aktiv fehlt   -> 0 (Stand vor 1.3.0: MQTT war aus).
 * Eine Neuinstallation (keine Datei, "{}") behaelt die Vorgaben (endpunkt_ein 0, mqtt_aktiv 1). EINE Stelle fuer
 * dk_config() und dk_config_vervollstaendigen() - sonst schriebe der erste Takt die Vorgabe 0 in eine Bestandsdatei.
 */
function dk_uebergang(array $d, $bestand)
{
    if (!$bestand) { return $d; }
    if (!array_key_exists('endpunkt_ein', $d)) { $d['endpunkt_ein'] = 1; }
    if (!array_key_exists('mqtt_aktiv', $d)) { $d['mqtt_aktiv'] = 0; }
    return $d;
}

/**
 * Die Konfiguration frisch von der Platte (N1, Pflicht mit V3): fuer den dauerhaften Dienst der Befehlsbruecke, der
 * einstellungen() bei jedem Stapel und alle 30 s ruft. dk_config() merkt sich den Stand je Prozess - der Dienst liefe
 * sonst mit Wachliste, Neustartliste und Haken seines Starts weiter. Ohne Heilen: der Dienst schreibt keine
 * Konfiguration.
 */
function dk_config_neu()
{
    dk_config_speicher(false);
    return dk_config(false);
}

/**
 * Schluessel, die eine Sicherung aus 1.3.18 noch nicht kennt (N2, E-E12). Fehlt einer in der Datei, gilt der
 * GELTENDE Wert (Hinweis), nicht die Vorgabe - sonst schaltete eine 1.3.18-Sicherung den HTTP-Weg einer
 * Bestandsanlage still ab (G18 N3, G19 N1), und ohne diese Liste waere keine 1.3.18-Sicherung mehr zurueckspielbar.
 */
function dk_spaet_schluessel()
{
    return array('endpunkt_ein', 'befehle_mqtt_ein', 'befehle_mqtt_steuern', 'neustart_erlaubt');
}

/** Steuerfreigabe und Neustartliste kommen nie aus einer Sicherung (E-E12): der geltende Wert bleibt. */
function dk_nie_aus_sicherung()
{
    return array('befehle_mqtt_steuern', 'neustart_erlaubt');
}

/** Antwortet der HTTP-Endpunkt (alter Weg)? Nur mit endpunkt_ein = 1 (Entwurf 3.2). */
function dk_endpunkt_an($cfg = null)
{
    $cfg = is_array($cfg) ? $cfg : dk_config();
    return isset($cfg['endpunkt_ein']) && (int) $cfg['endpunkt_ein'] === 1;
}

/* ---------------- MQTT: Felder, Namen, Gedaechtnis (Entwurf 2.2-2.5) ---------------- */

/** Felder je Container mit ihrem Fehlwert: Zahl -1, Text "-" (nie "-" auf einer Zahl). */
function dk_container_felder()
{
    return array('laeuft' => -1, 'gesund' => -1, 'stand' => '-', 'oom' => -1);
}

/** Themenabschnitt eines Containernamens: "/", "%" und Leerzeichen -> "_" (Docker-Namen tragen keins davon). */
function dk_container_abschnitt($name)
{
    return str_replace(array('/', '%', ' '), '_', (string) $name);
}

/**
 * Der Name, den das MQTT-Gateway einem Thema gibt (build_vi_name, V1 und V2): Praefix + "_" + Thema, "/", "%" und
 * Leerzeichen -> "_"; Punkt, Bindestrich und Gross/klein bleiben. EINE Stelle fuer Namenstabelle, Hakenliste,
 * Bausteinliste und die Pruefzeile im Reiter Test.
 */
function dk_gateway_name($praefix, $thema)
{
    return str_replace(array('/', '%', ' '), '_', (string) $praefix . '/' . (string) $thema);
}

/** Fehlwert eines (vollen oder kurzen) Themas fuer das fluechtige Nachsenden: stand "-", sonst -1. */
function dk_mqtt_fehlwert($thema)
{
    return substr((string) $thema, -6) === '/stand' ? '-' : '-1';
}

/**
 * Das MQTT-Gedaechtnis NEBEN dem Datenordner (E1, E-E7): Praefix, zuletzt gemeldete Container und die
 * vorgemerkten verschwundenen Container (Name => Versuche, Zeit, udp). purge_installation loescht data/plugins/
 * <ordner>/ bei jedem Upgrade - dieses Geschwister bleibt; uninstall raeumt es nach --mqtt-leeren ab.
 */
function dk_mqtt_gedaechtnis()
{
    $d = dk_json_lesen(dk_paths()['mqtt_gedaechtnis']);
    $g = array('praefix' => '', 'container' => array(), 'weg' => array(), 'zeit' => 0);
    if (isset($d['praefix']) && is_string($d['praefix']) && preg_match('/^[A-Za-z0-9_\-]{1,32}\z/', $d['praefix'])) {
        $g['praefix'] = $d['praefix'];
    }
    foreach ((isset($d['container']) && is_array($d['container'])) ? $d['container'] : array() as $n) {
        if (dk_name_gueltig($n) && !in_array($n, $g['container'], true)) { $g['container'][] = $n; }
    }
    foreach ((isset($d['weg']) && is_array($d['weg'])) ? $d['weg'] : array() as $n => $e) {
        if (!dk_name_gueltig((string) $n)) { continue; }
        $e = is_array($e) ? $e : array();
        $g['weg'][(string) $n] = array('versuche' => isset($e['versuche']) ? (int) $e['versuche'] : 0,
                                      'zeit' => isset($e['zeit']) ? (int) $e['zeit'] : 0)
                                + (!empty($e['udp']) ? array('udp' => 1) : array());
    }
    return $g;
}

/** Gedaechtnis schreiben (0644, kein Geheimnis) - nur bei Aenderung. */
function dk_mqtt_gedaechtnis_schreiben(array $g)
{
    $p = dk_paths();
    $alt = dk_json_lesen($p['mqtt_gedaechtnis']);
    $neu = array('praefix' => (string) $g['praefix'], 'container' => array_values($g['container']),
                 'weg' => $g['weg'] ? $g['weg'] : new stdClass());
    if (json_encode($alt) === json_encode(json_decode(json_encode($neu), true))) { return true; }
    $ziel = dirname($p['mqtt_gedaechtnis']);
    if (!@is_dir($ziel)) { @mkdir($ziel, 0755, true); }
    return dk_json_schreiben($p['mqtt_gedaechtnis'], $neu, 0644);
}

/**
 * Die Vormerkung lesen (neben dem Datenordner, seit 1.3.19) - samt einer Vormerkung am alten Ort im Datenordner
 * (bis 1.3.18, einmaliger Umzug; dk_mqtt_abraeumen_offen() loescht sie danach). Die alte Form (Praefix => Themen)
 * wird mitgelesen. Rueckgabe Praefix => array(themen, versuche, zeit[, udp]); nur gueltige Praefixe und Themen.
 */
function dk_mqtt_vormerkung_lesen()
{
    $p = dk_paths();
    $aus = array();
    foreach (array($p['abraeumen_alt'], $p['abraeumen']) as $f) {
        foreach (dk_json_lesen($f) as $prae => $e) {
            if (!is_string($prae) || !preg_match('/^[A-Za-z0-9_\-]{1,32}\z/', $prae)) { continue; }
            $th = (is_array($e) && isset($e['themen']) && is_array($e['themen'])) ? $e['themen'] : (is_array($e) ? $e : array());
            $gut = array();
            foreach ($th as $t) {
                if (is_string($t) && preg_match('#^[A-Za-z0-9_./\-]{1,200}\z#', $t)) { $gut[] = $t; }
            }
            $bisher = isset($aus[$prae]) ? $aus[$prae]['themen'] : array();
            $aus[$prae] = array('themen' => array_values(array_unique(array_merge($bisher, $gut))),
                                'versuche' => (is_array($e) && isset($e['versuche'])) ? (int) $e['versuche'] : 0,
                                'zeit' => (is_array($e) && isset($e['zeit'])) ? (int) $e['zeit'] : 0)
                          + ((is_array($e) && !empty($e['udp'])) ? array('udp' => 1) : array());
        }
    }
    return $aus;
}

/**
 * Den Fehlwert fluechtig ueber den UDP-Eingang nachsenden (Entwurf 2.3 b, Regeln/07 :75): nach dem Abraeumen zeigt
 * ein Virtueller Eingang -1 ("keine Aussage") bzw. "-", nicht seinen letzten Wert. 'publish', nie 'retain'.
 * $voll: volle Themen. Rueckgabe: Zahl der abgesetzten Datagramme.
 */
function dk_mqtt_fehlwerte_senden(array $voll)
{
    $lage = dk_mqtt_lage();
    if (!$lage['udpport'] || !$voll) { return 0; }
    $s = @stream_socket_client('udp://127.0.0.1:' . $lage['udpport'], $eno, $estr, 2);
    if (!$s) { return 0; }
    $n = 0;
    $erster = true;
    foreach ($voll as $t) {
        if (!$erster) { usleep(5000); }
        $erster = false;
        $zeile = 'publish ' . $t . ' ' . dk_mqtt_fehlwert($t);
        if (@fwrite($s, $zeile) === strlen($zeile)) { $n++; }
    }
    fclose($s);
    return $n;
}

/**
 * Verschwundene bzw. abgewaehlte Container abraeumen (Entwurf 2.3 b/2.4, E-E8): faellig ist ein Name sofort, nach
 * einem Fehlschlag hoechstens alle 10 Minuten (UDP-Rueckfall: jeden Takt). Kurze TCP-Sitzung mit Ruecklesen; bei
 * "geleert"/"nichts" der Fehlwert fluechtig hinterher und der Name ist vergessen. Ohne Brokerzugang der UDP-Weg,
 * dreimal in drei Takten, dann vergessen. Ab dem sechsten gescheiterten Versuch eine gebremste Zeile "bitte von Hand
 * leeren". Rueckgabe: das fortgeschriebene Gedaechtnis.
 */
function dk_mqtt_weg_abraeumen(array $g, $prae)
{
    $jetzt = time();
    $faellig = array();
    foreach ($g['weg'] as $n => $e) {
        $z = (int) $e['zeit'];
        if (empty($e['udp']) && $z > 0 && $z <= $jetzt && $jetzt - $z < 600) { continue; }
        $faellig[] = (string) $n;
    }
    if (!$faellig) { return $g; }
    $je = array();
    $voll = array();
    foreach ($faellig as $n) {
        foreach (array_keys(dk_container_felder()) as $f) {
            $t = $prae . '/container/' . dk_container_abschnitt($n) . '/' . $f;
            $je[$n][] = $t;
            $voll[] = $t;
        }
    }
    $r = dk_broker_leeren($voll);
    if ($r['lage'] === 'geleert' || $r['lage'] === 'nichts') {
        dk_mqtt_fehlwerte_senden($voll);
        foreach ($faellig as $n) { unset($g['weg'][$n]); }
        dk_log('MQTT: ' . count($faellig) . ' verschwundene Container abgeraeumt (' . implode(', ', $faellig) . '; '
            . ($r['lage'] === 'geleert' ? 'vom Broker bestaetigt' : 'der Broker hielt keines zurueck')
            . '), danach -1 fluechtig.');
        return $g;
    }
    if ($r['lage'] === 'rest') {
        $erledigt = array();
        foreach ($faellig as $n) {
            if (array_intersect($je[$n], $r['offen'])) {
                $g['weg'][$n]['versuche'] = (int) $g['weg'][$n]['versuche'] + 1;
                $g['weg'][$n]['zeit'] = $jetzt;
                unset($g['weg'][$n]['udp']);
                if ($g['weg'][$n]['versuche'] >= 6) {
                    dk_log_gebremst('abraeumen_hand', 'MQTT: noch zurueckbehalten - bitte von Hand leeren: '
                        . implode(', ', array_intersect($je[$n], $r['offen'])) . ' (mosquitto_pub -r -n -t <thema>)', 86400);
                }
            } else {
                $erledigt = array_merge($erledigt, $je[$n]);
                unset($g['weg'][$n]);
            }
        }
        if ($erledigt) { dk_mqtt_fehlwerte_senden($erledigt); }
        return $g;
    }
    // kein_broker, abgelehnt, zeit: der UDP-Weg (Regeln/07: ohne Ruecklesen nicht sicher) - drei Takte.
    dk_mqtt_leer_senden($voll);
    dk_mqtt_fehlwerte_senden($voll);
    foreach ($faellig as $n) {
        $v = (int) $g['weg'][$n]['versuche'] + 1;
        if ($v >= 3) {
            unset($g['weg'][$n]);
            dk_log('MQTT: Container ' . $n . ' dreimal ueber den UDP-Eingang abgeraeumt (Broker ohne Zugang: '
                . $r['lage'] . ') - ohne Ruecklesen; pruefen mit dem MQTT-Finder.');
            continue;
        }
        $g['weg'][$n] = array('versuche' => $v, 'zeit' => $jetzt, 'udp' => 1);
    }
    return $g;
}

/**
 * Kurze MQTT-Sitzung direkt am Broker (E-E8; Abschrift von fer_haus_sitzung() aus Ferien 1.2.28, vb_g19_fe_bau,
 * geaendert nur Pfade und Client-Kennung): CONNECT, PUBLISH der Themen, SUBSCRIBE der zurueckzulesenden,
 * zurueckbehaltene Werte bis SUBACK + 1 s, DISCONNECT.
 *   $senden  Thema => array(Wert, retain) - eine leere Nutzlast nur mit retain (Abraeumen), ein Thema mit # oder + nie
 *   $rueck   genaue Themen (kein # und kein +), deren zurueckbehaltene Werte gelesen werden
 * Rueckgabe array('lage' => ok | kein_broker | abgelehnt | zeit, 'werte' => Thema => Wert (nur retained PUBLISH),
 * 'gesendet' => n). MQTT 3.1.1 von Hand, QoS 0, saubere Sitzung, Client-Kennung 'dkleer<pid>', Keepalive 10 s,
 * Verbindungsaufbau und CONNACK je 2 s, SUBACK 3 s mit jedem Rueckgabebyte < 0x80. Zugang aus general.json
 * (Mqtt.Brokerhost/-port/-user/-pass); das Kennwort steht nur im CONNECT-Paket, nie in einem Protokoll und nie auf
 * einer Kommandozeile.
 */
function dk_broker_sitzung(array $senden, array $rueck = array())
{
    $aus = array('lage' => 'kein_broker', 'werte' => array(), 'gesendet' => 0);
    $p = dk_paths();
    if ($p['home'] === '' || $p['general'] === '' || !is_file($p['general'])) { return $aus; }
    $gen = json_decode((string) @file_get_contents($p['general']), true);
    if (!is_array($gen)) { return $aus; }
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) { $m = $gen['Mqtt']; }
    elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) { $m = $gen['mqtt']; }
    if (!$m) { return $aus; }
    $hol = function ($gross, $klein) use ($m) {
        if (isset($m[$gross]) && is_scalar($m[$gross])) { return (string) $m[$gross]; }
        return (isset($m[$klein]) && is_scalar($m[$klein])) ? (string) $m[$klein] : '';
    };
    $host = trim($hol('Brokerhost', 'brokerhost'));
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $hol('Brokerport', 'brokerport');
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = $hol('Brokeruser', 'brokeruser');
    $kennwort = $hol('Brokerpass', 'brokerpass');

    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 2);
    $aus['lage'] = 'zeit';

    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    $lies = function ($n) use ($s) {
        $d = '';
        /* bis 1.3.20 ohne Frist: ein Broker, der ein Paket ankuendigt und nur tropfenweise liefert, hielt den Leser fest. Schweigt er ganz, greift schon stream_set_timeout(). */
        $lies_bis = microtime(true) + 5.0;
        while (strlen($d) < $n) {
            if (microtime(true) >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0; $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };
    $bereit = function ($bis) use ($s) {
        $rest = $bis - microtime(true);
        if ($rest <= 0) { return false; }
        $r = array($s); $w = null; $x = null;
        $n = @stream_select($r, $w, $x, (int) floor($rest), (int) (($rest - floor($rest)) * 1000000));
        return $n !== false && $n > 0;
    };
    $ende_sitzung = function ($lage) use ($s, &$aus) {
        $aus['lage'] = $lage;
        @fwrite($s, chr(0xE0) . chr(0));
        fclose($s);
        return $aus;
    };

    $flags = 0x02;                                  // saubere Sitzung
    $nutz = $zk('dkleer' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 10);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    if (@fwrite($s, chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz) === false) {
        fclose($s);
        return $aus;
    }
    $ack = $bereit(microtime(true) + 2.0) ? $paket() : null;
    if ($ack === null || ($ack[0] >> 4) !== 2 || strlen($ack[1]) < 2) { return $ende_sitzung('zeit'); }
    if (ord($ack[1][1]) !== 0) { return $ende_sitzung('abgelehnt'); }

    foreach ($senden as $t => $e) {
        $e = array_values((array) $e);
        $t = (string) $t;
        $w = isset($e[0]) ? (string) $e[0] : '';
        $r = !empty($e[1]);
        if ($t === '' || strpbrk($t, "#+\0") !== false || ($w === '' && !$r)) { continue; }
        $rumpf = $zk($t) . $w;
        if (@fwrite($s, chr(0x30 | ($r ? 1 : 0)) . $laenge(strlen($rumpf)) . $rumpf) === false) {
            return $ende_sitzung('zeit');
        }
        $aus['gesendet']++;
    }

    $soll = array();
    foreach ($rueck as $t) {
        $t = (string) $t;
        if ($t !== '' && strpbrk($t, "#+\0") === false) { $soll[$t] = true; }
    }
    if ($soll) {
        $verarbeiten = function ($pk) use (&$aus, $soll) {
            if (strlen($pk[1]) < 2 || !($pk[0] & 1)) { return; }
            $tl = unpack('n', substr($pk[1], 0, 2));
            $t = substr($pk[1], 2, $tl[1]);
            if (!isset($soll[$t])) { return; }
            $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
            $aus['werte'][$t] = (string) substr($pk[1], $versatz);
        };
        $sub = pack('n', 1);
        foreach (array_keys($soll) as $t) { $sub .= $zk($t) . chr(0); }
        if (@fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub) === false) { return $ende_sitzung('zeit'); }
        $bestaetigt = false;
        $bis = microtime(true) + 3.0;
        while (!$bestaetigt && $bereit($bis)) {
            $pk = $paket();
            if ($pk === null) { break; }
            $art = $pk[0] >> 4;
            if ($art === 9) {
                /* Je Filter ein Rueckgabebyte; ab 0x80 abgelehnt (etwa durch eine ACL). */
                $rc = (string) substr($pk[1], 2);
                $nr = (strlen($pk[1]) >= 2) ? (int) unpack('n', substr($pk[1], 0, 2))[1] : 0;
                if ($nr !== 1 || strlen($rc) !== count($soll)) { return $ende_sitzung('abgelehnt'); }
                for ($i = 0; $i < strlen($rc); $i++) {
                    if (ord($rc[$i]) >= 0x80) { return $ende_sitzung('abgelehnt'); }
                }
                $bestaetigt = true;
            } elseif ($art === 3) {
                $verarbeiten($pk);
            }
        }
        if (!$bestaetigt) { return $ende_sitzung('zeit'); }
        $bis = microtime(true) + 1.0;
        while ($bereit($bis)) {
            $pk = $paket();
            if ($pk === null) { break; }
            if (($pk[0] >> 4) === 3) { $verarbeiten($pk); }
        }
    }
    return $ende_sitzung('ok');
}

/**
 * Eigene retained Themen abraeumen (E-E8; Bauart fer_haus_leeren()): erst zuruecklesen; ist nichts belegt ->
 * 'nichts'. Sonst PUBLISH mit Retain-Bit und LEERER Nutzlast fuer die belegten Themen und in derselben Sitzung
 * zuruecklesen, bis zu drei Runden. Nur die uebergebenen genauen Themen, nie "#"/"+". Rueckgabe array('lage' =>
 * geleert | nichts | rest | kein_broker | abgelehnt | zeit, 'offen' => belegte Themen).
 */
function dk_broker_leeren(array $voll, $runden = 3)
{
    $th = array();
    foreach ($voll as $t) {
        $t = (string) $t;
        if ($t !== '' && strpbrk($t, "#+\0 ") === false && !in_array($t, $th, true)) { $th[] = $t; }
    }
    if (!$th) { return array('lage' => 'nichts', 'offen' => array()); }
    $belegt = function ($w) {
        $o = array();
        foreach ($w as $t => $v) { if ((string) $v !== '') { $o[] = $t; } }
        return $o;
    };
    $r = dk_broker_sitzung(array(), $th);
    if ($r['lage'] !== 'ok') { return array('lage' => $r['lage'], 'offen' => array()); }
    $offen = $belegt($r['werte']);
    if (!$offen) { return array('lage' => 'nichts', 'offen' => array()); }
    for ($i = 1; $i <= max(1, (int) $runden); $i++) {
        $senden = array();
        foreach ($offen as $t) { $senden[$t] = array('', true); }
        $r = dk_broker_sitzung($senden, $th);
        if ($r['lage'] !== 'ok') { continue; }
        $offen = $belegt($r['werte']);
        if (!$offen) { return array('lage' => 'geleert', 'offen' => array()); }
    }
    return array('lage' => 'rest', 'offen' => $offen);
}

/**
 * Feldtabelle der Themen (Entwurf 2.2/2.5): Werte, Fehlwert, Bauform, V2-Kennzeichen (N = anhaken mit Noncached,
 * H = anhaken, '' = nicht im Musterprojekt), Nummer im Musterprojekt. '*' = Containername. EINE Quelle fuer
 * Namenstabelle, V2-Hakenliste und Bausteinliste.
 */
function dk_mqtt_feldtabelle()
{
    return array(
        'status/ok'            => array('th' => 'TH_OK',        'werte' => '0/1',       'fw' => null, 'v2' => 'N', 'nr' => 20),
        'status/zaehler'       => array('th' => 'TH_ZAEHLER',   'werte' => '0-999',     'fw' => null, 'v2' => 'H', 'nr' => 6),
        'status/ts'            => array('th' => 'TH_TS',        'werte' => 'Unix',      'fw' => null, 'v2' => '',  'nr' => 0),
        'status/gesamt'        => array('th' => 'TH_GESAMT',    'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 12),
        'status/laeuft'        => array('th' => 'TH_LAEUFT',    'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 13),
        'status/gestoppt'      => array('th' => 'TH_GESTOPPT',  'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 14),
        'status/ausfall'       => array('th' => 'TH_AUSFALL',   'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 1),
        'status/pausiert'      => array('th' => 'TH_PAUSIERT',  'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 15),
        'status/ungesund'      => array('th' => 'TH_UNGESUND',  'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 16),
        'status/fehlt'         => array('th' => 'TH_FEHLT',     'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 3),
        'status/schleife'      => array('th' => 'TH_SCHLEIFE',  'werte' => '0-999',     'fw' => '-1', 'v2' => 'H', 'nr' => 17),
        'status/portainer'     => array('th' => 'TH_PORTAINER', 'werte' => '0/1',       'fw' => '-1', 'v2' => 'H', 'nr' => 18),
        'platte/images_mb'     => array('th' => 'TH_IMAGES',    'werte' => 'MB',        'fw' => '-1', 'v2' => '',  'nr' => 0),
        'platte/freigebbar_mb' => array('th' => 'TH_FREIGEBBAR', 'werte' => 'MB',       'fw' => '-1', 'v2' => '',  'nr' => 0),
        'platte/frei_mb'       => array('th' => 'TH_FREI',      'werte' => 'MB',        'fw' => '-1', 'v2' => 'H', 'nr' => 19),
        'container/*/laeuft'   => array('th' => 'TH_C_LAEUFT',  'werte' => '0/1',       'fw' => '-1', 'v2' => 'H', 'nr' => 30),
        'container/*/gesund'   => array('th' => 'TH_C_GESUND',  'werte' => '0-3',       'fw' => '-1', 'v2' => 'H', 'nr' => 31),
        'container/*/stand'    => array('th' => 'TH_C_STAND',   'werte' => 'Text',      'fw' => '-',  'v2' => '',  'nr' => 0),
        'container/*/oom'      => array('th' => 'TH_C_OOM',     'werte' => '0/1',       'fw' => '-1', 'v2' => 'H', 'nr' => 40),
    );
}

/**
 * Die Container der Namenstabelle (dynamisch je Wachliste, Entscheidung 2): die ausdrueckliche Wachliste, sonst die
 * gefundenen Container, ohne Docker die zuletzt gemeldeten aus dem Gedaechtnis - dieselben wie dk_mqtt_themen().
 */
function dk_mqtt_tabellen_container($cfg = null)
{
    $cfg = is_array($cfg) ? $cfg : dk_config();
    if ($cfg['wachliste']) { return array_values($cfg['wachliste']); }
    list($ok) = dk_zustand();
    if ($ok) {
        $n = array();
        foreach (dk_container() as $c) { $n[] = $c['name']; }
        return $n;
    }
    return dk_mqtt_gedaechtnis()['container'];
}

/**
 * Die Namenstabelle (Entwurf 2.5): je Thema eine Zeile mit Gateway-Name, Thema, Bauform (Texteingang nur bei
 * stand), Werten, Fehlwert, retained, V2-Kennzeichen, Nummer im Musterprojekt (Containerzeilen nur fuer portainer)
 * und Bedeutung (Schluessel MQTT.TH_*). Die Containerzeilen kommen je Container der Wachliste; dazu die zwei Themen
 * der Befehlsbruecke (quelle 'bruecke': status/befehle, befehl/neustart/quittung), die dk_mqtt_themen() nicht kennt.
 */
function dk_mqtt_namenstabelle($cfg = null)
{
    $cfg = is_array($cfg) ? $cfg : dk_config();
    $prae = $cfg['mqtt_praefix'];
    $ft = dk_mqtt_feldtabelle();
    $aus = array();
    $zeile = function ($thema, $f, $name_c) use ($prae) {
        $retain = dk_mqtt_retain_eintrag($thema) === 1;
        $nr = (int) $f['nr'];
        if ($name_c !== null && $name_c !== 'portainer') { $nr = 0; }
        return array('name' => dk_gateway_name($prae, $thema), 'thema' => $prae . '/' . $thema, 'kurz' => $thema,
                     'text' => substr($thema, -6) === '/stand', 'werte' => $f['werte'], 'fw' => $f['fw'],
                     'retain' => $retain, 'v2' => $f['v2'], 'nr' => $nr, 'th' => $f['th'], 'container' => $name_c,
                     'quelle' => 'takt');
    };
    foreach ($ft as $thema => $f) {
        if (strpos($thema, '*') !== false) { continue; }
        $aus[] = $zeile($thema, $f, null);
    }
    foreach (dk_mqtt_tabellen_container($cfg) as $n) {
        foreach ($ft as $thema => $f) {
            if (strpos($thema, '*') === false) { continue; }
            $aus[] = $zeile(str_replace('*', dk_container_abschnitt($n), $thema), $f, $n);
        }
    }
    /* Nachtwelle N5 (1.3.20, Nachtrag Vorschrift 29.10.): status/befehle mit Noncached ('N') - der Waechter der
     * Bruecke schickt es jede Minute mit gleichem Wert, Gateway V2 gaebe es nach einem Neustart des Miniservers sonst
     * nicht neu (Dedup). */
    foreach (array('status/befehle' => array('TH_BEFEHLE', '1/0/-1', 'N'),
                   'befehl/neustart/quittung' => array('TH_QUITTUNG', 'Text', '')) as $thema => $b) {
        $aus[] = array('name' => dk_gateway_name($prae, $thema), 'thema' => $prae . '/' . $thema, 'kurz' => $thema,
                       'text' => $b[1] === 'Text', 'werte' => $b[1], 'fw' => null, 'retain' => false, 'v2' => $b[2],
                       'nr' => 0, 'th' => $b[0], 'container' => null, 'quelle' => 'bruecke');
    }
    return $aus;
}

/** Die V2-Hakenliste (Reiter MQTT): alle Zeilen der Namenstabelle mit H oder N - aus derselben Funktion. */
function dk_v2_haken($cfg = null)
{
    $aus = array();
    foreach (dk_mqtt_namenstabelle($cfg) as $z) {
        if ($z['v2'] === 'H' || $z['v2'] === 'N') { $aus[] = $z; }
    }
    return $aus;
}

/** Nachtwelle N5 (1.3.20): eine Themenliste fuer die Pruefzeile kuerzen - hoechstens $n Eintraege, dann "... (+k)";
 *  leer "-". */
function dk_v2_kurz(array $l, $n = 8)
{
    if (!$l) { return '-'; }
    return implode(', ', array_slice($l, 0, $n)) . (count($l) > $n ? ' … (+' . (count($l) - $n) . ')' : '');
}

/**
 * Nachtwelle N5 (1.3.20): Soll gegen Ist (Rein). Soll ist die Hakenliste dk_v2_haken() - dieselbe Liste, die der Reiter MQTT (V2-Hakenliste) zeigt,
 * mit den Textthemen, die dort stehen (sie haben einen Texteingang; ohne Haken kaemen sie unter V2 nie an). Fehlt ein
 * Thema in den Abos, steht es in fehlt[]; braucht es "Noncached" und hat es nicht, steht es in ohne_nc[].
 * Traegt ein Datenpunkt ohne Noncached-Bedarf "Noncached", steht er in nc_zuviel[] und ist ein Fehler
 * (Hausform wie MGiSmart 1.1.28 mg_v2_haken_abgleich(), Vereinheitlichung 29.10.2026). Je Eintrag $soll:
 * die Form von gesund_haken_abgleich(): thema, name, noncached.
 * Rueckgabe array(ok bool, fehlt[], ohne_nc[], angehakt, soll, davon Noncached, nc_zuviel[]).
 */
function dk_v2_abgleich(array $soll, array $abo)
{
    $fehlt = array();
    $ohne = array();
    $zuviel = array();
    $da = 0;
    $n = 0;
    $nc = 0;
    foreach ($soll as $e) {
        $n++;
        $t = $e['thema'];
        if ($e['noncached']) { $nc++; }
        if (!array_key_exists($t, $abo)) { $fehlt[] = $t; continue; }
        $da++;
        if ($e['noncached'] && !$abo[$t]) { $ohne[] = $t; }
        elseif (!$e['noncached'] && $abo[$t]) { $zuviel[] = $t; }
    }
    return array(!$fehlt && !$ohne && !$zuviel, $fehlt, $ohne, $da, $n, $nc, $zuviel);
}

/** Nachtwelle N5 (1.3.20): die V2-Hakenliste (dk_v2_haken(), EINE Quelle mit dem Reiter MQTT) als Soll-Liste des
 *  V2-Abgleichs. */
function dk_v2_soll($cfg = null)
{
    $aus = array();
    foreach (dk_v2_haken($cfg) as $z) {
        $aus[] = array('thema' => $z['thema'], 'name' => $z['name'], 'noncached' => $z['v2'] === 'N');
    }
    return $aus;
}

/**
 * Nachtwelle N5 (1.3.20): Zeile "MQTT-Gateway V2: Datenpunkte angehakt?" im Reiter Test. Liest nur
 * config/system/general.json (dk_mqtt_lage()) und config/system/subscriptions.json. Rueckgabe array(true|false|null,
 * Text): null = trifft nicht zu (Gateway V1, MQTT im Plugin aus) oder nicht feststellbar.
 */
function dk_v2_haken_lage($cfg = null)
{
    $cfg = is_array($cfg) ? $cfg : dk_config(false);
    $m = dk_mqtt_lage();
    $home = dk_paths()['home'];
    if ((int) $m['fassung'] === 0 || $home === '') { return array(null, dk_t('TEST.A_V2_UNKLAR')); }
    if ((int) $m['fassung'] < 2) { return array(null, dk_t('TEST.A_V2_V1')); }
    if (empty($cfg['mqtt_aktiv'])) { return array(null, dk_t('TEST.A_V2_MQTT_AUS')); }
    $roh = @file_get_contents($home . '/config/system/subscriptions.json');
    $abo = is_string($roh) ? gesund_abos(json_decode($roh, true)) : null;
    if ($abo === null) {
        return array(null, sprintf(dk_t('TEST.A_V2_UNKLAR_DATEI'), 'config/system/subscriptions.json'));
    }
    list($ok, $fehlt, $ohne, $da, $soll, $nc, $zuviel) = dk_v2_abgleich(dk_v2_soll($cfg), $abo);
    if ($soll === 0) { return array(null, dk_t('TEST.A_V2_LEER')); }   // leere Hakenliste: kein Urteil
    if ($ok) { return array(true, sprintf(dk_t('TEST.A_V2_OK'), $soll, $nc)); }
    return array(false, sprintf(dk_t('TEST.A_V2_FEHLT'), $da, $soll, dk_v2_kurz($fehlt), dk_v2_kurz($ohne))
        . ($zuviel ? ' ' . sprintf(dk_t('TEST.A_V2_NC_ZUVIEL'), dk_v2_kurz($zuviel)) : ''));
}

/**
 * Pruefzeile im Reiter Test (Entwurf 2.5, Regeln/07 :907): jeder Name entsteht aus einem gesendeten Thema, und jedes
 * gesendete Thema steht in der Namenstabelle - beide Richtungen. Die Themen der Befehlsbruecke zaehlen nicht mit.
 * Rueckgabe array(gesendet ohne Tabelleneintrag, Tabelle ohne gesendetes Thema, Zahl der Namen).
 */
function dk_namen_pruefung($cfg = null)
{
    $cfg = is_array($cfg) ? $cfg : dk_config();
    $gesendet = array();
    foreach (array_keys(dk_mqtt_themen()) as $t) { $gesendet[] = dk_gateway_name($cfg['mqtt_praefix'], $t); }
    $tabelle = array();
    foreach (dk_mqtt_namenstabelle($cfg) as $z) {
        if ($z['quelle'] === 'takt') { $tabelle[] = $z['name']; }
    }
    return array(array_values(array_diff($gesendet, $tabelle)), array_values(array_diff($tabelle, $gesendet)),
                 count($tabelle));
}

/* ---------------- D19/E2: Upgrade-Marke ---------------- */

/**
 * Lage der Upgrade-Marke (D19, E2): array(liegt, Zeit, Alter in s). Zeit = Inhalt (Unix-Zeit aus preupgrade.sh),
 * sonst die Aenderungszeit. Eine Marke aus der Zukunft hat Alter -1 (sie gilt nicht, Hausregel).
 */
function dk_marke_lage()
{
    $f = dk_paths()['marke'];
    clearstatcache(true, $f);
    if (!@is_file($f)) { return array(false, 0, 0); }
    $t = trim((string) @file_get_contents($f));
    $zeit = preg_match('/^[0-9]{1,12}\z/', $t) ? (int) $t : (int) @filemtime($f);
    $alter = ($zeit > 0 && $zeit <= time() + 300) ? max(0, time() - $zeit) : -1;
    return array(true, $zeit, $alter);
}

/* ---------------- V3: Container-Neustart (Entwurf 3.1) ---------------- */

/** Brokerport und UDP-Eingang des Gateways aus general.json (ohne Angabe 1883 bzw. 11884) - fester Schutz (E-E2). */
function dk_schutzports()
{
    $p = dk_paths();
    $broker = 1883;
    $udp = 11884;
    if ($p['general'] !== '' && @is_file($p['general'])) {
        $d = json_decode((string) @file_get_contents($p['general']), true);
        $m = (is_array($d) && isset($d['Mqtt']) && is_array($d['Mqtt'])) ? $d['Mqtt'] : array();
        if (isset($m['Brokerport']) && (int) $m['Brokerport'] > 0) { $broker = (int) $m['Brokerport']; }
        if (isset($m['Udpinport']) && (int) $m['Udpinport'] > 0) { $udp = (int) $m['Udpinport']; }
    }
    return array_values(array_unique(array($broker, $udp)));
}

/** Sperre je Container (Name => Unix-Zeit des letzten Neustarts). */
function dk_neustart_sperre_lesen()
{
    $aus = array();
    foreach (dk_json_lesen(dk_paths()['neustart_sperre']) as $n => $t) {
        if (dk_name_gueltig((string) $n) && is_int($t)) { $aus[(string) $n] = $t; }
    }
    return $aus;
}

function dk_neustart_sperre_setzen($name)
{
    $p = dk_paths();
    $s = dk_neustart_sperre_lesen();
    $jetzt = time();
    foreach ($s as $n => $t) { if ($t > $jetzt || $jetzt - $t > 86400) { unset($s[$n]); } }
    $s[$name] = $jetzt;
    if (!@is_dir($p['datadir'])) { @mkdir($p['datadir'], 0755, true); }
    return dk_json_schreiben($p['neustart_sperre'], $s, 0644);
}

/**
 * Darf dieser Container neu gestartet werden? (Entwurf 3.1, Pruefreihenfolge; E-E2, E-E4, E-E6.)
 * Aus Loxone ($quelle 'mqtt') gilt alles; aus der Oberflaeche ('oberflaeche') nur Name, eigener Portainer bzw.
 * eigenes Label und "vorhanden" - der Anwender entscheidet selbst, die Rueckfrage warnt.
 *   $liste       dk_container(true)
 *   $eigen       Name des eigenen Portainer oder null
 *   $schutzports Brokerport und UDP-Eingang des Gateways
 *   $sperre      Name => Unix-Zeit des letzten Neustarts
 * Rueckgabe array(ok, grund) - grund ASCII mit Name (fuer Quittung und Protokoll), ohne Pfad.
 */
function dk_neustart_pruefen($name, array $cfg, array $liste, $eigen, array $schutzports, array $sperre, $jetzt,
                             $quelle = 'mqtt', $sperre_s = 600)
{
    if (!dk_name_gueltig($name)) { return array(false, 'Name ungueltig'); }
    $mqtt = ($quelle === 'mqtt');
    if ($mqtt && (empty($cfg['befehle_mqtt_ein']) || empty($cfg['mqtt_aktiv']) || empty($cfg['befehle_mqtt_steuern']))) {
        return array(false, 'Steuerfreigabe aus');
    }
    if ($mqtt) {
        $erlaubt = (isset($cfg['neustart_erlaubt']) && is_array($cfg['neustart_erlaubt'])) ? $cfg['neustart_erlaubt'] : array();
        if (!in_array($name, $erlaubt, true)) { return array(false, $name . ' nicht freigegeben (Neustartliste)'); }
        if (!in_array($name, (array) $cfg['wachliste'], true)) { return array(false, $name . ' nicht auf der Wachliste'); }
    }
    if ($eigen !== null && $name === $eigen) { return array(false, $name . ' ist der eigene Portainer'); }
    $c = null;
    foreach ($liste as $x) { if ($x['name'] === $name) { $c = $x; break; } }
    if ($c === null) { return array(false, $name . ' nicht vorhanden'); }
    if (isset($c['lb_ordner']) && is_string($c['lb_ordner']) && $c['lb_ordner'] === dk_paths()['plugin']) {
        return array(false, $name . ' gehoert Docker NG');
    }
    if ($mqtt) {
        $schutz = dk_neustart_schutz($c, $schutzports);
        if ($schutz !== '') { return array(false, $name . ' ' . $schutz); }
        if (isset($sperre[$name]) && (int) $sperre[$name] <= $jetzt && $jetzt - (int) $sperre[$name] < $sperre_s) {
            return array(false, $name . ' gesperrt noch ' . (int) ceil(($sperre_s - ($jetzt - (int) $sperre[$name])) / 60) . ' min');
        }
    }
    return array(true, '');
}

/**
 * Fester Broker-/Gateway-Schutz (E-E2, nicht abschaltbar): ein Container, der den Brokerport oder den UDP-Eingang
 * des Gateways auf dem Host veroeffentlicht, oder ein Broker-Abbild (Netzwerk host hat keine Portspalte). Rueckgabe
 * '' = kein Schutzfall, sonst der Grund (ASCII). Auch fuer das gesperrte Kaestchen in der Oberflaeche.
 */
function dk_neustart_schutz(array $c, array $schutzports)
{
    foreach ($schutzports as $sp) {
        if ($sp > 0 && preg_match('/(^|[,\s])[0-9a-fA-F.:\[\]]*:' . (int) $sp . '->/', (string) $c['ports'])) {
            return 'traegt Port ' . (int) $sp . ' (Broker/Gateway)';
        }
    }
    if (preg_match('#(^|/)(eclipse-mosquitto|mosquitto|emqx|vernemq|hivemq[a-z0-9-]*|nanomq)(:|@|\z)#i', (string) $c['image'])) {
        return 'ist ein MQTT-Broker (Abbild)';
    }
    return '';
}

/** Der feste Grund aus dk_befehl_neustart() in der Sprache der Oberflaeche. */
function dk_befehl_grund($grund)
{
    $l = array(
        'G_NAME' => 'Name ungueltig',
        'G_FREIGABE' => 'Steuerfreigabe aus',
        'G_LISTE' => '%s nicht freigegeben (Neustartliste)',
        'G_WACHLISTE' => '%s nicht auf der Wachliste',
        'G_EIGENER' => '%s ist der eigene Portainer',
        'G_FEHLT' => '%s nicht vorhanden',
        'G_PLUGIN' => '%s gehoert Docker NG',
        'G_SPERRE' => '%s gesperrt noch %s min',
        'G_KEIN_DOCKER' => 'kein Docker',
        'G_STUMM' => 'Docker antwortet nicht',
        'G_PORTAINER' => 'eigener Portainer nicht pruefbar',
        'G_GESCHEITERT' => '%s gescheitert (Rueckgabe %s)',
    );
    foreach ($l as $k => $m) {
        if (preg_match('/^' . str_replace('%s', '(.+)', preg_quote($m, '/')) . '\z/', (string) $grund, $t)) { return vsprintf(dk_t('BEFEHL.' . $k), array_slice($t, 1)); }
    }
    return (string) $grund;
}

/**
 * Einen Container neu starten - EINE Stelle fuer die Befehlsbruecke ('mqtt', Befehl dockerng/befehl/neustart) und
 * den Knopf "Neu starten" der Containertabelle ('oberflaeche'). Docker wird frisch gefragt (N1). Neu gestartet wird
 * synchron: docker restart --time 10, Frist 40 s (E-E16; die Quittung sagt, was passiert ist). Jeder Neustart setzt
 * die Sperre des Containers (auch aus der Oberflaeche - damit Loxone nicht gleich hinterher startet); geprueft wird
 * sie nur fuer Loxone. Ein Neustart von Hand erhoeht RestartCount nicht (am Geraet 06.09.2026) - keine falsche
 * Neustartschleife. Rueckgabe array('ok' => bool, 'grund' => ASCII-Text).
 */
function dk_befehl_neustart($name, $quelle)
{
    $quelle = ($quelle === 'oberflaeche') ? 'oberflaeche' : 'mqtt';
    $wer = ($quelle === 'mqtt') ? 'Loxone' : 'Oberflaeche';
    $cfg = ($quelle === 'mqtt') ? dk_config_neu() : dk_config();
    if (!dk_name_gueltig($name)) {
        dk_log('Neustart (' . $wer . '): abgelehnt - Name ungueltig.');
        return array('ok' => false, 'grund' => 'Name ungueltig');
    }
    if (dk_bin() === '') { return array('ok' => false, 'grund' => 'kein Docker'); }
    list($ok) = dk_zustand(true);
    if (!$ok) {
        dk_log('Neustart (' . $wer . '): ' . $name . ' abgelehnt - Docker antwortet nicht.');
        return array('ok' => false, 'grund' => 'Docker antwortet nicht');
    }
    $liste = dk_container(true);
    list($eok, $eigen) = dk_eigener_container(true);
    if (!$eok) {
        dk_log('Neustart (' . $wer . '): ' . $name . ' abgelehnt - der eigene Portainer ist nicht pruefbar.');
        return array('ok' => false, 'grund' => 'eigener Portainer nicht pruefbar');
    }
    list($darf, $grund) = dk_neustart_pruefen($name, $cfg, $liste, $eigen !== null ? $eigen[0] : null,
                                             dk_schutzports(), dk_neustart_sperre_lesen(), time(), $quelle);
    if (!$darf) {
        dk_log('Neustart (' . $wer . '): abgelehnt - ' . $grund . '.');
        return array('ok' => false, 'grund' => $grund);
    }
    list($aus, $fehler, $code) = dk_ausfuehren('docker restart --time 10 -- ' . escapeshellarg($name), 40);
    dk_neustart_sperre_setzen($name);
    dk_zustand(true);
    dk_container(true);
    if ($code !== 0) {
        $zeile = trim((string) strtok((string) $fehler, "\n"));
        dk_log('Neustart (' . $wer . '): ' . $name . ' gescheitert (Rueckgabe ' . $code . '): '
            . ($zeile !== '' ? $zeile : 'ohne Meldung'));
        return array('ok' => false, 'grund' => $name . ' gescheitert (Rueckgabe ' . $code . ')');
    }
    dk_log('Neustart (' . $wer . '): ' . $name . ' - ausgefuehrt.');
    return array('ok' => true, 'grund' => $name . ' neu gestartet');
}

/* ---------------- V3: Befehlsbruecke (Stammfassung 1.0.1, Entwurf 3.1) ---------------- */

/**
 * Die Befehlsbruecke als Bibliothek laden (BB_NUR_LADEN; Stammfassung Werkzeuge/gemeinsam/befehlsbruecke.php,
 * byte-gleich unter bin/; Bauart fer_bruecke_laden()). Installiert liegt sie unter bin/plugins/<ordner>/, im
 * Arbeitsordner unter bin/ neben webfrontend/. Rueckgabe true, wenn bb_waechter() danach da ist.
 */
function dk_bruecke_laden()
{
    if (function_exists('bb_waechter')) { return true; }
    $p = dk_paths();
    $kand = array();
    if ($p['home'] !== '') { $kand[] = $p['home'] . '/bin/plugins/' . $p['plugin'] . '/befehlsbruecke.php'; }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) {
            if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
            require_once $k;
            return function_exists('bb_waechter');
        }
    }
    return false;
}

/** Die Befehlsliste der Bruecke (bb_liste(): EINE Quelle fuer Reiter Einbindung und MQTT). array(Liste|null, Fehler). */
function dk_bruecke_liste()
{
    if (!dk_bruecke_laden()) { return array(null, dk_t('BEFEHL.T_NICHT_DA')); }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) { return array(null, $fehler); }
    $GLOBALS['bb_zuordnung'] = $z;
    list($fehl) = bb_zuordnung_pruefen($z);
    if ($fehl) { return array(null, $fehl[0]); }
    return array(bb_liste($z, bb_einstellungen($z)), '');
}

/**
 * Die Bruecke sofort schalten (Reiter MQTT nach dem Speichern, Zurueckspielen; Bauart fer_bruecke_schalten()):
 * soll sie laufen (Befehle ueber MQTT annehmen und MQTT an), befehlsbruecke.sh start; sonst stop, wenn sie laeuft.
 * Rueckgabe array(rc oder null = nichts zu tun, 'start'|'stop'|'', Ausgabe).
 */
function dk_bruecke_schalten($cfg = null)
{
    $cfg = is_array($cfg) ? $cfg : dk_config();
    if (!dk_bruecke_laden()) { return array(1, '', dk_t('BEFEHL.T_NICHT_DA')); }
    $p = bb_pfade();
    if (!$p) { return array(1, '', 'keine LoxBerry-Installation erkannt'); }
    $soll = !empty($cfg['befehle_mqtt_ein']) && !empty($cfg['mqtt_aktiv']);
    if ($soll) {
        list($rc, $aus) = bb_sh($p, 'start');
        return array($rc, 'start', $aus);
    }
    if (!bb_dienste()) { return array(null, '', ''); }
    list($rc, $aus) = bb_sh($p, 'stop');
    return array($rc, 'stop', $aus);
}

/**
 * Was ist mit der Befehlsbruecke geschehen? Aus dem Ergebnis von dk_bruecke_schalten() eine Meldung (Zeichenkette,
 * leer = nichts zu sagen) und eine Beanstandung (Zeichenkette, leer = keine). Seit 1.3.28 fuer den Reiter MQTT UND
 * das Zurueckspielen einer Sicherung; bis 1.3.27 verwarf das Zurueckspielen das Ergebnis (Hausstandard: danach den
 * Dienst nachziehen und sagen, was mit ihm geschah).
 */
function dk_bruecke_bericht($erg)
{
    if (!is_array($erg) || count($erg) < 3) { return array('', ''); }
    list($rc, $was, $aus) = $erg;
    if ($was === 'start') {
        return ($rc === 0) ? array(dk_t('BEFEHL.M_EIN'), '')
                           : array('', dk_e(sprintf(dk_t('BEFEHL.M_START_FEHL'), (string) $aus)));
    }
    if ($was === 'stop') {
        return ($rc === 0) ? array(dk_t('BEFEHL.M_AUS'), '')
                           : array('', dk_e(sprintf(dk_t('BEFEHL.M_STOP_FEHL'), (string) $aus)));
    }
    return array('', '');
}

/**
 * Lage der Befehlsbruecke fuer den Reiter Test (Bauart fer_bruecke_lage()): Dienst laeuft (argumentweise),
 * zustand.json juenger als 180 s, Abo steht. Rueckgabe array(true|false|null, Text) - null = aus (Haken).
 */
function dk_bruecke_lage()
{
    if (!dk_bruecke_laden()) { return array(false, dk_t('BEFEHL.T_NICHT_DA')); }
    if (!bb_pfade()) { return array(null, dk_t('BEFEHL.T_KEIN_BAUM')); }
    list($soll, $grund) = bb_soll_ermitteln();
    if ($soll === 1) { return array(null, dk_t('BEFEHL.T_AUS')); }
    if ($soll !== 0) { return array(false, sprintf(dk_t('BEFEHL.T_DEFEKT'), $grund)); }
    $zu = bb_zustand_lesen();
    $pids = bb_dienste();
    $alter = (is_array($zu) && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if ($pids && $alter !== null && $alter <= BB_WACHE_GRENZE && !empty($zu['abo'])) {
        $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
        $txt = sprintf(dk_t('BEFEHL.T_LAEUFT'), implode(' ', $pids), is_string($zu['abo']) ? $zu['abo'] : '-',
            isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0);
        $lz = (isset($zu['letzter']) && is_array($zu['letzter'])) ? $zu['letzter'] : null;
        if ($lz !== null && isset($lz['name'])) {
            $txt .= ' ' . sprintf(dk_t('BEFEHL.T_LETZTER'), (string) $lz['name'],
                isset($lz['ergebnis']) ? (string) $lz['ergebnis'] : '-',
                isset($lz['zeit']) ? max(0, time() - (int) $lz['zeit']) : 0);
        } else {
            $txt .= ' ' . dk_t('BEFEHL.T_KEINER');
        }
        return array(true, $txt);
    }
    $wie = !$pids ? 'kein Dienst' : ($alter === null ? 'kein Zustand' : ($alter > BB_WACHE_GRENZE
        ? 'Zustand ' . $alter . ' s alt' : 'ohne Abo' . (is_array($zu) && !empty($zu['fehler']) ? ': ' . $zu['fehler'] : '')));
    return array(false, sprintf(dk_t('BEFEHL.T_STEHT'), $wie));
}

/**
 * 1.3.33 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot, grau bei ausgeschaltetem MQTT.
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function dk_pruef_praefix_haus($cfg)
{
    $p = (isset($cfg['mqtt_praefix']) && (string) $cfg['mqtt_praefix'] !== '' ? (string) $cfg['mqtt_praefix'] : 'dockerng');
    $b = hb_bereich($p);
    if ($b !== '') {
        if (!(!empty($cfg['mqtt_aktiv']))) {
            return array(-1, sprintf(dk_t('HAUSBEREICH.A_AUS'), strval($p), strval($b)));
        }
        return array(0, sprintf(dk_t('HAUSBEREICH.A_NEIN'), strval($p), strval($b)));
    }
    return array(1, sprintf(dk_t('HAUSBEREICH.A_JA'), strval($p)));
}

/**
 * 1.3.33: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt; der
 * Versand bleibt, wie er ist. Gemerkt in praefix_haus_gemeldet.txt im Datenordner. Rueckgabe der Bereich oder ''.
 */
function dk_praefix_haus_melden($cfg, $merk = null)
{
    $p = (isset($cfg['mqtt_praefix']) && (string) $cfg['mqtt_praefix'] !== '' ? (string) $cfg['mqtt_praefix'] : 'dockerng');
    if ($merk === null) {
        $merk = dk_paths()['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        dk_log(hb_logtext($p, $b));
    }
    return $b;
}

/* ---------------- Statusmeldungen an SignalBot (1.3.33, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23./24.11.2026: dieselben Anlaesse wie die Ansage, eigener Haken je
 * Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung laeuft auch ohne Ausgabeart;
 * die Wege trennt 'weg' im Eintrag.
 */

/** Die meldbaren Anlaesse: Name => Beschriftung (dieselben wie die Ansage). */
function dk_meld_anlaesse()
{
    return array('docker' => dk_t('DURCHSAGE.A_DOCKER'), 'container' => dk_t('DURCHSAGE.A_CONTAINER'), 'platz' => dk_t('DURCHSAGE.A_PLATZ'), 'wieder' => dk_t('DURCHSAGE.A_WIEDER'));
}

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function dk_meld_haken_vorgabe()
{
    return array('docker' => 1, 'container' => 1, 'platz' => 1, 'wieder' => 1);
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? */
function dk_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = dk_config(); }
    $anl = dk_ansage_anlaesse(); return isset($anl[$a]) && is_array($cfg) && !empty($cfg[$anl[$a]]);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function dk_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = dk_config(); }
    list($b) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, dk_meld_anlaesse(), dk_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function dk_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = dk_config(); }
    list(, $f) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, dk_meld_anlaesse(), dk_meld_haken_vorgabe());
    return $f;
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function dk_meld_k()
{
    return dk_ansage_k();
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function dk_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = dk_config(); }
    $b = dk_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, dk_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        dk_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function dk_meld_test()
{
    $r = meld_testmeldung(dk_meld_k());
    dk_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}

/** Der Block im Einstellungsformular (unter den Ansage-Regeln, im selben Formular), mit Lage und Knopf. */
function dk_meld_form_html($cfg = null)
{
    if ($cfg === null) { $cfg = dk_config(); }
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $k = dk_meld_k();
    $o = array();
    /* 1.3.33: unsichtbarer Doppel des Speicherknopfs VOR dem Knopf Testmeldung - die Eingabetaste in einem Textfeld
     * loest den ersten Absendeknopf des Formulars aus; sie soll speichern wie bisher, nicht die Testmeldung senden. */
    $o[] = '<button data-role="none" type="submit" name="speichern" value="1" tabindex="-1" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"></button>';
    $o[] = '<h3>' . $e(meld_t('TITEL', $k)) . '</h3>';
    $o[] = meld_formular_html(dk_meld_block($cfg), dk_meld_anlaesse(), array(), $k);
    list(, $lage) = meld_pruefzeile(dk_meld_block($cfg), dk_meld_bean($cfg), $k);
    $o[] = '<div class="sm-hilfe">' . $e(meld_t('F_TEST', $k) . ' ' . $lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">'
         . $e(meld_t('K_TEST', $k)) . '</button></div>';
    return implode("\n", $o) . "\n";
}

/** Fiel eine Stoerung in die Sperre und haelt sie an: die Wege, auf denen sie jetzt noch einmal zu legen ist (meld_nachholen()). */
function dk_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = dk_meld_k()['ordner'];
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d, $s) {
        $c = dk_config();
        $a = (string) strtok($s, '|:');
        return array('block' => dk_meld_block($c), 'm' => $s === 'wieder|OK' ? 0 : dk_meld_block($c)['sperre_min'], 'a' => DK_ANSAGE_SPERRE_MIN, 'ordner' => $d,
            'ansage' => dk_ansage_an($c) && dk_ansage_anlass_sprache($a, $c) && ansage_ziele_bereit(dk_tts($c), dk_ansage_k())[0] !== null);
    });
}
