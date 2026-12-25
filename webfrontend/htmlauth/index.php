<?php
/**
 * Docker NG - Bedienoberflaeche
 *
 * Sechs Reiter: Einstellungen | Schaubild | MQTT | Einbindung in Loxone | Test | Logdateien
 *
 * Bis 1.2.4 stand hier: "Kein MQTT-Reiter: Docker NG fuehrt keinen Dienst, der
 * zyklisch veroeffentlichen koennte." Die AUSSAGE stimmte - der Weg war
 * ungebaut -, die BEGRUENDUNG nicht: fuer genau diesen Fall verteilt
 * plugininstall.pl Cron-Skripte aus dem Ordner cron/ nach cron.01min. Ein
 * eigener Dienst ist dafuer nicht noetig. Seit 1.3.0 gibt es cron/cron.01min
 * und bin/dockerng_takt.php; MQTT steht DANEBEN, nicht anstelle des
 * HTTP-Endpunkts, und ist ab Werk aus.
 *
 * SEIT 1.3.19 (Gruppe 21): MQTT ist fuer Neuinstallationen ab Werk an, der HTTP-Endpunkt ist der alte Weg hinter
 * dem Haken endpunkt_ein (Update an, Neuinstallation aus); Loxone liest ueber das MQTT-Gateway in Virtuelle
 * Eingaenge (Namenstabelle im Reiter Einbindung). Neu: Container-Neustart aus Loxone ueber die Befehlsbruecke
 * (zwei Haken im Reiter MQTT, Spalte "Neustart aus Loxone" und Knopf "Neu starten" in der Containertabelle).
 *
 * Alle Bezeichner tragen das Kuerzel dk_, weil LBWeb::lbheader() eigene globale
 * Variablen setzt und es sonst zu Namenskollisionen kommt.
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('neustart_erlaubt' => 1, 'tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1,
    'tts_ziel_loeschen' => 1, 'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1, 'wache' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

/* Die Bibliothek liegt unter webfrontend/html/, weil der Loxone-Endpunkt sie
 * ebenfalls braucht. Der Pfad dorthin ist NICHT in beiden Zustaenden derselbe:
 *
 *   im entpackten Archiv   …/webfrontend/htmlauth/   und  …/webfrontend/html/
 *                          liegen nebeneinander      ->  __DIR__/../html/
 *
 *   installiert            <home>/webfrontend/htmlauth/plugins/<ordner>/  und
 *                          <home>/webfrontend/html/plugins/<ordner>/
 *                          jeweils unter EINER EIGENEN plugins-Ebene
 *                          ->  __DIR__/../html/ zeigt auf
 *                              htmlauth/plugins/html/, das es nicht gibt
 *
 * Bis 1.1.0 stand hier nur der Archivfall. Installiert endete die Oberflaeche
 * damit in einem Fatal Error und der Browser bekam HTTP 500 - gemeldet von
 * einem Mitleser, am Quelltext nachgeprueft, zutreffend.
 *
 * Deshalb eine Kandidatenliste statt eines festen Pfades: sie traegt in beiden
 * Zustaenden und ueberlebt auch eine Umbenennung des Pluginordners.
 */
$dk_gefunden = false;
foreach (array(
    dirname(dirname(__DIR__)) . '/html/plugins/' . basename(__DIR__) . '/dk_lib.php',
    dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/dk_lib.php',
    dirname(__DIR__) . '/html/dk_lib.php',
) as $dk_kandidat) {
    if (is_file($dk_kandidat)) {
        require_once $dk_kandidat;
        $dk_gefunden = true;
        break;
    }
}
if (!$dk_gefunden) {
    echo '<p><b>Fehler:</b> dk_lib.php wurde nicht gefunden. '
       . 'Bitte das Plugin neu installieren.</p>';
    exit;
}

$dk_p = dk_paths();
if (file_exists($dk_p['home'] . '/libs/phplib/loxberry_system.php')) {
    require_once $dk_p['home'] . '/libs/phplib/loxberry_system.php';
    require_once $dk_p['home'] . '/libs/phplib/loxberry_web.php';
}

dk_zeitgrenze(15);                 // Frist fuer docker-Aufrufe (C3)
$dk_cfg     = dk_config();
$dk_token   = dk_token();          // erzeugt sich beim ersten Aufruf selbst
$dk_meldung = '';
$dk_fehler  = array();             // gesammelt, nicht ueberschrieben
// X-2 (Verbesserungsbau 30.09.2026): welche Felder beanstandet wurden -
// daraus reisen die Eingaben mit der Einmalmeldung (dk_mit_eingaben).
$dk_beanstandet = array();
$dk_setup   = '';
$dk_rohlog  = '';
$dk_fmt     = dk_formtoken();      // Merkmal gegen fremde Formulare

/* ==================================================================
 * DER WACHPOSTEN GEGEN FREMDE FORMULARE
 *
 * Er steht hier - VOR jedem Handler und VOR der Reiterwahl. Das ist kein
 * Geschmack, sondern die Bauform:
 *
 *   - EINE Pruefung. Einen einzelnen Handler kann man beim Erweitern
 *     vergessen; einen Wachposten am Eingang nicht. Ein Schutz, den man beim
 *     Erweitern vergessen kann, ist keiner.
 *   - Faellt sie durch, wird $_POST bis auf den aktiven Reiter GELEERT. Damit
 *     laeuft danach kein Handler mehr an, ohne dass jeder einzelne davon
 *     wissen muesste.
 *   - Und es wird GEMELDET. Ein Formular, das wortlos nichts tut, schickt den
 *     Anwender auf die Suche nach einem Fehler, den es nicht gibt.
 *   - Die Reiterwahl steht DANACH, damit der Anwender die Meldung dort sieht,
 *     wo er gerade war.
 *
 * Warum es das braucht: htmlauth/ schuetzt gegen den unangemeldeten Aufruf,
 * nicht dagegen, dass der Browser eines angemeldeten Bedieners ein Formular
 * abschickt, das auf einer fremden Seite steht - die Basic-Anmeldung schickt
 * er dabei automatisch mit. Bis 1.3.0 genuegte das, um von jeder beliebigen
 * Seite aus 'token_neu=1' auszuloesen und damit alle virtuellen Eingaenge im
 * Miniserver auf HTTP 403 zu setzen.
 * ================================================================== */
$dk_csrf_ok = true;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dk_mit = (isset($_POST['fmt']) && is_string($_POST['fmt'])) ? $_POST['fmt'] : '';
    if ($dk_fmt === '') {
        // Kein Aktionstoken, also kein ableitbares Merkmal. Fail closed: es
        // wird abgewiesen, nicht durchgelassen.
        $dk_csrf_ok = false;
        $dk_fehler[] = dk_t('FEHLER.CSRF_KEIN_TOKEN');
    } elseif (!hash_equals($dk_fmt, $dk_mit)) {
        $dk_csrf_ok = false;
        $dk_fehler[] = dk_t('FEHLER.CSRF');
        dk_log('Ein Formular ohne gueltiges Merkmal wurde abgewiesen. Das ist der '
            . 'erwartete Schutz gegen Formulare auf fremden Seiten - oder die Seite '
            . 'lag lange offen, waehrend das Merkwort neu gewuerfelt wurde.');
    }
    if (!$dk_csrf_ok) {
        /* Auch der abgewiesene Fall endet mit einer Umleitung - sonst
         * wiederholt ein Neuladen den abgewiesenen POST, und der Anwender
         * bekommt dieselbe Meldung noch einmal, ohne etwas getan zu haben.
         * Es wurde nichts geaendert; die Umleitung kostet nur die Meldung. */
        $dk_woher = ((string) ($_POST['activetab'] ?? '')) ;
        $dk_woher = (strpos($dk_woher, 'tab-') === 0) ? substr($dk_woher, 4) : 'settings';
        dk_weiter($dk_woher, array('fehler' => $dk_fehler));
    }
}

/* ---------------- Ergebnis eines vorangegangenen Handlers ----------------
 *
 * Jeder Handler endet mit dk_weiter(): er legt sein Ergebnis als
 * Einmalmeldung ab und leitet auf ein GET um. Hier wird sie eingesammelt und
 * dabei geloescht.
 *
 * Damit wiederholt ein Neuladen keine Aktion mehr. Am Geraet belegt
 * (06.09.2026): EIN Druck auf "Portainer neu starten" ergab bis 1.3.4 ZWEI
 * Neustarts, weil der Handler bis zu zwanzig Sekunden auf einen Setup-Token
 * wartet und die Seite in dieser Zeit haengend wirkt.
 */
/* NUR beim GET lesen - das ist keine Feinheit, sondern die Bedingung dafuer,
 * dass die Sache traegt.
 *
 * Die Einmalmeldung ist das Ergebnis der VORIGEN Anfrage. Beim POST hat sie
 * nichts zu suchen: $dk_fehler ist zugleich der Sammler, mit dem die Handler
 * ihre Eingaben pruefen ("if (!$dk_fehler) { speichern }"). Ein Fehlertext aus
 * einem vorangegangenen, abgewiesenen POST landete darin und verhinderte das
 * naechste Speichern - ohne dass irgendwo etwas davon stand.
 *
 * Gefunden beim Bau von 1.3.5 durch Pruefung-DockerNG-1.3.0/csrf_probe.py:
 * Fall 1 und 2 (abgewiesen) hinterliessen die Meldung, Fall 3 (gueltig) wirkte
 * daraufhin nicht mehr. Mein erster Gedanke war, der Pruefstand messe falsch -
 * er hatte recht.
 */
$dk_sb = require __DIR__ . '/schaubild_linie.php';
function dk_schaubild_felder() { return '<input data-role="none" type="hidden" name="fmt" value="' . dk_e(dk_formtoken()) . '"><input data-role="none" type="hidden" name="activetab" value="tab-schaubild">'; }
if ($_SERVER['REQUEST_METHOD'] === 'GET') { schaubild_abruf($dk_sb, dk_schaubild_felder()); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($dk_sb_ok, $dk_sb_satz) = schaubild_absenden($dk_sb, $_POST);
    dk_weiter('schaubild', $dk_sb_ok ? array('meldung' => dk_e($dk_sb_satz)) : array('fehler' => array(dk_e($dk_sb_satz))));
}
$dk_flash = ($_SERVER['REQUEST_METHOD'] === 'GET') ? dk_flash_lesen() : array();
if ($dk_flash) {
    if (!empty($dk_flash['meldung'])) { $dk_meldung = (string) $dk_flash['meldung']; }
    if (!empty($dk_flash['fehler']) && is_array($dk_flash['fehler'])) {
        foreach ($dk_flash['fehler'] as $dk_f1) { $dk_fehler[] = (string) $dk_f1; }
    }
    if (!empty($dk_flash['setup']))  { $dk_setup  = (string) $dk_flash['setup']; }
    if (!empty($dk_flash['rohlog'])) { $dk_rohlog = (string) $dk_flash['rohlog']; }
    if (isset($dk_flash['eingaben'])) { dk_eingaben_setzen($dk_flash['eingaben']); }
}
$dk_takt_ergebnis = (!empty($dk_flash['takt']) && is_array($dk_flash['takt']))
                    ? $dk_flash['takt'] : null;

/* Das Containerprotokoll kommt als Abfrage ueber die Adresse zurueck. */
$dk_clog  = '';
$dk_cname = '';
if (isset($_GET['clog']) && dk_name_gueltig($_GET['clog'])) {
    $dk_cname = (string) $_GET['clog'];
    $dk_clog  = dk_container_log($dk_cname, 200);
    if (trim($dk_clog) === '') { $dk_clog = dk_t('TEST.CLOG_LEER'); }
}

/* Die Reiterliste steht GENAU EINMAL - ausgeschrieben, nicht gerechnet.
 * Leiste, Bereiche und diese Positivliste muessen dieselben Namen tragen;
 * die Kongruenzprobe im Reiter Test zaehlt das nach. */
$dk_reiter = array('tab-settings', 'tab-schaubild', 'tab-mqtt', 'tab-loxone', 'tab-test', 'tab-log');
$dk_tab = 'tab-settings';
if (isset($_POST['activetab']) && in_array((string) $_POST['activetab'], $dk_reiter, true)) {
    $dk_tab = (string) $_POST['activetab'];
} elseif (isset($_GET['form'])
          && in_array('tab-' . (string) $_GET['form'], $dk_reiter, true)) {
    $dk_tab = 'tab-' . (string) $_GET['form'];
}

/* ==================================================================
 * DIE HANDLER STEHEN VOR lbheader() - DAS IST BAUVORSCHRIFT
 * ==================================================================
 *
 * Stand der Kopf davor, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON
 * statt einer Datei.
 *
 * Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos und
 * headers_sent() immer falsch. Und wer OHNE gueltiges Formularmerkmal
 * misst, wird vom Wachposten abgewiesen, bevor der Handler anlaeuft.
 * Beides hat den Fehler lange verdeckt.
 *
 * Reihenfolge: Bibliothek, Konfiguration, Wachposten, Reiterwahl,
 * ALLE Handler samt Downloads, dann erst lbheader(), dann HTML.
 * ================================================================== */
/* ---------------- Loxone-Vorlage herunterladen ----------------
 * Eigenes Formular, damit der Download nicht am Speichern haengt.
 */
if (($_POST['download'] ?? '') === 'xml_in') {
    $dk_xml = dk_xml_virtual_in_http((string) ($_SERVER['HTTP_HOST'] ?? 'loxberry'), $dk_token);
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: application/x-download');
    header('Content-Disposition: attachment; filename="VI_DOCKER_NG.xml"');
    echo $dk_xml;
    exit;
}

/* ---------------- Lade-Beanstandungen: angezeigte Werte uebernehmen (1.3.33) ----------------
 * Nur mit gesetztem Haken (Entscheidung des Hausherrn 24.11.2026, "Haken im gelben Kasten"); ohne ihn bleibt die Datei
 * byte-gleich. Geschrieben ohne "Dateiwert behalten". */
if (sicherung_lade_eingang($_POST) !== '') {
    $dk_lb = dk_sicherung_beschreibung();
    $dk_lreiter = substr((string) ($_POST['activetab'] ?? 'tab-settings'), 4);
    if (sicherung_lade_eingang($_POST) !== 'ja') {
        dk_weiter($dk_lreiter, array('fehler' => array(dk_e(sicherung_t('K_LADE_HAKEN_FEHLT', $dk_lb)))));
    }
    $dk_ld = dk_lade_roh();
    $dk_lv = dk_lade_verwendet();
    $dk_un = array();
    if ($dk_ld !== null) {
        list($dk_lneu, $dk_un) = sicherung_lade_uebernehmen_stand($dk_ld, $dk_lv, sicherung_lade_beanstandungen($dk_lb, $dk_ld, $dk_lv));
        if ($dk_un && !dk_config_schreiben($dk_lneu, false)) {
            dk_weiter($dk_lreiter, array('fehler' => array(dk_t('FEHLER.SCHREIBEN'))));
        }
    }
    if ($dk_un) { dk_log('Lade-Beanstandungen: angezeigte Werte uebernommen: ' . implode(', ', array_map('sicherung_name', $dk_un))); }
    dk_weiter($dk_lreiter, array('meldung' => sprintf(sicherung_t('K_LADE_UEBERNOMMEN', $dk_lb), implode(', ', $dk_un))));
}

/* ---------------- Speichern ---------------- */
if (($_POST['speichern'] ?? '') === '1') {
    $dk_neu = $dk_cfg;

    $dk_port = (isset($_POST['portainer_port']) && is_string($_POST['portainer_port']))
               ? trim($_POST['portainer_port']) : '';
    if (!preg_match('/^[0-9]{1,5}$/', $dk_port) || (int) $dk_port < 1024 || (int) $dk_port > 65535) {
        $dk_fehler[] = dk_t('FEHLER.PORT');
        $dk_beanstandet[] = 'portainer_port';
    } else {
        $dk_neu['portainer_port'] = (int) $dk_port;
    }
    /* HTTPS-Port (C12). Bis 1.3.11 blieb der geltende Wert stehen, wenn das
     * Feld fehlte (ein Formular von vor 1.3.9) - ein still behaltener
     * Altwert. Seit dem B-Nachzug (Entscheidung 19) ist ein fehlendes Feld
     * eine Beanstandung wie ein leeres; das Formular sendet es immer. */
    $dk_sport = (isset($_POST['portainer_https_port']) && is_string($_POST['portainer_https_port']))
                ? trim($_POST['portainer_https_port']) : '';
    if (!preg_match('/^[0-9]{1,5}$/', $dk_sport) || (int) $dk_sport < 1024 || (int) $dk_sport > 65535) {
        $dk_fehler[] = dk_t('FEHLER.PORT_HTTPS');
        $dk_beanstandet[] = 'portainer_https_port';
    } else {
        $dk_neu['portainer_https_port'] = (int) $dk_sport;
    }
    if (!$dk_fehler && (int) $dk_neu['portainer_port'] === (int) $dk_neu['portainer_https_port']) {
        $dk_fehler[] = dk_t('FEHLER.PORT_GLEICH');
        $dk_beanstandet[] = 'portainer_port';
        $dk_beanstandet[] = 'portainer_https_port';
    }
    $dk_ports_geaendert = (int) $dk_neu['portainer_port'] !== (int) $dk_cfg['portainer_port']
        || (int) $dk_neu['portainer_https_port'] !== (int) $dk_cfg['portainer_https_port'];

    /* Das Feld portainer_name gibt es seit 1.3.9 nicht mehr (C1): den
     * eigenen Container erkennt das Plugin am Label. */

    $dk_tokengewuerfelt = false;
    if (isset($_POST['token_neu'])) {
        $dk_neu['aktionstoken'] = dk_token_neu();
        $dk_tokengewuerfelt = true;
    }

    /* Die Wachliste hat seit 1.3.9 ihren EIGENEN Handler (O1, unten). */

    /* Entscheidung 19 (B-Nachzug 01.10.2026): ein leeres Feld behielt hier
     * bis 1.3.11 still den alten Wert, und die Seite meldete "gespeichert".
     * Leer, fehlend oder keine Zeichenkette ist jetzt eine Beanstandung -
     * gespeichert wird dann nichts (Entscheidung 16), die Eingabe kommt
     * zurueck (X-2). Still bleibt nur der Leerraum am Rand. is_string statt
     * (string): eine Liste wurde sonst zu "Array" (PHP-Warnung). */
    $dk_gr = (isset($_POST['schleife_grenze']) && is_string($_POST['schleife_grenze']))
             ? trim($_POST['schleife_grenze']) : '';
    if (!preg_match('/^[0-9]{1,3}\z/', $dk_gr) || (int) $dk_gr < 1 || (int) $dk_gr > 100) {
        $dk_fehler[] = dk_t('FEHLER.SCHLEIFE_GRENZE');
        $dk_beanstandet[] = 'schleife_grenze';
    } else {
        $dk_neu['schleife_grenze'] = (int) $dk_gr;
    }

    /* Obergrenze 1048576 MB wie Sicherung (dk_wert_pruefen) und
     * dk_config_normieren(). Bis 1.3.11 nahm das Formular bis 9999999 an:
     * gespeichert wurde der Wert, gelesen aber still auf 1048576 geklemmt,
     * und die eigene Sicherung waere beim Zurueckspielen abgewiesen worden. */
    $dk_pg = (isset($_POST['platz_grenze_mb']) && is_string($_POST['platz_grenze_mb']))
             ? trim($_POST['platz_grenze_mb']) : '';
    if (!preg_match('/^[0-9]{1,7}\z/', $dk_pg) || (int) $dk_pg > 1048576) {
        $dk_fehler[] = dk_t('FEHLER.PLATZ_GRENZE');
        $dk_beanstandet[] = 'platz_grenze_mb';
    } else {
        $dk_neu['platz_grenze_mb'] = (int) $dk_pg;
    }

    /* Nr. 36 b (Stufe 2): die Ansage. Jede Beanstandung verhindert das Speichern (Nr. 16); kein
     * Sprechtoken steht in einer Meldung, ein leeres Tokenfeld heisst "behalten". */
    $dk_tmangel = array();
    $dk_tbean = array();
    $dk_thl = array();     // Welle Mehrfach-Ziele (1.3.20): Hinweise des Moduls, nach dem Speichern an der Meldung
    $dk_thinw = array();     // Welle Mehrfach-Ziele (Sprachmodul 1.2.1): Hinweise des Moduls, die das Speichern nicht verhindern
    $dk_tneu = ansage_formular_lesen($_POST, dk_tts($dk_cfg), $dk_tmangel, $dk_tbean,
                                     array('modi' => dk_ansage_modi(), 'ziele' => dk_mit_zielen()), dk_ansage_k(), $dk_thinw);
    foreach ($dk_tmangel as $dk_tm) { $dk_fehler[] = dk_e($dk_tm['text']); }
    foreach ($dk_tbean as $dk_tb) { $dk_beanstandet[] = dk_ziele_x2_name($dk_tb); }     // 1.3.20: name[N] -> name.N
    if (!$dk_tmangel) { $dk_neu['tts'] = $dk_tneu; }
    foreach (dk_ansage_anlaesse() as $dk_ak) { $dk_neu[$dk_ak] = isset($_POST[$dk_ak]) ? 1 : 0; }
    /* 1.3.33: der Block 'Meldungen an SignalBot' (eine Beanstandung haelt das Speichern an, wie die Ansage). */
    $dk_mmangel = array();
    $dk_mbean = array();
    $dk_neu['meldung'] = meld_formular_lesen($_POST, isset($dk_cfg['meldung']) ? $dk_cfg['meldung'] : null, dk_meld_anlaesse(),
                                             $dk_mmangel, $dk_mbean, dk_meld_k(), dk_meld_haken_vorgabe());
    foreach ($dk_mmangel as $dk_mm) { $dk_fehler[] = dk_e($dk_mm['text']); }
    foreach ($dk_mbean as $dk_mb) { $dk_beanstandet[] = $dk_mb; }

    $dk_neu['melden_aktiv']  = isset($_POST['melden_aktiv']) ? 1 : 0;
    $dk_neu['updates_aktiv'] = isset($_POST['updates_aktiv']) ? 1 : 0;

    if (!$dk_fehler) {
        if (dk_config_schreiben($dk_neu)) {
            $dk_cfg = $dk_neu;
            $dk_token = (string) $dk_neu['aktionstoken'];
            $dk_meldung = dk_t('MELDUNG.GESPEICHERT');
            foreach ($dk_thinw as $dk_th) { $dk_thl[] = $dk_th['text']; }     // Welle Mehrfach-Ziele: erst nach dem Speichern
            if ($dk_thl) { $dk_meldung .= ' ' . implode(' ', $dk_thl); }
            if ($dk_ports_geaendert) {
                $dk_meldung .= ' ' . dk_t('MELDUNG.PORTS_ERST_NEU');
            }
            if ($dk_tokengewuerfelt) {
                // Der Wert selbst gehoert NICHT ins Protokoll - nur die
                // Tatsache. Ein Merkwort im Log waere ein Merkwort auf Platte.
                dk_log('Neues Merkwort fuer den Endpunkt gewuerfelt. Alle Adressen '
                    . 'im Miniserver muessen jetzt nachgezogen werden.');
            }
        } else {
            $dk_fehler[] = dk_t('FEHLER.SCHREIBEN');
        }
    }
    dk_weiter('settings', dk_mit_eingaben(array('meldung' => $dk_meldung, 'fehler' => $dk_fehler),
        'settings', $dk_beanstandet));
}

/* ---------------- Speichern: Wachliste (O1) ----------------
 *
 * EIGENER Handler seit 1.3.9. Bis dahin schickte das Formular der Wachliste
 * 'speichern=1' an denselben Handler wie die Konfiguration. Der verlangte
 * Port und Namen, die in diesem Formular gar nicht stehen, beanstandete
 * beide und speicherte nichts - gemessen unter PHP 7.4 und 8.5: die
 * Wachliste liess sich nie einstellen. Waere die Portpruefung weggefallen,
 * haette derselbe Handler melden_aktiv und updates_aktiv ueber isset() auf
 * 0 gesetzt. Dieser Handler fasst NUR die Wachliste an.
 *
 * 'alle' bedeutet leere Liste - das Verhalten bis 1.2.4 und weiter die
 * Vorgabe. Ein Name, der nicht ins Muster passt, wird abgewiesen und
 * gemeldet, nicht still weggelassen.
 */
if (($_POST['speichern_wache'] ?? '') === '1') {
    $dk_neu = $dk_cfg;
    if (!empty($_POST['wache_alle'])) {
        $dk_neu['wachliste'] = array();
    } else {
        $dk_w = array();
        $dk_wroh = (isset($_POST['wache']) && is_array($_POST['wache'])) ? $_POST['wache'] : array();
        foreach ($dk_wroh as $dk_wn) {
            if (!dk_name_gueltig($dk_wn)) {
                $dk_fehler[] = dk_t('FEHLER.NAME');
                $dk_beanstandet[] = 'wache_alle';
                break;
            }
            if (!in_array($dk_wn, $dk_w, true)) { $dk_w[] = $dk_wn; }
        }
        if (!$dk_fehler && !$dk_w) {
            $dk_fehler[] = dk_t('FEHLER.WACHE_LEER');
            $dk_beanstandet[] = 'wache_alle';
        }
        if (!$dk_fehler) { $dk_neu['wachliste'] = $dk_w; }
    }
    /* V3 (1.3.19, E-E6): die Neustartliste kommt mit demselben Formular. Ein Name, der nicht ins Muster passt, wird
     * abgewiesen; gespeichert werden nur Namen der (neuen) ausdruecklichen Wachliste - dk_config_normieren()
     * setzt das beim Lesen ebenso durch. */
    if (!$dk_fehler) {
        $dk_ne = array();
        $dk_neroh = (isset($_POST['neustart_erlaubt']) && is_array($_POST['neustart_erlaubt'])) ? $_POST['neustart_erlaubt'] : array();
        foreach ($dk_neroh as $dk_nn) {
            if (!dk_name_gueltig($dk_nn)) {
                $dk_fehler[] = dk_t('FEHLER.NAME');
                $dk_beanstandet[] = 'neustart_erlaubt';
                break;
            }
            if (in_array($dk_nn, $dk_neu['wachliste'], true) && !in_array($dk_nn, $dk_ne, true)) { $dk_ne[] = $dk_nn; }
        }
        if (!$dk_fehler) { $dk_neu['neustart_erlaubt'] = $dk_ne; }
    }
    if (!$dk_fehler) {
        if (dk_config_schreiben($dk_neu)) {
            $dk_cfg = $dk_neu;
            $dk_meldung = dk_t('MELDUNG.WACHE_GESPEICHERT');
        } else {
            $dk_fehler[] = dk_t('FEHLER.SCHREIBEN');
        }
    }
    dk_weiter('settings', dk_mit_eingaben(array('meldung' => $dk_meldung, 'fehler' => $dk_fehler),
        'wache', $dk_beanstandet));
}

/* ---------------- Speichern: MQTT ----------------
 * Eigenes Formular, eigener Handler - siehe die Begruendung bei der
 * Wachliste oben.
 */
if (($_POST['speichern_mqtt'] ?? '') === '1') {
    $dk_neu = $dk_cfg;
    $dk_neu['mqtt_aktiv'] = isset($_POST['mqtt_aktiv']) ? 1 : 0;
    // V3 (1.3.19, E-E5): Befehle aus Loxone - zwei Haken, beide ab Werk aus.
    $dk_neu['befehle_mqtt_ein'] = isset($_POST['befehle_mqtt_ein']) ? 1 : 0;
    $dk_neu['befehle_mqtt_steuern'] = isset($_POST['befehle_mqtt_steuern']) ? 1 : 0;

    $dk_prae = (isset($_POST['mqtt_praefix']) && is_string($_POST['mqtt_praefix']))
               ? trim($_POST['mqtt_praefix']) : '';
    if (!preg_match('/^[A-Za-z0-9_\-]{1,32}$/', $dk_prae)) {
        $dk_fehler[] = dk_t('FEHLER.MQTT_PRAEFIX');
        $dk_beanstandet[] = 'mqtt_praefix';
    } else {
        $dk_neu['mqtt_praefix'] = $dk_prae;
    }

    if (!$dk_fehler) {
        $dk_alt_prae  = $dk_cfg['mqtt_praefix'];
        $dk_alt_aktiv = !empty($dk_cfg['mqtt_aktiv']);
        if (dk_config_schreiben($dk_neu)) {
            $dk_cfg = $dk_neu;
            $dk_meldung = dk_t('MELDUNG.GESPEICHERT');
            /* Abraeumen (M4, Entscheidung 3): wechselt das Praefix oder geht
             * MQTT aus, blieben die zurueckbehaltenen Themen sonst fuer immer
             * im Broker stehen. Die Oberflaeche merkt sie nur vor; abgesetzt
             * wird im naechsten Minutentakt - er ist der einzige Sender. */
            if ($dk_alt_aktiv && (!$dk_neu['mqtt_aktiv'] || $dk_neu['mqtt_praefix'] !== $dk_alt_prae)) {
                $dk_n = dk_mqtt_abraeumen_vormerken($dk_alt_prae);
                if ($dk_n >= 0) {
                    $dk_meldung .= ' ' . sprintf(dk_t('MELDUNG.ABRAEUMEN_VORGEMERKT'), $dk_n, $dk_alt_prae);
                } else {
                    $dk_fehler[] = dk_t('FEHLER.ABRAEUMEN');
                }
            }
            /* V3 (1.3.19): die Befehlsbruecke sofort schalten - der Waechter startet nach einem Start hoechstens
             * alle 600 s neu. */
            list($dk_bm, $dk_bf) = dk_bruecke_bericht(dk_bruecke_schalten($dk_neu));
            if ($dk_bm !== '') { $dk_meldung .= ' ' . $dk_bm; }
            if ($dk_bf !== '') { $dk_fehler[] = $dk_bf; }
        } else {
            $dk_fehler[] = dk_t('FEHLER.SCHREIBEN');
        }
    }
    dk_weiter('mqtt', dk_mit_eingaben(array('meldung' => $dk_meldung, 'fehler' => $dk_fehler),
        'mqtt', $dk_beanstandet));
}

/* ---------------- HTTP-Endpunkt fuer Loxone (1.3.19, Entwurf 3.2) ----------------
 * Eigenes Formular im Reiter Einbindung, Abschnitt "Bestehende Anlagen". Fasst NUR endpunkt_ein an. */
if (($_POST['speichern_endpunkt'] ?? '') === '1') {
    $dk_neu = $dk_cfg;
    $dk_neu['endpunkt_ein'] = isset($_POST['endpunkt_ein']) ? 1 : 0;
    if (dk_config_schreiben($dk_neu)) {
        $dk_meldung = dk_t($dk_neu['endpunkt_ein'] ? 'MELDUNG.ENDPUNKT_AN' : 'MELDUNG.ENDPUNKT_AUS');
    } else {
        $dk_fehler[] = dk_t('FEHLER.SCHREIBEN');
    }
    dk_weiter('loxone', array('meldung' => $dk_meldung, 'fehler' => $dk_fehler));
}

/* ---------------- Container neu starten (V3, 1.3.19, E-E6) ----------------
 * Knopf je Zeile der Containertabelle (orange, Rueckfrage). Dieselbe Funktion wie der Befehl aus Loxone, mit
 * Quelle 'oberflaeche': es gelten nur Name, eigener Portainer und "vorhanden" - Neustartliste, Sperre und
 * Broker-Schutz nicht (der Anwender entscheidet selbst, die Rueckfrage warnt). Die Sperre setzt er mit. */
if (isset($_POST['neustart_container'])) {
    $dk_nsn = (isset($_POST['ns_name']) && is_string($_POST['ns_name'])) ? trim($_POST['ns_name']) : '';
    if (dk_vorgang_laeuft()) {
        dk_weiter('settings', array('fehler' => array(dk_t('FEHLER.VORGANG_LAEUFT'))));
    }
    $dk_nsr = dk_befehl_neustart($dk_nsn, 'oberflaeche');
    dk_weiter('settings', $dk_nsr['ok']
        ? array('meldung' => sprintf(dk_t('BEFEHL.M_NEUSTART_OK'), $dk_nsn))
        : array('fehler' => array(dk_e(sprintf(dk_t('BEFEHL.M_NEUSTART_FEHL'), dk_befehl_grund($dk_nsr['grund']))))));
}

/* ---------------- Minutentakt von Hand ausloesen ----------------
 * Der Hausregel folgend: jeden Cron-Dienst nach der Installation einmal von
 * Hand starten und das Ergebnis ansehen. Genau dafuer ist dieser Knopf da -
 * er ersetzt den Gang auf die Kommandozeile.
 */
/* ---------------- Testansage (Nr. 36 b) ----------------
 * Ins Protokoll nur die Kurzform ohne Text und Token. */
/* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): die Knoepfe "Testansage an Ziel n" schicken ansage_test_ziel=n - es spricht
 * nur dieses Ziel; der bisherige Knopf spricht an alle Ziele gleichzeitig. Eine unbrauchbare Nummer spricht nichts. */
/* 1.3.33: Testmeldung an SignalBot (Knopf unter den Ansage-Regeln). */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['meld_test'])) {
    list($meld_ok, $meld_satz) = dk_meld_test();
    if ($meld_ok) { dk_weiter('settings', array('meldung' => dk_e($meld_satz))); } else { dk_weiter('settings', array('fehler' => array(dk_e($meld_satz)))); }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['ansage_test']) || isset($_POST['ansage_test_ziel']))) {
    $dk_tk = dk_ansage_k();
    $dk_tnur = (isset($_POST['ansage_test_ziel']) && dk_mit_zielen()) ? ansage_test_ziel($_POST) : 0;
    if (isset($_POST['ansage_test_ziel']) && $dk_tnur === 0) {
        $dk_tr = array('stand' => 0, 'kennung' => 'ZIEL_UNBEKANNT|-', 'art' => '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    } elseif ($dk_tnur >= 1) {
        $dk_tr = ansage_testansage(dk_tts(dk_config()), $dk_tk, $dk_tnur);
    } else {
        $dk_tr = ansage_testansage(dk_tts(dk_config()), $dk_tk);
    }
    dk_log('Testansage' . ($dk_tnur >= 1 ? ' an Ziel ' . $dk_tnur : '') . ': ' . ansage_kurz($dk_tr));
    if ($dk_tr['stand'] === 1) {
        dk_weiter('test', array('meldung' => dk_t('DURCHSAGE.M_TEST_OK')));
    }
    if ($dk_tr['stand'] === -1) {
        dk_weiter('test', array('meldung' => sprintf(dk_t('DURCHSAGE.M_TEST_NICHTS'), ansage_kennung_text($dk_tr['kennung'], $dk_tk))));
    }
    dk_weiter('test', array('fehler' => array(dk_e(sprintf(dk_t('DURCHSAGE.M_TEST_FEHL'),
                                                          ansage_kennung_text($dk_tr['kennung'], $dk_tk))))));
}

if (isset($_POST['takt_jetzt'])) {
    /* Die Meldung haengt am Rueckgabewert (O3). Bis 1.3.9 stand hier immer
     * "Der Minutentakt wurde einmal von Hand ausgefuehrt" - auch wenn sich
     * zustand.json nicht schreiben liess; die Pruefzeile darunter sagte
     * gleichzeitig "noch nie gelaufen". Und der Takt nimmt seit 1.3.9 seine
     * Sperre selbst (C9): laeuft gerade der Cron, sagt der Knopf das. */
    $dk_e = dk_takt();
    dk_zustandsdatei(true);
    if ($dk_e['gelaufen'] && $dk_e['geschrieben']) {
        dk_weiter('test', array(
            'meldung' => dk_t('MELDUNG.TAKT_GELAUFEN'),
            'takt'    => array((int) $dk_e['zaehler'], (int) $dk_e['schleife'], (int) $dk_e['mqtt']),
        ));
    }
    $dk_warum = ($dk_e['grund'] === 'BESETZT') ? 'FEHLER.TAKT_BESETZT'
              : (($dk_e['grund'] === 'NICHT_GESCHRIEBEN') ? 'FEHLER.TAKT_NICHT_GESCHRIEBEN' : 'FEHLER.TAKT_SPERRE');
    dk_weiter('test', array('fehler' => array(dk_t($dk_warum))));
}

/* ---------------- Protokoll eines Containers ----------------
 * Eine Abfrage, keine Aenderung - deshalb wandert der Containername in die
 * Adresse und wird beim GET ausgewertet. So gilt fuer JEDEN Handler dieselbe
 * Regel: er endet mit einer Umleitung. Zwei Verfahren nebeneinander waeren
 * eines zu viel, und die Ausnahme waere genau die, die man spaeter vergisst.
 */
if (isset($_POST['containerlog'])) {
    $dk_n = (isset($_POST['clog_name']) && is_string($_POST['clog_name'])) ? trim($_POST['clog_name']) : '';
    if (!dk_name_gueltig($dk_n)) {
        dk_weiter('test', array('fehler' => array(dk_t('FEHLER.NAME'))));
    }
    // rawurlencode, obwohl das Muster oben nur unbedenkliche Zeichen zulaesst:
    // die Maskierung gehoert an die Stelle, an der die Adresse entsteht, nicht
    // an die Pruefung davor.
    dk_weiter('test', array(), '&clog=' . rawurlencode($dk_n));
}

/* ---------------- Endpunktprobe neu messen ---------------- */
if (isset($_POST['ep_neu'])) {
    dk_endpunkt_probe(true);
    dk_weiter('test', array('meldung' => dk_t('MELDUNG.EP_GEMESSEN')));
}

/* ---------------- Logdatei leeren ---------------- */
if (isset($_POST['log_leeren'])) {
    // Ein loeschender Knopf braucht ein Haekchen (O9, Regeln/04). Ohne
    // Haekchen geschieht nichts, und das wird gesagt.
    if (empty($_POST['log_bestaetigt'])) {
        dk_weiter('log', array('fehler' => array(dk_t('FEHLER.LOG_BESTAETIGEN'))));
    }
    // Rueckgabewert auswerten. Bis 1.2.3 stand "Das Protokoll wurde geleert."
    // auch dann da, wenn das Schreiben scheiterte.
    if (dk_log_leeren()) {
        dk_weiter('log', array('meldung' => dk_t('LOG.GELEERT')));
    }
    dk_weiter('log', array('fehler' => array(dk_t('FEHLER.LOG_LEEREN'))));
}

/* ---------------- Portainer: Setup-Token ----------------
 *
 * Neustart und Tokensuche sind ab 1.2.4 zwei getrennte Auskuenfte. Bis 1.2.3
 * gab dk_portainer_neustart() nur einen String zurueck; ein fehlgeschlagener
 * Neustart und ein bereits eingerichtetes Portainer sahen danach gleich aus,
 * und beide erzeugten eine orange Fehlerbox ohne jede Bestaetigung, dass der
 * Neustart geklappt hat.
 */
if (isset($_POST['portainerneu']) && dk_vorgang_laeuft()) {
    /* a1: waehrend der Hintergrundvorgang den Container ersetzt, startet
     * der Knopf ihn nicht dazwischen neu. */
    dk_weiter(((string) ($_POST['activetab'] ?? '') === 'tab-test') ? 'test' : 'settings',
        array('fehler' => array(dk_t('FEHLER.VORGANG_LAEUFT'))));
}
if (isset($_POST['tokenzeigen']) || isset($_POST['portainerneu'])) {
    $dk_m = array();
    if (isset($_POST['portainerneu'])) {
        /* Nur der EIGENE Container (C1, Entscheidung 9); die Meldung nennt
         * ihn (O2). Hat der Knopf nichts getan, sagt er warum und nennt die
         * Container, die er nicht anfasst. */
        list($dk_neustart_ok, $dk_setup, $dk_ngrund, $dk_nname) = dk_portainer_neustart();
        if ($dk_ngrund === 'NICHT_PRUEFBAR') {
            $dk_m['fehler'] = array(dk_t('FEHLER.NEUSTART_NICHT_PRUEFBAR'));
        } elseif ($dk_ngrund === 'KEIN_EIGENER') {
            list(, , $dk_nfremd) = dk_eigener_container();
            $dk_m['fehler'] = array(dk_t('FEHLER.NEUSTART_KEIN_EIGENER')
                . ($dk_nfremd ? ' ' . dk_eigen_hinweis($dk_nfremd) : ''));
        } elseif (!$dk_neustart_ok) {
            $dk_m['fehler'] = array(sprintf(dk_t('FEHLER.NEUSTART'), dk_e($dk_nname)));
        } elseif ($dk_setup !== '') {
            $dk_m['meldung'] = sprintf(dk_t('MELDUNG.NEUSTART_OK'), $dk_nname);
            $dk_m['setup']   = $dk_setup;
        } else {
            // Neustart hat geklappt, nur kein neuer Token - der Regelfall bei
            // einem bereits eingerichteten Portainer. Das ist kein Fehler.
            $dk_m['meldung'] = sprintf(dk_t('MELDUNG.NEUSTART_OHNE_TOKEN'), $dk_nname);
        }
    } else {
        $dk_setup = dk_setup_token();
        if ($dk_setup === '') {
            $dk_m['rohlog'] = dk_portainer_log(40);
            $dk_m['fehler'] = array(dk_t('FEHLER.KEIN_SETUPTOKEN'));
        } else {
            $dk_m['setup'] = $dk_setup;
        }
    }
    /* Der Reiter, aus dem der Knopf kam - beide Reiter tragen denselben
     * Handler, und der Anwender soll die Antwort dort sehen, wo er war. */
    $dk_woher = ((string) ($_POST['activetab'] ?? '') === 'tab-test') ? 'test' : 'settings';
    dk_weiter($dk_woher, $dk_m);
}

/* ---------------- Portainer neu anlegen (C12) ----------------
 *
 * Eine geaenderte Port-Einstellung wirkt erst, wenn der Container neu
 * angelegt wird. Das tut dieser Knopf - nur fuer den eigenen Container,
 * nur mit Haekchen, und /opt/portainer bleibt. */
if (isset($_POST['portainer_neu_anlegen'])) {
    if (empty($_POST['neu_anlegen_bestaetigt'])) {
        dk_weiter('settings', array('fehler' => array(dk_t('FEHLER.NEU_ANLEGEN_BESTAETIGEN'))));
    }
    if (dk_vorgang_laeuft()) {
        dk_weiter('settings', array('fehler' => array(dk_t('FEHLER.VORGANG_LAEUFT'))));
    }
    dk_zeitgrenze(120);
    list($dk_na_ok, $dk_na_grund, $dk_na_name, $dk_na_detail) = dk_portainer_neu_anlegen();
    $dk_m = array();
    if ($dk_na_ok) {
        $dk_na_p = explode('/', $dk_na_detail);
        $dk_m['meldung'] = sprintf(dk_t('MELDUNG.NEU_ANGELEGT'), dk_e($dk_na_name),
            (int) $dk_na_p[0], (int) (isset($dk_na_p[1]) ? $dk_na_p[1] : 0));
    } elseif ($dk_na_grund === 'PORT_BELEGT') {
        $dk_m['fehler'] = array(sprintf(dk_t('FEHLER.NEU_ANLEGEN_PORT_BELEGT'), (int) $dk_na_detail));
    } elseif ($dk_na_grund === 'RM') {
        $dk_m['fehler'] = array(sprintf(dk_t('FEHLER.NEU_ANLEGEN_RM'), dk_e($dk_na_name), dk_e($dk_na_detail)));
    } elseif ($dk_na_grund === 'VOLUMES') {
        $dk_m['fehler'] = array(sprintf(dk_t('FEHLER.NEU_ANLEGEN_VOLUMES'), dk_e($dk_na_name)));
    } elseif ($dk_na_grund === 'RUN_ALT') {
        $dk_m['fehler'] = array(sprintf(dk_t('FEHLER.NEU_ANLEGEN_RUN_ALT'), dk_e($dk_na_name), dk_e($dk_na_detail)));
    } elseif ($dk_na_grund === 'RUN') {
        $dk_m['fehler'] = array(sprintf(dk_t('FEHLER.NEU_ANLEGEN_RUN'), dk_e($dk_na_name), dk_e($dk_na_detail)));
    } else {
        $dk_m['fehler'] = array(dk_t('FEHLER.NEU_ANLEGEN_' . $dk_na_grund));
    }
    dk_weiter('settings', $dk_m);
}

/* ---------------- Portainer-Abbild aktualisieren (a1) ----------------
 *
 * Verbesserungsbau 30.09.2026, Vorbild MGiSmart 1.1.19: im Hintergrund
 * (bin/dk_vorgang.php), nie im Seitenaufruf. Nur der eigene Container MIT
 * Label (Entscheidung 9) - das prueft der Handler vor dem Start und der
 * Vorgang noch einmal selbst. Das Merkmal prueft der Wachposten oben. */
if (isset($_POST['portainer_aktualisieren'])) {
    list($dk_ak_ok, $dk_ak_eigen) = dk_eigener_container(true);
    if (!$dk_ak_ok) {
        dk_weiter('settings', array('fehler' => array(dk_e(dk_t('AKT.NICHT_PRUEFBAR')))));
    }
    if ($dk_ak_eigen === null) {
        dk_weiter('settings', array('fehler' => array(dk_e(dk_t('AKT.KEIN_EIGENER')))));
    }
    if ($dk_ak_eigen[1] !== 'LABEL') {
        dk_weiter('settings', array('fehler' => array(dk_e(sprintf(dk_t('AKT.OHNE_LABEL'), $dk_ak_eigen[0])))));
    }
    list($dk_ak_gut, $dk_ak_satz) = dk_vorgang_starten();
    dk_weiter('settings', $dk_ak_gut ? array('meldung' => $dk_ak_satz)
                                     : array('fehler' => array(dk_e($dk_ak_satz))));
}

/* ---------------- Altbestand mit Label neu anlegen (Nachtrag 01.10.2026) ----------------
 *
 * Nur der eigene Altbestand ohne Label (Entscheidung 9), nur mit Haken, im
 * Hintergrund (bin/dk_vorgang.php label). Danach traegt er die Labels, und
 * der Knopf zum Aktualisieren (a1) erscheint. */
if (isset($_POST['portainer_label_anlegen'])) {
    if (empty($_POST['label_bestaetigt'])) {
        dk_weiter('settings', array('fehler' => array(dk_t('FEHLER.LABEL_BESTAETIGEN'))));
    }
    list($dk_lb_ok, $dk_lb_eigen) = dk_eigener_container(true);
    if (!$dk_lb_ok) {
        dk_weiter('settings', array('fehler' => array(dk_e(dk_t('AKT.NICHT_PRUEFBAR')))));
    }
    if ($dk_lb_eigen === null || $dk_lb_eigen[1] !== 'ALTBESTAND') {
        dk_weiter('settings', array('fehler' => array(dk_e(dk_t('AKT.KEIN_ALTBESTAND')))));
    }
    list($dk_lb_gut, $dk_lb_satz) = dk_vorgang_starten('label');
    dk_weiter('settings', $dk_lb_gut ? array('meldung' => $dk_lb_satz)
                                     : array('fehler' => array(dk_e($dk_lb_satz))));
}

$dk_da    = dk_bin();
list($dk_ok, $dk_grund, $dk_grundtext) = dk_zustand();
$dk_z     = dk_zaehlung();
$dk_pl    = dk_portainer_laeuft();
list($dk_eigen_ok, $dk_eigen, $dk_eigen_fremde) = dk_eigener_container();
$dk_knopf_neustart = sprintf(dk_t('EINST.B_NEUSTART_NAME'),
    ($dk_eigen_ok && $dk_eigen !== null) ? $dk_eigen[0] : dk_t('EIGEN.KEIN_NAME'));
$dk_koll  = dk_schluesselkollisionen($dk_z['liste']);
list($dk_port, $dk_port_gemessen, $dk_port_schema) = dk_portainer_port();
/* Der Host fuer die Links auf Portainer: geprueft wie bei den
 * Container-Ports (C11, C12). Taugt HTTP_HOST nicht, steht 'loxberry' da. */
$dk_host  = dk_seitenhost()[0];
if ($dk_host === '') { $dk_host = 'loxberry'; }
/* Schema und Port so, wie DIESE Seite gerade aufgerufen wurde.
 *
 * Bis 1.2.3 stand in der Anzeige fest 'http://' und ein um den Port
 * gekuerzter Rechnername, waehrend die Importdatei daneben das Schema aus
 * $_SERVER ableitete und den Port MITNAHM. Auf einem LoxBerry, der nur ueber
 * HTTPS oder auf einem abweichenden Port erreichbar ist, konnten die beiden
 * nicht gleichzeitig stimmen - und der Aufwand, der fuer die Schemaerkennung
 * in der Vorlage getrieben wurde, verpuffte an der Anzeige.
 */
$dk_schema = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
             || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443 ? 'https' : 'http';
$dk_hostport = (string) ($_SERVER['HTTP_HOST'] ?? 'loxberry');
$dk_basis = '/plugins/' . $dk_p['plugin'] . '/index.php?token=' . rawurlencode($dk_token);

$dk_zd      = dk_zustandsdatei();
$dk_alter   = dk_zustand_alter();
$dk_mqttlage = dk_mqtt_lage();
$dk_befund  = dk_befund();
$dk_wache   = dk_wachliste();
$dk_alle_ueberwacht = !$dk_cfg['wachliste'];
$dk_platz   = isset($dk_zd['platz']) ? $dk_zd['platz'] : array();
$dk_updates = isset($dk_zd['updates']) ? (array) $dk_zd['updates'] : array();

/* Log-Rotation von Docker. Ohne max-size schreibt der json-file-Treiber
 * unbegrenzt weiter - der einzige Punkt in diesem Plugin, der einen LoxBerry
 * unbootbar machen kann. Gelesen wird die Datei nur; geschrieben hat sie
 * postroot.sh bei der Installation, denn dafuer braucht es root. */
$dk_rot = array('gesetzt' => -1, 'max' => '', 'anzahl' => '');
if (@is_readable('/etc/docker/daemon.json')) {
    $dk_dj = json_decode((string) @file_get_contents('/etc/docker/daemon.json'), true);
    if (is_array($dk_dj)) {
        $dk_rot['gesetzt'] = isset($dk_dj['log-opts']['max-size']) ? 1 : 0;
        $dk_rot['max']     = isset($dk_dj['log-opts']['max-size']) ? (string) $dk_dj['log-opts']['max-size'] : '';
        $dk_rot['anzahl']  = isset($dk_dj['log-opts']['max-file']) ? (string) $dk_dj['log-opts']['max-file'] : '';
    }
} elseif (!@file_exists('/etc/docker/daemon.json')) {
    $dk_rot['gesetzt'] = 0;
}


/* ---------------- Einstellungen sichern ----------------
 *
 * Ausgegeben wird die VOLLE Konfiguration - samt Aktionstoken und dem
 * Einrichtungstoken von Portainer. Ohne sie stuenden nach dem Zurueckspielen
 * alle Felder richtig, und das Plugin kaeme trotzdem nicht an die Anlage; die
 * Datei waere wertlos. Damit traegt sie Geheimnisse, und der Hinweis am Knopf
 * sagt das. Seit 1.3.29 baut das gemeinsame Sicherungsmodul Kopf und Inhalt
 * (dk_sicherung_bauen()); wuerde das eigene Zurueckspielen die Datei abweisen,
 * steht das als _warnung im Kopf - nur Namen, nie Werte (X-3). */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dk_sichern'])) {
    $dk_js = sicherung_json(dk_sicherung_bauen());
    if ($dk_js !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="docker_einstellungen_'
               . date('Ymd_His') . '.json"');
        echo $dk_js;
        exit;
    }
    dk_weiter('settings', array('fehler' => array(dk_t('EINST.SICH_SCHREIBFEHLER'))));
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * 1.3.29: ueber das gemeinsame Sicherungsmodul, in jeder Linie gleich. Den
 * Eingang prueft sicherung_eingang(): zuerst der Haken zurueck_ok (ohne ihn
 * wird nichts gelesen und nichts geaendert), dann is_uploaded_file() (sonst
 * liesse sich jede Datei des Servers unterschieben) und die Groessengrenze des
 * Moduls. sicherung_zurueckspielen() liest, prueft, verwirft Unbekanntes mit
 * Namen, laesst leere Werte den bisherigen stehen und aendert bei einer
 * Beanstandung GAR NICHTS (alle Beanstandungen, nicht nur die erste). Was
 * diese Linie davor und danach tut, steht in den Rueckrufen. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dk_zurueck'])) {
    $dk_b = dk_sicherung_beschreibung();
    $dk_bfehler = array();
    list($dk_roh, $dk_ab) = sicherung_eingang($dk_b, $_POST, $_FILES, 'dk_sicherung');
    if ($dk_ab !== null) {
        $dk_r = $dk_ab;
    } else {
        $dk_tsspaet = array();
        $dk_tsbekannt = $dk_b['schluessel']['tts']['schluessel'];
        /* Nr. 36 b: die Sprechtoken stehen nie in einer Sicherung - eine Datei, die eines traegt, hat die Pruefung
         * abgewiesen; die geltenden bleiben. Welle Mehrfach-Ziele (1.3.20): fehlt die Liste der weiteren Ziele
         * (Sicherung einer aelteren Fassung), gelten die jetzigen weiter - genannt im Hinweis. Was der Block der
         * Datei nicht traegt, gilt weiter wie eingestellt (ansage_vervollstaendigen(), wie bis 1.3.28); aus dem
         * geltenden Block kommt nur, was der Knoten nennt. */
        $dk_b['vorbereiten'] = function ($neu, $jetzt) use (&$dk_tsspaet, $dk_tsbekannt) {
            if (isset($neu['tts']) && is_array($neu['tts'])) {
                $tj = array_intersect_key(dk_tts($jetzt), $dk_tsbekannt);
                list($neu['tts'], $dk_tsspaet) = ansage_sicherung_spaet($neu['tts'], $tj);
                list($tv) = ansage_vervollstaendigen($neu['tts'] + $tj, 'aus');
                $neu['tts'] = ansage_sicherung_tokens_behalten($tv, $tj);
            }
            return $neu;
        };
        $dk_b['speichern'] = function ($neu, $jetzt, $r) { return dk_sicherung_speichern($neu, $r); };
        $dk_b['zweitschrift'] = 'dk_sicherung_zweitschriften';
        /* Den Dienst nachziehen UND sagen, was mit ihm geschah (Regeln/05). Nur Saetze ohne Werte. */
        $dk_b['nachziehen'] = function ($neu, $jetzt, $r) use (&$dk_tsspaet, &$dk_bfehler, $dk_roh) {
            $h = array();
            if ($dk_tsspaet) { $h[] = sprintf(dk_t('EINST.SICH_SPAET'), implode(', ', $dk_tsspaet)); }
            if (isset($r['teile']['setup_token']) && is_string($r['teile']['setup_token'])
                && $r['teile']['setup_token'] !== '') {
                $h[] = dk_t('EINST.SICH_SETUP_UEBERNOMMEN');
            }
            /* E-E12: Steuerfreigabe und Neustartliste kommen nie aus einer Sicherung. Traegt die Datei sie (1.3.19 bis
             * 1.3.28 schrieben sie), sagt die Meldung, dass sie nicht uebernommen wurden. */
            $dk_d = json_decode((string) $dk_roh, true);
            $dk_nie = is_array($dk_d) ? array_values(array_intersect(dk_nie_aus_sicherung(), array_keys($dk_d))) : array();
            if ($dk_nie) { $h[] = sprintf(dk_t('EINST.SICH_STEUER'), implode(', ', $dk_nie)); }
            /* N6 (1.3.19): anderes Praefix oder MQTT aus aus der Sicherung - die retained Themen des alten Praefixes
             * werden vorgemerkt wie beim Speichern im Reiter MQTT. */
            if (!empty($jetzt['mqtt_aktiv'])
                && (empty($neu['mqtt_aktiv']) || $neu['mqtt_praefix'] !== $jetzt['mqtt_praefix'])) {
                $dk_nv = dk_mqtt_abraeumen_vormerken($jetzt['mqtt_praefix']);
                if ($dk_nv >= 0) { $h[] = sprintf(dk_t('MELDUNG.ABRAEUMEN_VORGEMERKT'), $dk_nv, $jetzt['mqtt_praefix']); }
            }
            $h[] = dk_t('EINST.SICH_DIENST');
            /* SEIT 1.3.28: sagen, was mit der Befehlsbruecke geschah. */
            list($dk_bm, $dk_bf) = dk_bruecke_bericht(dk_bruecke_schalten(dk_config()));
            if ($dk_bm !== '') { $h[] = $dk_bm; }
            if ($dk_bf !== '') { $dk_bfehler[] = $dk_bf; }     // fertig maskiert (dk_bruecke_bericht())
            return $h;
        };
        $dk_r = sicherung_zurueckspielen($dk_b, $dk_roh);
    }
    /* Fehler gibt die Seite unmaskiert aus (fertig maskiert vom Modul), die Meldung maskiert sie selbst (dk_e) - deshalb
     * die Hinweise einmal im Klartext ('e', Regeln/05 "Meldungen als Klartext"). */
    $dk_mf = sicherung_meldungen($dk_b, $dk_r);
    $dk_mh = sicherung_meldungen(array('e' => function ($s) { return $s; }) + $dk_b, $dk_r);
    $dk_m = array();
    if ($dk_mf['fehler'] || $dk_bfehler) { $dk_m['fehler'] = array_merge($dk_mf['fehler'], $dk_bfehler); }
    if ($dk_mh['hinweise']) { $dk_m['meldung'] = implode(' ', $dk_mh['hinweise']); }
    dk_weiter('settings', $dk_m);
}


if (class_exists('LBWeb', false)) {
    /* Hilfe in der eingestellten Sprache.
     *
     * Bis 1.1.0 stand hier fest 'help.html', und diese Datei war fest deutsch.
     * Gemeldet von einem Mitleser, zutreffend.
     *
     * In 1.2.0 stand hier eine Auswahl zwischen help.html und help_en.html,
     * weil ungeprueft war, welchen Pfad lbheader() absucht. Das ist am
     * 10.08.2026 an libs/phplib/loxberry_web.php nachgeholt worden:
     * LBWeb::gethelp() nimmt die genannte Datei aus templates/help/, leitet
     * daraus <name>.ini ab und laesst readlanguage() die Sprachdateien in
     * templates/lang/ suchen - also help_de.ini und help_en.ini. Die Auswahl
     * hier ist damit ueberfluessig; die Sprache waehlt LoxBerry selbst.
     */
    // D16 (1.3.19): die Wiki-Seite des Plugins statt der Startseite des Wikis.
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel('Docker NG', __DIR__), 'https://wiki.loxberry.de/plugins/docker_ng_timanders22/start', 'help.html');
}

?>
<style>
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
          padding: 9px 18px; font-size: 0.95em; color: #444 !important; text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-feld .ui-input-text input, .sm-feld .ui-input-text textarea { font-size: 0.95em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
/* Rollbehaelter fuer Tabellen, die breiter sind als das Fenster. Aus der
   VORLAGE_hausstandard.css.html - bis 1.2.3 fehlte er als einzige Klasse des
   Hausstandards in diesem Plugin. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen. jQuery Mobile ist mit
   data-role="none" abgeschaltet, und ohne eigenen Pfeil sieht das Feld dann
   aus wie ein Textfeld. Der Rautenzeichen im SVG MUSS als %23 stehen - in
   einer Data-URI beginnt mit # der Fragmentbezeichner, und die Farbe faellt
   still aus. */
.sm-wrap select {
	-webkit-appearance: none; -moz-appearance: none; appearance: none;
	border: 1px solid #ccc; border-radius: 6px; background-color: #fff;
	padding: 8px 32px 8px 10px; font-size: 0.95em; max-width: 520px;
	background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath fill='%23546e7a' d='M1 1l6 6 6-6'/%3E%3C/svg%3E");
	background-repeat: no-repeat; background-position: right 10px center; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-size: 0.85em;
    overflow: auto; margin: 8px 0; max-height: 420px; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }
.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
.sm-aus { color: #b00000; font-weight: 700; }
.sm-setup { font-size: 1.05em; font-weight: 700; letter-spacing: 0.03em; user-select: all; }
/* X-2: das beanstandete Feld nach der Umleitung (eigene Zutat, nicht aus der Vorlage). */
.sm-beanstandet { outline: 2px solid #b00000 !important; outline-offset: 1px; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
/* Welle Bild 13 (1.3.16): Abschnitt, Schritte und Hinweise der Baustein-Liste (wie APC-UPS NG 1.2.20). */
.sm-wrap h4.sm-h4 { color: #4f7d17; font-size: 0.98em; font-weight: 700; margin: 22px 0 4px;
    padding-top: 10px; border-top: 1px solid #e0e0e0; }
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
/* Gruppe 21 (1.3.19): graue Hinweise (ausgeschaltet ist eine Entscheidung, Regeln/04), Knoepfe in Tabellenzeilen,
   der zugeklappte alte HTTP-Weg. */
.sm-grau { border: 1px solid #d5d5d5; background: #f3f3f3; border-radius: 6px; padding: 10px 12px; margin: 12px 0;
    font-size: 0.9em; color: #555; }
.sm-wrap .sm-btn.sm-btn-zeile { min-width: 0; padding: 4px 10px !important; font-size: 0.85em; margin-top: 4px !important; }
.sm-alt { border: 1px solid #ddd; border-radius: 6px; padding: 8px 12px; margin: 16px 0; background: #fafafa; }
.sm-alt > summary { cursor: pointer; font-weight: 700; color: #4f7d17; }
</style>

<div class="sm-wrap">
<h2><?= dk_e(dk_t('ALLGEMEIN.TITEL')) ?></h2>
<p class="sm-hilfe"><?= dk_t('ALLGEMEIN.EINLEITUNG') ?></p>

<?php if ($dk_da === '') { ?>
<div class="sm-warnung"><?= dk_t('MELDUNG.KEIN_DOCKER') ?></div>
<?php } elseif (!$dk_ok) { ?>
<?php /* Docker ist da, aber nicht ansprechbar. Genau hier faellt es auf -
       * die Containerliste bliebe sonst leer, und das saehe aus wie
       * 'es laeuft eben nichts'. Der Grund steht im Klartext dabei. */ ?>
<div class="sm-warnung"><b><?= dk_e(dk_t('MELDUNG.T_NICHT_ERREICHBAR')) ?></b><br>
<?= dk_e($dk_grundtext) ?></div>
<?php } ?>
<?php if ($dk_meldung !== '') { ?>
<div class="sm-hinweis"><?= dk_e($dk_meldung) ?></div>
<?php } ?>
<?php foreach ($dk_fehler as $dk_f) { ?>
<div class="sm-warnung"><?= $dk_f ?></div>
<?php } ?>
<?php /* 1.3.33: Lade-Beanstandungen (Regeln/05) - gelber Kasten; einmal je Aenderung ins Protokoll. */
$dk_lade = dk_lade_beanstandungen();
dk_lade_melden($dk_lade); ?>
<?= sicherung_lade_kasten(dk_sicherung_beschreibung(), isset($dk_lade) ? $dk_lade : dk_lade_beanstandungen(),
        '<input data-role="none" type="hidden" name="fmt" value="' . dk_e($dk_fmt) . '"><input data-role="none" type="hidden" name="activetab" value="' . dk_e($dk_tab) . '">') ?>
<?php if (dk_eingaben_aktiv() !== '') { ?>
<div class="sm-hinweis"><?= dk_t('EINST.EINGABEN') ?></div>
<?php } ?>

<?php /* Kopf (Entscheidung Nr. 43, seit 1.3.13): Statusuebersicht ueber den
       * Reitern, immer sichtbar. Hierher gewandert aus dem Reiter
       * Einstellungen, wo bis 1.3.12 der Abschnitt "Zustand" mit Kacheln
       * stand. Nur Werte, die die Seite schon gelesen hat - keine eigene
       * Abfrage. Der Gesamtbefund ist dieselbe Quelle, die auch das
       * Benachrichtigungszentrum und der LoxBerry-Healthcheck benutzen. Drei
       * Stellen, die dasselbe anders sagen, waeren zwei zu viel. */ ?>
<table class="sm-tbl" style="max-width:620px">
<tr><th><?= dk_e(dk_t('EINST.KOPF_EIGENSCHAFT')) ?></th><th><?= dk_e(dk_t('EINST.KOPF_WERT')) ?></th></tr>
<tr><td><?= dk_e(dk_t('EINST.K_DOCKER')) ?></td>
	<td class="<?= $dk_da !== '' ? 'sm-an' : 'sm-aus' ?>"><?= $dk_da !== '' ? dk_e(dk_t('ALLGEMEIN.JA')) : dk_e(dk_t('ALLGEMEIN.NEIN')) ?></td></tr>
<tr><td><?= dk_e(dk_t('TEST.F_TAKT')) ?></td>
<?php if ($dk_alter < 0) { ?>
	<td class="sm-aus"><?= dk_e(dk_t('EINST.KOPF_TAKT_NIE')) ?></td>
<?php } elseif ($dk_alter <= dk_takt_grenze()) { ?>
	<td class="sm-an"><?= dk_e(sprintf(dk_t('TEST.A_TAKT_OK'), $dk_alter)) ?></td>
<?php } else { ?>
	<td class="sm-aus"><?= dk_e(sprintf(dk_t('TEST.A_TAKT_ALT'), (int) round($dk_alter / 60))) ?></td>
<?php } ?></tr>
<tr><td><?= dk_e(dk_t('EINST.K_GESAMT')) ?></td><td><?= (int) $dk_z['gesamt'] ?></td></tr>
<tr><td><?= dk_e(dk_t('EINST.K_LAEUFT')) ?></td><td><?= (int) $dk_z['laeuft'] ?></td></tr>
<tr><td><?= dk_e(dk_t('EINST.K_GESTOPPT')) ?></td><td><?= (int) $dk_z['gestoppt'] ?></td></tr>
<tr><td><?= dk_e(dk_t('EINST.K_AUSFALL')) ?></td>
	<td class="<?= $dk_z['ausfall'] ? 'sm-aus' : 'sm-an' ?>"><?= (int) $dk_z['ausfall'] ?></td></tr>
<?php if ($dk_z['pausiert']) { ?>
<tr><td><?= dk_e(dk_t('EINST.K_PAUSIERT')) ?></td><td class="sm-aus"><?= (int) $dk_z['pausiert'] ?></td></tr>
<?php } ?>
<tr><td><?= dk_e(dk_t('EINST.K_UNGESUND')) ?></td>
	<td class="<?= $dk_z['ungesund'] ? 'sm-aus' : 'sm-an' ?>"><?= (int) $dk_z['ungesund'] ?></td></tr>
<?php if ($dk_z['fehlt']) { ?>
<tr><td><?= dk_e(dk_t('EINST.K_FEHLT')) ?></td><td class="sm-aus"><?= (int) $dk_z['fehlt'] ?></td></tr>
<?php } ?>
<?php if ($dk_z['schleife']) { ?>
<tr><td><?= dk_e(dk_t('EINST.K_SCHLEIFE')) ?></td><td class="sm-aus"><?= (int) $dk_z['schleife'] ?></td></tr>
<?php } ?>
<tr><td><?= dk_e(dk_t('EINST.K_PORTAINER')) ?></td>
	<td class="<?= $dk_pl ? 'sm-an' : 'sm-aus' ?>"><?= $dk_pl ? dk_e(dk_t('ALLGEMEIN.LAEUFT')) : dk_e(dk_t('ALLGEMEIN.GESTOPPT')) ?></td></tr>
<?php if (isset($dk_platz['frei_mb']) && (int) $dk_platz['frei_mb'] >= 0) { ?>
<tr><td><?= dk_e(dk_t('EINST.K_PLATZ')) ?></td>
	<td class="<?= ((int) $dk_cfg['platz_grenze_mb'] > 0 && (int) $dk_platz['frei_mb'] < (int) $dk_cfg['platz_grenze_mb']) ? 'sm-aus' : 'sm-an' ?>"><?= (int) $dk_platz['frei_mb'] ?> MB</td></tr>
<?php } ?>
<tr><td><?= dk_e(dk_t('EINST.BEFUND')) ?></td>
	<td class="<?= $dk_befund['schwere'] <= 4 ? 'sm-aus' : 'sm-an' ?>"><?= dk_e($dk_befund['text']) ?></td></tr>
<?php if ($dk_da !== '') { ?>
<tr><td><?= dk_e(dk_t('EINST.KOPF_FASSUNG')) ?></td><td><span class="sm-mono"><?= dk_e(dk_version()) ?></span></td></tr>
<?php } ?>
</table>
<p class="sm-hilfe"><?= dk_t('EINST.K_HINWEIS') ?></p>

<div class="sm-tabs">
	<a class="sm-tab<?= $dk_tab === 'tab-settings' ? ' sm-active' : '' ?>" data-ziel="tab-settings" href="index.php?form=settings"><?= dk_e(dk_t('REITER.EINSTELLUNGEN')) ?></a>
	<a class="sm-tab<?= $dk_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" data-ziel="tab-schaubild" href="index.php?form=schaubild"><?= dk_e(dk_t('SCHAUBILD.REITER')) ?></a>
	<a class="sm-tab<?= $dk_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" data-ziel="tab-mqtt"     href="index.php?form=mqtt"><?= dk_e(dk_t('REITER.MQTT')) ?></a>
	<a class="sm-tab<?= $dk_tab === 'tab-loxone' ? ' sm-active' : '' ?>" data-ziel="tab-loxone"   href="index.php?form=loxone"><?= dk_e(dk_t('REITER.LOXONE')) ?></a>
	<a class="sm-tab<?= $dk_tab === 'tab-test' ? ' sm-active' : '' ?>" data-ziel="tab-test"     href="index.php?form=test"><?= dk_e(dk_t('REITER.TEST')) ?></a>
	<a class="sm-tab<?= $dk_tab === 'tab-log' ? ' sm-active' : '' ?>" data-ziel="tab-log"      href="index.php?form=log"><?= dk_e(dk_t('REITER.LOG')) ?></a>
</div>

<!-- ======================= Einstellungen ======================= -->
<div class="sm-seite<?= $dk_tab === 'tab-settings' ? ' sm-active' : '' ?>" id="tab-settings">
<div class="sm-hinweis"><?= dk_t('EINST.WAS_IST_DAS') ?></div>

<h2><?= dk_e(dk_t('EINST.PORTAINER')) ?></h2>
<p class="sm-hilfe"><?= dk_t('EINST.PORTAINER_TEXT') ?></p>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i><?= dk_e(dk_t('LEGENDE.LESEN')) ?></span>
<span><i class="sm-punkt sm-b-technik"></i><?= dk_e(dk_t('LEGENDE.TECHNIK')) ?></span>
<span><i class="sm-punkt sm-b-aktion"></i><?= dk_e(dk_t('LEGENDE.AKTION')) ?></span>
</div>
<div class="sm-knopfreihe">
	<a data-role="none" class="sm-btn sm-b-lesen" target="_blank"
	   href="<?= dk_e($dk_port_schema) ?>://<?= dk_e($dk_host) ?>:<?= (int) $dk_port ?>"><?= dk_e(dk_t('EINST.B_OEFFNEN')) ?></a>
</div>
<p class="sm-hilfe"><?= $dk_port_gemessen
	? sprintf(dk_t('EINST.PORT_GEMESSEN'), (int) $dk_port)
	: sprintf(dk_t('EINST.PORT_VERMUTET'), (int) $dk_port) ?></p>
<div class="sm-hinweis"><?= dk_t('EINST.KEIN_IFRAME') ?></div>
<?php /* Welcher Container ist der eigene? (C1, Entscheidung 9) Nur diesen
       * startet der Knopf neu und entfernt die Deinstallation. */ ?>
<?php if (!$dk_eigen_ok) { ?>
<div class="sm-hinweis"><?= dk_e(dk_t('EIGEN.NICHT_PRUEFBAR')) ?></div>
<?php } elseif ($dk_eigen !== null) { ?>
<div class="sm-hinweis"><?= sprintf(dk_t('EIGEN.GEFUNDEN'), dk_e($dk_eigen[0]),
    dk_e(dk_t('EIGEN.GRUND_' . $dk_eigen[1])), dk_e($dk_eigen[2])) ?></div>
<?php
/* Die Ports, die der eigene Container WIRKLICH hat (C12, docker inspect),
 * gegen die Einstellung. Weichen sie ab, sagt die Seite, dass die
 * Einstellung erst beim Neuanlegen wirkt, und bietet den Knopf an. */
list($dk_pi_ok, $dk_pi_h, $dk_pi_s) = dk_portainer_ports_ist();
$dk_soll_h = (int) $dk_cfg['portainer_port'];
$dk_soll_s = (int) $dk_cfg['portainer_https_port'];
if ($dk_pi_ok) { ?>
<div class="sm-hinweis"><?= sprintf(dk_t('EIGEN.PORTS_IST'),
    dk_e($dk_pi_h > 0 ? (string) $dk_pi_h : dk_t('EIGEN.PORT_KEINER')),
    dk_e($dk_pi_s > 0 ? (string) $dk_pi_s : dk_t('EIGEN.PORT_KEINER'))) ?></div>
<?php if ($dk_pi_h !== $dk_soll_h || $dk_pi_s !== $dk_soll_s) { ?>
<div class="sm-warnung"><?= sprintf(dk_t('EIGEN.PORTS_ABWEICHUNG'), $dk_soll_h, $dk_soll_s) ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-knopfreihe">
	<label style="display:flex; align-items:center; gap:6px; margin-right:10px;"><input data-role="none" type="checkbox" name="neu_anlegen_bestaetigt" value="1"> <?= sprintf(dk_t('EINST.L_NEU_ANLEGEN_OK'), dk_e($dk_eigen[0])) ?></label>
	<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="portainer_neu_anlegen" value="1"><?= dk_e(dk_t('EINST.B_NEU_ANLEGEN')) ?></button>
</div>
</form></div>
<?php } ?>
<?php } ?>
<?php } else { ?>
<div class="sm-warnung"><?= dk_t('EIGEN.KEINER') ?></div>
<?php } ?>
<?php if ($dk_eigen_ok && $dk_eigen_fremde) { ?>
<div class="sm-hinweis"><?= dk_t('EIGEN.FREMDE_TITEL') ?> <?= dk_eigen_hinweis($dk_eigen_fremde) ?></div>
<?php } ?>
<?php
/* a1 (Verbesserungsbau 30.09.2026): das Abbild des eigenen Portainer
 * aktualisieren. Der Knopf steht nur bei einem Container MIT Label; laeuft
 * der Vorgang, steht sein Stand da, und die Seite laedt sich neu. */
$dk_vg = dk_vorgang();
$dk_vg_laeuft = in_array($dk_vg['zustand'], array('gestartet', 'laeuft'), true);
?>
<h3><?= dk_e(dk_t('EINST.AKTUALISIEREN')) ?></h3>
<?php if ($dk_vg_laeuft) { ?>
<?php if ($dk_tab === 'tab-settings') { ?>
<meta http-equiv="refresh" content="5;url=index.php?form=settings">
<?php } ?>
<div class="sm-hinweis"><?= dk_e(sprintf(dk_t((isset($dk_vg['vorgang']) && $dk_vg['vorgang'] === 'label')
    ? 'VORGANG.SEIT_LABEL' : 'VORGANG.SEIT'), max(0, time() - (int) $dk_vg['start']))) ?></div>
<?php } elseif ($dk_eigen_ok && $dk_eigen !== null && $dk_eigen[1] === 'LABEL') { ?>
<p class="sm-hilfe"><?= sprintf(dk_t('EINST.H_AKTUALISIEREN'), dk_e($dk_eigen[2])) ?></p>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-knopfreihe">
	<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="portainer_aktualisieren" value="1"><?= dk_e(dk_t('EINST.B_AKTUALISIEREN')) ?></button>
</div>
</form>
<?php } elseif ($dk_eigen_ok && $dk_eigen !== null) { ?>
<div class="sm-hinweis"><?= sprintf(dk_t('EINST.AKT_ALTBESTAND'), dk_e($dk_eigen[0])) ?></div>
<?php if ($dk_eigen[1] === 'ALTBESTAND') { /* Nachtrag 01.10.2026: einmal mit Label neu anlegen */ ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<p class="sm-hilfe"><?= dk_t('EINST.H_LABEL_ANLEGEN') ?></p>
<div class="sm-knopfreihe">
	<label style="display:flex; align-items:center; gap:6px; margin-right:10px;"><input data-role="none" type="checkbox" name="label_bestaetigt" value="1"> <?= sprintf(dk_t('EINST.L_LABEL_OK'), dk_e($dk_eigen[0])) ?></label>
	<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="portainer_label_anlegen" value="1"><?= dk_e(dk_t('EINST.B_LABEL_ANLEGEN')) ?></button>
</div>
</form>
<?php } ?>
<?php } else { ?>
<p class="sm-hilfe"><?= dk_e(dk_t('EINST.AKT_KEIN_EIGENER')) ?></p>
<?php } ?>
<?php if (in_array($dk_vg['zustand'], array('fertig', 'fehler', 'abgebrochen'), true)) { ?>
<div class="<?= $dk_vg['zustand'] === 'fertig' ? 'sm-hinweis' : 'sm-warnung' ?>"><b><?= dk_e(dk_t('VORGANG.' . strtoupper($dk_vg['zustand']))) ?></b>
(<?= dk_e(date('Y-m-d H:i:s', (int) ($dk_vg['ende'] ? $dk_vg['ende'] : $dk_vg['start']))) ?>)<?= (string) $dk_vg['meldung'] !== '' ? ': ' . dk_e((string) $dk_vg['meldung']) : '' ?></div>
<?php } ?>

<h3><?= dk_e(dk_t('EINST.SETUPTOKEN')) ?></h3>
<p class="sm-hilfe"><?= dk_t('EINST.SETUPTOKEN_TEXT') ?></p>
<div class="sm-knopfreihe">
	<form action="index.php" method="post">
	<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-settings">
		<input data-role="none" type="hidden" name="tokenzeigen" value="1">
		<button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= dk_e(dk_t('EINST.B_SETUPZEIGEN')) ?></button>
	</form>
	<form action="index.php" method="post">
	<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-settings">
		<input data-role="none" type="hidden" name="portainerneu" value="1">
		<button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?= dk_e($dk_knopf_neustart) ?></button>
	</form>
</div>
<?php if ($dk_setup !== '') { ?>
<div class="sm-hinweis"><b><?= dk_e(dk_t('EINST.SETUPTOKEN')) ?>:</b>
	<span class="sm-mono sm-setup"><?= dk_e($dk_setup) ?></span><br>
	<span class="sm-hilfe"><?= dk_t('EINST.SETUPTOKEN_GEFUNDEN') ?></span></div>
<?php } ?>
<?php if ($dk_rohlog !== '') { ?>
<pre class="sm-pre"><?= dk_e($dk_rohlog) ?></pre>
<?php } ?>

<h2><?= dk_e(dk_t('EINST.CONTAINER')) ?></h2>
<?php if ($dk_koll) { ?>
<?php /* Zwei Container, deren Namen nach der Saeuberung auf denselben
	   * Loxone-Schluessel fallen. Bis 1.2.3 geschah das lautlos: die
	   * Statuszeile trug den Schluessel zweimal, Loxone nahm das erste
	   * Vorkommen, der zweite Container war unbeobachtet. */ ?>
<div class="sm-warnung"><b><?= dk_e(dk_t('EINST.T_KOLLISION')) ?></b><br>
<?php foreach ($dk_koll as $dk_s => $dk_n) { ?>
<span class="sm-mono">C_<?= dk_e($dk_s) ?></span> &larr; <?= dk_e(implode(', ', $dk_n)) ?><br>
<?php } ?>
<span class="sm-hilfe"><?= dk_t('EINST.H_KOLLISION') ?></span></div>
<?php } ?>
<?php
/* Container der Wachliste, die es gar nicht (mehr) gibt. Das ist der Fall,
 * um dessentwillen es die Wachliste ueberhaupt gibt - er gehoert nach oben,
 * nicht ans Ende einer Tabelle. */
$dk_fehlende = array();
foreach ($dk_z['wache'] as $dk_wn => $dk_ww) { if ($dk_ww === -1) { $dk_fehlende[] = $dk_wn; } }
if ($dk_fehlende) { ?>
<div class="sm-warnung"><b><?= dk_e(dk_t('EINST.T_FEHLT')) ?></b>
<span class="sm-mono"><?= dk_e(implode(', ', $dk_fehlende)) ?></span><br>
<span class="sm-hilfe"><?= dk_t('EINST.H_FEHLT') ?></span></div>
<?php } ?>
<?php
/* X-5 (Verbesserungsbau 30.09.2026): Container, deren Plugin es auf diesem
 * LoxBerry nicht mehr gibt - nur ein Hinweis, kein Knopf. Entfernen
 * entscheidet der Anwender in Portainer. */
$dk_verwaist = array();
foreach ($dk_z['liste'] as $dk_c) {
    $dk_pz = dk_plugin_zuordnung($dk_c);
    if ($dk_pz[2] === 'VERWAIST') { $dk_verwaist[] = $dk_c['name'] . ' (' . $dk_pz[0] . ')'; }
}
if ($dk_verwaist) { ?>
<div class="sm-hinweis"><b><?= dk_e(dk_t('EINST.T_VERWAIST')) ?></b>
<span class="sm-mono"><?= dk_e(implode(', ', $dk_verwaist)) ?></span><br>
<span class="sm-hilfe"><?= dk_t('EINST.H_VERWAIST') ?></span></div>
<?php } ?>
<?php if ($dk_z['liste']) { ?>
<?php
/* Gruppe 21 (1.3.19): Containertabelle mit Spalte "Neustart aus Loxone" (V3, E-E6) und je Zeile einem orangen Knopf
 * "Neu starten" mit Rueckfrage (Regeln/04 :274/:283). Das Kaestchen wirkt nur fuer Container mit Haken in der
 * Wachliste (ausdrueckliche Wachliste - "alle" ist keine Freigabe); gesperrt mit Grund beim eigenen Portainer, bei
 * einem Container mit dem eigenen Label und bei Broker-/Gateway-Containern (fester Schutz, E-E2). Der Knopf haengt
 * ueber das HTML-Attribut form= an einem eigenen Formular unter der Tabelle (kein Formular im Formular); keiner beim
 * eigenen Portainer (dort der vorhandene Knopf). OOM (V2): Zusatz in der Spalte Stand, wenn der Container nicht laeuft. */
$dk_ns_formen = array();
$dk_ns_liste = dk_eingabe_liste('wache', 'neustart_erlaubt');
$dk_ns_eigen = ($dk_eigen_ok && $dk_eigen !== null) ? $dk_eigen[0] : null;
$dk_ns_schutzports = dk_schutzports();
?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="wache_gesetzt" value="1">
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= dk_e(dk_t('EINST.T_WACHE')) ?></th><th><?= dk_e(dk_t('EINST.T_NAME')) ?></th><th><?= dk_e(dk_t('EINST.T_ABBILD')) ?></th><th><?= dk_e(dk_t('EINST.T_PLUGIN')) ?></th><th><?= dk_e(dk_t('EINST.T_STAND')) ?></th><th><?= dk_e(dk_t('EINST.T_GESUND')) ?></th><th><?= dk_e(dk_t('EINST.T_AUTOSTART')) ?></th><th><?= dk_e(dk_t('EINST.T_ZUSTAND')) ?></th><th><?= dk_e(dk_t('EINST.T_PORTS')) ?></th><th><?= dk_e(dk_t('BEFEHL.T_SPALTE')) ?></th></tr>
<?php $dk_seitenhost = dk_seitenhost(); ?>
<?php $dk_wl = dk_eingabe_liste('wache', 'wache'); /* X-2: nach einer Beanstandung die angehakten */ ?>
<?php foreach ($dk_z['liste'] as $dk_c) {
    $dk_ns_sperre = '';
    if ($dk_ns_eigen !== null && $dk_c['name'] === $dk_ns_eigen) { $dk_ns_sperre = dk_t('BEFEHL.T_GESPERRT_EIGEN'); }
    elseif (isset($dk_c['lb_ordner']) && is_string($dk_c['lb_ordner']) && $dk_c['lb_ordner'] === $dk_p['plugin']) { $dk_ns_sperre = dk_t('BEFEHL.T_GESPERRT_EIGEN'); }
    elseif (dk_neustart_schutz($dk_c, $dk_ns_schutzports) !== '') { $dk_ns_sperre = dk_t('BEFEHL.T_GESPERRT_BROKER'); }
    $dk_ns_an = $dk_ns_liste !== null ? in_array($dk_c['name'], $dk_ns_liste, true) : in_array($dk_c['name'], $dk_cfg['neustart_erlaubt'], true);
    $dk_ns_knopf = ($dk_ns_eigen === null || $dk_c['name'] !== $dk_ns_eigen);
    if ($dk_ns_knopf) { $dk_ns_formen[] = $dk_c['name']; }
?>
<tr><td><input data-role="none" type="checkbox" name="wache[]" value="<?= dk_e($dk_c['name']) ?>"
	<?= ($dk_wl !== null ? in_array($dk_c['name'], $dk_wl, true)
	     : ($dk_alle_ueberwacht || in_array($dk_c['name'], $dk_wache, true))) ? 'checked' : '' ?>></td>
	<td><span class="sm-mono"><?= dk_e($dk_c['name']) ?></span></td>
	<td><?= dk_e($dk_c['image']) ?><?php if (isset($dk_updates[$dk_c['name']]) && (int) $dk_updates[$dk_c['name']] === 1) { ?>
		<br><span class="sm-hilfe"><?= dk_e(dk_t('EINST.T_UPDATE')) ?></span><?php } ?></td>
	<td><?= dk_plugin_html($dk_c) /* X-5, V1: fertig maskiert */ ?></td>
	<td class="<?= $dk_c['laeuft'] ? 'sm-an' : ($dk_c['ausfall'] ? 'sm-aus' : '') ?>"><?= dk_e(dk_t('STAND.' . strtoupper($dk_c['zustand']))) ?><?php if (!empty($dk_c['oom']) && empty($dk_c['laeuft'])) { ?>
		<br><span class="sm-aus"><?= dk_e(dk_t('EINST.T_OOM')) ?></span><?php } ?></td>
	<td class="<?= $dk_c['gesund'] === 3 ? 'sm-aus' : ($dk_c['gesund'] === 2 ? 'sm-an' : '') ?>"><?= dk_e(dk_t('GESUND.G' . (int) $dk_c['gesund'])) ?></td>
	<td class="<?= $dk_c['autostart'] === 0 ? 'sm-aus' : '' ?>"><?= dk_e(dk_t('AUTOSTART.A' . (int) $dk_c['autostart'])) ?></td>
	<td><?= dk_e($dk_c['status']) ?></td>
	<td><?= dk_ports_html($dk_c, $dk_seitenhost) /* C11: fertig maskiert */ ?></td>
	<td><?php if ($dk_ns_sperre !== '') { ?><input data-role="none" type="checkbox" disabled title="<?= dk_e($dk_ns_sperre) ?>"> <span class="sm-hilfe"><?= dk_e($dk_ns_sperre) ?></span><?php } else { ?><label><input data-role="none" type="checkbox" name="neustart_erlaubt[]" value="<?= dk_e($dk_c['name']) ?>"<?= $dk_ns_an ? ' checked' : '' ?><?= dk_markierung('neustart_erlaubt') ?>></label><?php } ?>
	<?php if ($dk_ns_knopf) { ?><br><button data-role="none" class="sm-btn sm-b-aktion sm-btn-zeile" type="submit" form="dk_ns_<?= count($dk_ns_formen) - 1 ?>" onclick="return confirm(<?= dk_e(json_encode(sprintf(dk_t($dk_ns_sperre === dk_t('BEFEHL.T_GESPERRT_BROKER') ? 'BEFEHL.F_RUECKFRAGE_BROKER' : 'BEFEHL.F_NEUSTART_RUECKFRAGE'), $dk_c['name']))) ?>);"><?= dk_e(dk_t('BEFEHL.B_NEUSTART')) ?></button><?php } ?></td></tr>
<?php } ?>
<?php
/* Entscheidung 19 (B-Nachzug 01.10.2026): Container der Wachliste, die es
 * nicht gibt, stehen als eigene Zeile da (angehakt). Bis 1.3.11 fehlten sie
 * im Formular, und jedes Speichern der Wachliste warf sie still hinaus -
 * obwohl der Hinweis oben sagt, man solle "den Haken wegnehmen". Jetzt
 * bleibt ein Eintrag, bis sein Haken weggenommen wird. Ein Haken in der
 * Neustartliste bleibt mit (1.3.19), ein Knopf fehlt - es gibt nichts zu starten. */
foreach ($dk_fehlende as $dk_fn) { ?>
<tr><td><input data-role="none" type="checkbox" name="wache[]" value="<?= dk_e($dk_fn) ?>"
	<?= ($dk_wl !== null ? in_array($dk_fn, $dk_wl, true) : true) ? 'checked' : '' ?>></td>
	<td><span class="sm-mono"><?= dk_e($dk_fn) ?></span></td>
	<td colspan="7" class="sm-aus"><?= dk_e(dk_t('EINST.WACHE_NICHT_DA')) ?></td>
	<td><?php if (in_array($dk_fn, $dk_cfg['neustart_erlaubt'], true)) { ?><input data-role="none" type="hidden" name="neustart_erlaubt[]" value="<?= dk_e($dk_fn) ?>"><?php } ?>&ndash;</td></tr>
<?php } ?>
</table>
</div>
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="wache_alle" value="1" <?= dk_eingabe_an('wache', 'wache_alle', $dk_alle_ueberwacht) ? 'checked' : '' ?><?= dk_markierung('wache_alle') ?>>
	<?= dk_e(dk_t('EINST.L_WACHE_ALLE')) ?></label>
	<p class="sm-hilfe"><?= dk_t('EINST.H_WACHE') ?></p>
</div>
<div class="sm-warnung"><?= dk_t('BEFEHL.H_SPALTE') ?></div>
<div class="sm-knopfreihe">
	<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_wache" value="1"><?= dk_e(dk_t('EINST.B_WACHE')) ?></button>
</div>
</form>
<?php foreach ($dk_ns_formen as $dk_ns_i => $dk_ns_n) { ?>
<form action="index.php" method="post" id="dk_ns_<?= (int) $dk_ns_i ?>"><input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>"><input data-role="none" type="hidden" name="activetab" value="tab-settings"><input data-role="none" type="hidden" name="neustart_container" value="1"><input data-role="none" type="hidden" name="ns_name" value="<?= dk_e($dk_ns_n) ?>"></form>
<?php } ?>
<p class="sm-hilfe"><?= dk_t('EINST.CONTAINER_HINWEIS') ?></p>
<?php } else { ?>
<div class="sm-hinweis"><?= dk_t('EINST.KEINE_CONTAINER') ?></div>
<?php } ?>

<h2><?= dk_e(dk_t('EINST.KONFIG')) ?></h2>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<?php /* Das Feld "Name des Portainer-Containers" ist seit 1.3.9 fort (C1):
       * den eigenen Container erkennt das Plugin am Label, siehe oben. */ ?>
<div class="sm-feld">
	<label for="portainer_port"><?= dk_e(dk_t('EINST.L_PORT')) ?></label>
	<input data-role="none" type="text" id="portainer_port" name="portainer_port"
	       value="<?= dk_e(dk_eingabe('settings', 'portainer_port', $dk_cfg['portainer_port'])) ?>" size="8"<?= dk_markierung('portainer_port') ?>>
	<p class="sm-hilfe"><?= dk_t('EINST.H_PORT') ?></p>
</div>
<div class="sm-feld">
	<label for="portainer_https_port"><?= dk_e(dk_t('EINST.L_PORT_HTTPS')) ?></label>
	<input data-role="none" type="text" id="portainer_https_port" name="portainer_https_port"
	       value="<?= dk_e(dk_eingabe('settings', 'portainer_https_port', $dk_cfg['portainer_https_port'])) ?>" size="8"<?= dk_markierung('portainer_https_port') ?>>
	<p class="sm-hilfe"><?= dk_t('EINST.H_PORT_HTTPS') ?></p>
</div>
<div class="sm-feld">
	<label for="schleife_grenze"><?= dk_e(dk_t('EINST.L_SCHLEIFE')) ?></label>
	<input data-role="none" type="text" id="schleife_grenze" name="schleife_grenze"
	       value="<?= dk_e(dk_eingabe('settings', 'schleife_grenze', $dk_cfg['schleife_grenze'])) ?>" size="6"<?= dk_markierung('schleife_grenze') ?>>
	<p class="sm-hilfe"><?= dk_t('EINST.H_SCHLEIFE') ?></p>
</div>
<div class="sm-feld">
	<label for="platz_grenze_mb"><?= dk_e(dk_t('EINST.L_PLATZ')) ?></label>
	<input data-role="none" type="text" id="platz_grenze_mb" name="platz_grenze_mb"
	       value="<?= dk_e(dk_eingabe('settings', 'platz_grenze_mb', $dk_cfg['platz_grenze_mb'])) ?>" size="8"<?= dk_markierung('platz_grenze_mb') ?>>
	<p class="sm-hilfe"><?= dk_t('EINST.H_PLATZ') ?></p>
</div>
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="melden_aktiv" value="1" <?= dk_eingabe_an('settings', 'melden_aktiv', $dk_cfg['melden_aktiv']) ? 'checked' : '' ?>>
	<?= dk_e(dk_t('EINST.L_MELDEN')) ?></label>
	<p class="sm-hilfe"><?= dk_t('EINST.H_MELDEN') ?></p>
</div>
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="updates_aktiv" value="1" <?= dk_eingabe_an('settings', 'updates_aktiv', $dk_cfg['updates_aktiv']) ? 'checked' : '' ?>>
	<?= dk_e(dk_t('EINST.L_UPDATES')) ?></label>
	<p class="sm-hilfe"><?= dk_t('EINST.H_UPDATES') ?></p>
</div>
<?php /* Nr. 36 b (Stufe 2): Ansage ueber die gemeinsame Sprachausgabe, ab Werk aus. */ ?>
<h3><?= dk_e(dk_t('DURCHSAGE.H')) ?></h3>
<div class="sm-hinweis"><?= dk_e(dk_t('DURCHSAGE.TEXT_HILFE')) ?></div>
<div class="sm-feld">
	<label><?= dk_e(dk_t('DURCHSAGE.L_ANLAESSE')) ?></label>
<?php foreach (dk_ansage_anlaesse() as $dk_ab => $dk_akk) { ?>
	<label style="display:inline-flex;align-items:center;gap:8px;margin-right:14px;">
		<input data-role="none" type="checkbox" name="<?= dk_e($dk_akk) ?>" value="1" <?= dk_eingabe_an('settings', $dk_akk, $dk_cfg[$dk_akk]) ? 'checked' : '' ?>>
		<?= dk_e(dk_t('DURCHSAGE.A_' . strtoupper($dk_ab))) ?>
	</label>
<?php } ?>
	<p class="sm-hilfe"><?= dk_e(dk_t('DURCHSAGE.H_ANLAESSE')) ?></p>
</div>
<?= ansage_formular_html(dk_tts($dk_cfg), array(
    'w' => function ($n, $g) { return dk_eingabe('settings', $n, $g); },
    'm' => function ($n) { return dk_markierung(dk_ziele_x2_name($n)); },     // 1.3.20: Tabelle name[N] -> name.N
    'c' => function ($n, $g) { return dk_eingabe_an('settings', $n, $g); },
    'modi' => dk_ansage_modi(),
    /* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): Tabelle der weiteren Ausgabeziele; nach einer Beanstandung traegt sie das Eingetippte. */
    'ziele' => dk_mit_zielen(),
    'ziele_post' => dk_eingaben_aktiv() === 'settings' ? dk_ziele_x2_post(dk_eingaben_setzen()['werte']) : null), dk_ansage_k()); ?>
<?= dk_meld_form_html($dk_cfg) ?>
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="token_neu" value="1"<?= dk_markierung('token_neu') ?>> <?= dk_e(dk_t('EINST.L_TOKENNEU')) ?></label>
	<p class="sm-hilfe"><?= dk_t('EINST.H_TOKENNEU') ?></p>
</div>
<?php /* N8 (1.3.19): EINE Legende oben im Reiter (Regeln/04 :278) - die beiden unteren sind entfallen. */ ?>
<div class="sm-knopfreihe">
	<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern" value="1"><?= dk_e(dk_t('ALLGEMEIN.SPEICHERN')) ?></button>
</div>
</form>

<h2><?= dk_e(dk_t('EINST.ROTATION')) ?></h2>
<?php /* Der einzige Punkt in diesem Plugin, der einen LoxBerry unbootbar
       * machen kann: der json-file-Treiber von Docker hat als Vorgabe
       * max-size = -1, also unbegrenzt. Ein einziger gespraechiger Container
       * in einer Reconnect-Schleife schreibt die Speicherkarte voll. */ ?>
<?php if ($dk_rot['gesetzt'] === 1) { ?>
<div class="sm-hinweis"><?= sprintf(dk_t('EINST.ROTATION_JA'), dk_e($dk_rot['max']),
	dk_e($dk_rot['anzahl'] !== '' ? $dk_rot['anzahl'] : '1')) ?></div>
<?php } elseif ($dk_rot['gesetzt'] === 0) { ?>
<div class="sm-warnung"><?= dk_t('EINST.ROTATION_NEIN') ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= dk_t('EINST.ROTATION_UNKLAR') ?></div>
<?php } ?>

<h2><?= dk_t('EINST.H_SICHERUNG') ?></h2>
<div class="sm-hinweis"><?= dk_t('EINST.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= dk_t('EINST.SICH_WARNUNG') ?></div>
<?php $dk_rueck = dk_rueckspiel_maengel(); /* X-3 */ ?>
<?php if ($dk_rueck) { ?>
<div class="sm-warnung"><?= sprintf(dk_t('EINST.SICH_WARN_RUECK'), dk_e(implode(', ', $dk_rueck))) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="dk_sichern" value="1"><?= dk_t('EINST.K_SICHERN') ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
    <input data-role="none" type="file" name="dk_sicherung" accept=".json">
    <?= sicherung_haken_zeile(dk_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dk_zurueck" value="1"><?= dk_t('EINST.K_ZURUECK') ?></button>
  </form>
</div>
</div>

<!-- ======================= Schaubild ======================= -->
<div class="sm-seite<?= $dk_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" id="tab-schaubild">
<h2><?= dk_e(dk_t('SCHAUBILD.REITER')) ?></h2>
<?= schaubild_reiter_html($dk_sb, dk_schaubild_felder()) ?>
</div>

<!-- ======================= MQTT ======================= -->
<div class="sm-seite<?= $dk_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" id="tab-mqtt">
<h2><?= dk_e(dk_t('MQTT.TITEL')) ?></h2>
<p class="sm-hilfe"><?= dk_t('MQTT.EINLEITUNG') ?></p>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i><?= dk_e(dk_t('LEGENDE.AKTION_SPEICHERN')) ?></span>
</div>

<?php if (!$dk_mqttlage['gefunden']) { ?>
<div class="sm-warnung"><?= dk_t('MQTT.KEIN_GATEWAY') ?></div>
<?php } elseif (!$dk_mqttlage['autostart']) { ?>
<?php /* Gefragt wird 'Gatewayautostart'. 'Brokerhost' ist immer gesetzt und
	   * beantwortet die Frage nicht - eine Pruefung darauf waere immer gruen. */ ?>
<div class="sm-warnung"><?= dk_t('MQTT.KEIN_AUTOSTART') ?></div>
<?php } elseif (!$dk_mqttlage['udpport']) { ?>
<div class="sm-warnung"><?= dk_t('MQTT.KEIN_UDPPORT') ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= sprintf(dk_t('MQTT.GATEWAY_OK'), (int) $dk_mqttlage['udpport']) ?></div>
<?php } ?>
<?php if (empty($dk_cfg['mqtt_aktiv'])) { /* E-E3 (1.3.19): grau, kein Fehler - ausgeschaltet ist eine Entscheidung */ ?>
<div class="sm-grau"><?= dk_t('MQTT.AUS_HINWEIS') ?></div>
<?php } ?>

<!-- DREI AUSGAENGE, nicht einer. Bis 1.3.3 ging der Pflichtsatz fuer
     Gateway V1 unbedingt hinaus - auch an jede Anlage mit Fassung 2, wo
     nichts einzutragen ist und der LoxBerry-Kern das Eingabefeld abschaltet.
     Ist die Fassung nicht lesbar, stehen BEIDE Faelle da: einen von beiden zu
     behaupten waere fuer die Haelfte der Anlagen falsch.
     Seit 1.3.19 (Entwurf 2.5): unter Fassung 2 die V2-Hakenliste aus dk_v2_haken() - Noncached status/ok und (seit 1.3.20) status/befehle. -->
<div class="sm-step"><b><?= dk_e(dk_t('MQTT.S1')) ?></b><br>
<?= sprintf(dk_t('MQTT.S1_EINLEITUNG'), dk_e($dk_cfg['mqtt_praefix'])) ?>
<?php $dk_gwf = (int) $dk_mqttlage['fassung']; ?>
<?php $dk_haken = dk_v2_haken($dk_cfg); ?>
<?php if ($dk_gwf === 1 || $dk_gwf === 0) { ?>
<div class="sm-warnung"><?= dk_t('MQTT.S1_V1') ?></div>
<?php } ?>
<?php if ($dk_gwf >= 2 || $dk_gwf === 0) { ?>
<div class="sm-hinweis"><?= dk_t('MQTT.S1_V2') ?><br>
<?= sprintf(dk_t('MQTT.V2_HAKENLISTE'), count($dk_haken)) ?>
<ul class="sm-schritte">
<?php foreach ($dk_haken as $dk_hk) { ?>
<li><span class="sm-mono"><?= dk_e($dk_hk['thema']) ?></span><?= $dk_hk['v2'] === 'N' ? ' &mdash; ' . dk_e(dk_t('MQTT.NONCACHED')) : '' ?><?= $dk_hk['quelle'] === 'bruecke' ? ' &mdash; ' . dk_e(dk_t('MQTT.NUR_BEFEHLE')) : '' ?></li>
<?php } ?>
</ul>
<?= dk_t('MQTT.V2_RECONNECT') ?></div>
<?php } ?>
<?php if ($dk_gwf === 0) { ?>
<div class="sm-hilfe"><?= dk_t('MQTT.S1_UNBEKANNT') ?></div>
<?php } ?>
</div>

<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="mqtt_aktiv" value="1" <?= dk_eingabe_an('mqtt', 'mqtt_aktiv', $dk_cfg['mqtt_aktiv']) ? 'checked' : '' ?>>
	<?= dk_e(dk_t('MQTT.L_AKTIV')) ?></label>
	<p class="sm-hilfe"><?= dk_t('MQTT.H_AKTIV') ?></p>
</div>
<div class="sm-feld">
	<label for="mqtt_praefix"><?= dk_e(dk_t('MQTT.L_PRAEFIX')) ?></label>
	<input data-role="none" type="text" id="mqtt_praefix" name="mqtt_praefix"
	       value="<?= dk_e(dk_eingabe('mqtt', 'mqtt_praefix', $dk_cfg['mqtt_praefix'])) ?>" size="24"<?= dk_markierung('mqtt_praefix') ?>>
	<p class="sm-hilfe"><?= dk_t('MQTT.H_PRAEFIX') ?></p>
</div>
<?php /* V3 (1.3.19, E-E5): Befehle aus Loxone - zwei Haken, beide ab Werk aus. Gespeichert mit diesem Formular; danach
       * wird die Befehlsbruecke sofort geschaltet (dk_bruecke_schalten()). */ ?>
<h3><?= dk_e(dk_t('BEFEHL.H_REITER')) ?></h3>
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="befehle_mqtt_ein" value="1" <?= dk_eingabe_an('mqtt', 'befehle_mqtt_ein', $dk_cfg['befehle_mqtt_ein']) ? 'checked' : '' ?>>
	<?= dk_e(dk_t('BEFEHL.L_ANNEHMEN')) ?></label>
	<p class="sm-hilfe"><?= dk_t('BEFEHL.H_ANNEHMEN') ?></p>
	<?php if (!empty($dk_cfg['befehle_mqtt_ein']) && empty($dk_cfg['mqtt_aktiv'])) { /* Geraetetest 25.10.: Bruecke steht ohne MQTT */ ?>
	<div class="sm-warnung"><?= dk_t('BEFEHL.MQTT_AUS') ?></div>
	<?php } ?>
</div>
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="befehle_mqtt_steuern" value="1" <?= dk_eingabe_an('mqtt', 'befehle_mqtt_steuern', $dk_cfg['befehle_mqtt_steuern']) ? 'checked' : '' ?>>
	<?= dk_e(dk_t('BEFEHL.L_STEUERN')) ?></label>
	<p class="sm-hilfe"><?= dk_t('BEFEHL.H_STEUERN') ?></p>
</div>
<div class="sm-knopfreihe">
	<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_mqtt" value="1"><?= dk_e(dk_t('ALLGEMEIN.SPEICHERN')) ?></button>
</div>
</form>

<h2><?= dk_e(dk_t('MQTT.THEMEN')) ?></h2>
<p class="sm-hilfe"><?= dk_t('MQTT.THEMEN_TEXT') ?></p>
<?php /* Die Liste wird aus DEMSELBEN Aufruf erzeugt, den der Minutentakt zum
	   * Senden benutzt (dk_mqtt_themen). Eine Anleitung, die Themen nennt, die
	   * der Sendecode nie veroeffentlicht, schickt den Anwender in Loxone auf
	   * die Suche nach einem Wert, den es nicht gibt - deshalb keine zweite,
	   * von Hand gefuehrte Liste. Seit 1.3.19 mit dem Gateway-Namen (dk_gateway_name()). */ ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= dk_e(dk_t('MQTT.T_THEMA')) ?></th><th><?= dk_e(dk_t('MQTT.T_GATEWAY')) ?></th><th><?= dk_e(dk_t('MQTT.T_WERT')) ?></th><th><?= dk_e(dk_t('MQTT.T_RETAIN')) ?></th></tr>
<?php /* Die Spalte kommt aus derselben Tabelle, nach der der Sender je Thema
       * 'retain' oder 'publish' waehlt (M8) - keine zweite Liste. */ ?>
<?php foreach (dk_mqtt_themen() as $dk_th => $dk_wt) { ?>
<tr><td><span class="sm-mono"><?= dk_e($dk_cfg['mqtt_praefix'] . '/' . $dk_th) ?></span></td>
	<td><span class="sm-mono"><?= dk_e(dk_gateway_name($dk_cfg['mqtt_praefix'], $dk_th)) ?></span></td>
	<td><?= dk_e($dk_wt) ?></td>
	<td><?= dk_e(dk_mqtt_retain_eintrag($dk_th) === 1 ? dk_t('ALLGEMEIN.JA') : dk_t('ALLGEMEIN.NEIN')) ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= dk_t('MQTT.FEHLWERT') ?></p>
<div class="sm-warnung"><?= dk_t('MQTT.ABO') ?></div>
</div>

<!-- ======================= Einbindung in Loxone ======================= -->
<div class="sm-seite<?= $dk_tab === 'tab-loxone' ? ' sm-active' : '' ?>" id="tab-loxone">
<h2><?= dk_e(dk_t('LOX.TITEL')) ?></h2>
<p class="sm-hilfe"><?= dk_t('LOX.EINLEITUNG') ?></p>
<?php /* Gruppe 21 (1.3.19, Entscheidung 2, Entwurf 2.5/2.7/3.1/3.2/9): Werte ueber das MQTT-Gateway in Virtuelle
       * Eingaenge (Namenstabelle mit Kopierknopf, Berechtigung), Befehle ueber die Befehlsbruecke, die Bausteinliste
       * des Musterprojekts (43 Zeilen, wortgleich Liste 3b731ab8 = Entwurf Abschnitt 9 + Kaskade #8/#43) - und zugeklappt der alte HTTP-Weg fuer
       * bestehende Anlagen hinter dem Haken endpunkt_ein. EINE Legende oben im Reiter (N8, Regeln/04 :278). */
$dk_prae = $dk_cfg['mqtt_praefix'];
$dk_namen = dk_mqtt_namenstabelle($dk_cfg);
$dk_ep_an = dk_endpunkt_an($dk_cfg);
?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i><?= dk_e(dk_t('LEGENDE.TECHNIK')) ?></span>
<span><i class="sm-punkt sm-b-aktion"></i><?= dk_e(dk_t('LEGENDE.AKTION_SPEICHERN')) ?></span>
</div>
<?php if (empty($dk_cfg['mqtt_aktiv'])) { ?>
<div class="sm-warnung"><?= dk_t('LOX.MQTT_AUS') ?></div>
<?php } ?>

<div class="sm-step"><b><?= dk_e(dk_t('LOX.N_TITEL')) ?></b><br>
<?= sprintf(dk_t('LOX.N_TEXT'), dk_e($dk_prae)) ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= dk_e(dk_t('LOX.N_NAME')) ?></th><th><?= dk_e(dk_t('MQTT.T_THEMA')) ?></th><th><?= dk_e(dk_t('LOX.N_BAUFORM')) ?></th><th><?= dk_e(dk_t('LOX.N_WERTE')) ?></th><th><?= dk_e(dk_t('LOX.N_FEHLWERT')) ?></th><th><?= dk_e(dk_t('MQTT.T_RETAIN')) ?></th><th><?= dk_e(dk_t('LOX.N_V2')) ?></th><th><?= dk_e(dk_t('LOX.N_MUSTER')) ?></th><th><?= dk_e(dk_t('LOX.N_BEDEUTUNG')) ?></th></tr>
<?php foreach ($dk_namen as $dk_x) { ?>
<tr><td><span class="sm-mono"><?= dk_e($dk_x['name']) ?></span> <button data-role="none" class="sm-btn sm-b-technik sm-kopie sm-btn-zeile" type="button" data-name="<?= dk_e($dk_x['name']) ?>"><?= dk_e(dk_t('LOX.K_KOPIEREN')) ?></button></td>
	<td><span class="sm-mono"><?= dk_e($dk_x['thema']) ?></span></td>
	<td><?= dk_e(dk_t($dk_x['text'] ? 'LOX.N_TEXTEINGANG' : 'LOX.N_EINGANG')) ?></td>
	<td><?= dk_e($dk_x['werte']) ?></td>
	<td><?= $dk_x['fw'] === null ? '&ndash;' : '<span class="sm-mono">' . dk_e($dk_x['fw']) . '</span>' ?></td>
	<td><?= dk_e($dk_x['retain'] ? dk_t('ALLGEMEIN.JA') : dk_t('ALLGEMEIN.NEIN')) ?></td>
	<td><?= dk_e(dk_t($dk_x['v2'] === 'N' ? 'LOX.V2_N' : ($dk_x['v2'] === 'H' ? 'LOX.V2_H' : 'LOX.V2_NEIN'))) ?></td>
	<td><?= $dk_x['nr'] > 0 ? '#' . (int) $dk_x['nr'] : '&ndash;' ?></td>
	<td><?= dk_e($dk_x['container'] !== null ? sprintf(dk_t('MQTT.' . $dk_x['th']), $dk_x['container']) : dk_t('MQTT.' . $dk_x['th'])) ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= dk_t('LOX.N_BERECHTIGUNG') ?></p>
<p class="sm-hilfe"><?= dk_t('LOX.N_FEHLWERT_ERKL') ?></p>
</div>

<?php
/* Schritt 2 - Befehle aus Loxone (V3). Die Befehlstabelle kommt aus bb_liste() (EINE Quelle, Stammfassung); je
 * Container der Neustartliste eine Kopierzeile fuer den gemeinsamen Ausgang "LoxBerry MQTT-Gateway". */
list($dk_bl, $dk_bl_fehler) = dk_bruecke_liste();
?>
<div class="sm-step"><b><?= dk_e(dk_t('BEFEHL.T_EINBINDUNG')) ?></b><br>
<?= sprintf(dk_t('BEFEHL.TEXT'), (int) ($dk_mqttlage['udpport'] ? $dk_mqttlage['udpport'] : 11884)) ?>
<?php if ($dk_bl === null) { ?>
<div class="sm-warnung"><?= dk_e(sprintf(dk_t('BEFEHL.NICHT_LADBAR'), $dk_bl_fehler)) ?></div>
<?php } else { ?>
<div class="<?= (!empty($dk_cfg['mqtt_aktiv']) && !empty($dk_cfg['befehle_mqtt_ein']) && !empty($dk_cfg['befehle_mqtt_steuern'])) ? 'sm-hinweis' : 'sm-grau' ?>"><?= dk_t((!empty($dk_cfg['mqtt_aktiv']) && !empty($dk_cfg['befehle_mqtt_ein']) && !empty($dk_cfg['befehle_mqtt_steuern'])) ? 'BEFEHL.HAKEN_AN' : 'BEFEHL.HAKEN_AUS') ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= dk_e(dk_t('BEFEHL.SP_TITEL')) ?></th><th><?= dk_e(dk_t('MQTT.T_THEMA')) ?></th><th><?= dk_e(dk_t('BEFEHL.SP_WERT')) ?></th><th><?= dk_e(dk_t('BEFEHL.SP_SPERRE')) ?></th><th><?= dk_e(dk_t('BEFEHL.SP_QUITTUNG')) ?></th></tr>
<?php foreach ($dk_bl['befehle'] as $dk_bf) { ?>
<tr><td><?= dk_e($dk_bf['titel']) ?></td>
	<td><span class="sm-mono"><?= dk_e($dk_bf['thema']) ?></span></td>
	<td><?= dk_e(sprintf(dk_t('BEFEHL.WERT_TEXT'), (int) $dk_bf['max_byte'])) ?></td>
	<td><?= dk_e(sprintf(dk_t('BEFEHL.SPERRE'), (int) $dk_bf['sperre_s'])) ?></td>
	<td><?= dk_e(dk_t('BEFEHL.QUITTUNG_AUSGEFUEHRT')) ?></td></tr>
<?php } ?>
</table>
</div>
<?php if ($dk_cfg['neustart_erlaubt']) { ?>
<p class="sm-hilfe"><?= dk_t('BEFEHL.KOPIER_H') ?></p>
<ul class="sm-schritte">
<?php foreach ($dk_cfg['neustart_erlaubt'] as $dk_nn) { $dk_bz = 'publish ' . $dk_prae . '/befehl/neustart ' . $dk_nn; ?>
<li><span class="sm-mono"><?= dk_e($dk_bz) ?></span> <button data-role="none" class="sm-btn sm-b-technik sm-kopie sm-btn-zeile" type="button" data-name="<?= dk_e($dk_bz) ?>"><?= dk_e(dk_t('LOX.K_KOPIEREN')) ?></button></li>
<?php } ?>
</ul>
<?php } else { ?>
<p class="sm-hilfe"><?= dk_t('BEFEHL.KEINE_LISTE') ?></p>
<?php } ?>
<p class="sm-hilfe"><?= sprintf(dk_t('BEFEHL.QUITTUNG_H'), dk_e(dk_gateway_name($dk_prae, 'befehl/neustart/quittung')), dk_e($dk_prae . '/status/befehle')) ?></p>
<?php } ?>
</div>

<div class="sm-step"><b><?= dk_e(dk_t('LOX.S4')) ?></b><br>
<?= dk_t('LOX.S4_TEXT') ?>
<?php
/* Welle Bild 13 (1.3.16) und Gruppe 21 (1.3.19): die Seite "Docker NG" aus dem LoxBerry-Plugins Musterprojekt
 * (Musterprojekt/baustein_listen.txt, Abschnitt "Docker NG"; seit 1.3.19 43 Zeilen, wortgleich Liste 3b731ab8 und Entwurf
 * entwurf_gruppe21_dk.txt Abschnitt 9, mit dem Nachzug der Hauptsitzung 43 Zeilen: Kaskade #8/#43). Die Eingaenge sind Virtuelle Eingaenge mit dem Namen, den das MQTT-Gateway
 * vergibt (dk_gateway_name() aus Praefix und Thema - ein anderes Praefix aendert die Namen in der Liste mit); BT_VI/
 * BT_VIV und der Rueckfall $dk_bs_vi_z sind entfallen (Sammelstelle #34). Beispielcontainer der Zeilen 30-34, 37, 39
 * und 40: portainer - fuehrt die Wachliste portainer nicht, der erste Container der Wachliste.
 * Texte aus [LOX]; Zellen und Schritte maskiert (erst vsprintf, dann dk_e), Hinweise roh. %1$s = Beispielcontainer,
 * %2$s = Praefix. Zeile: array(Nr, Typ, Name, Parameter, Eingaenge). */
$dk_bs_c = 'portainer';
$dk_bs_w = is_array($dk_cfg['wachliste']) ? array_values($dk_cfg['wachliste']) : array();
if ($dk_bs_w && !in_array('portainer', $dk_bs_w, true)) { $dk_bs_c = (string) $dk_bs_w[0]; }
$dk_bs_args = array($dk_bs_c, $dk_prae);
$dk_bs_t = function ($s, $a = array()) {
    $t = (string) dk_t('LOX.' . $s);
    return dk_e($a ? vsprintf($t, $a) : $t);
};
$dk_bs_k = function ($s) use ($dk_bs_t, $dk_bs_args) { return $dk_bs_t($s, $dk_bs_args); };
$dk_bs_strich = '&mdash;';
$dk_bs_ein = function ($nr) use ($dk_bs_t) { return $dk_bs_t('E_EIN', array($nr)); };
$dk_bs_aus = function ($pin, $nr) use ($dk_bs_t) { return $dk_bs_t('E_AUSGANG', array($pin, $nr)); };
/* Eingang ueber das MQTT-Gateway: Typ BT_VIM, Name = Gateway-Name des Themas. */
$dk_bs_vim = function ($nr, $thema, $param) use ($dk_bs_t, $dk_bs_k, $dk_prae, $dk_bs_strich) {
    return array($nr, $dk_bs_t('BT_VIM'), dk_e(dk_gateway_name($dk_prae, $thema)), $dk_bs_k($param), $dk_bs_strich);
};
/* Uebriger Baustein: Typ-Schluessel, Name Z<nn>_NAME, Parameter Z<nn>_PARAM. */
$dk_bs_zl = function ($nr, $typ, $s, $param, $verb) use ($dk_bs_t, $dk_bs_k, $dk_bs_strich) {
    return array($nr, $dk_bs_t($typ), $dk_bs_k($s . '_NAME'), $param === '' ? $dk_bs_strich : $dk_bs_k($param),
                 $verb);
};
$dk_bs_cc = 'container/' . dk_container_abschnitt($dk_bs_c) . '/';
$dk_bs_zeilen = array(
    $dk_bs_vim(1, 'status/ausfall', 'Z01_PARAM'),
    $dk_bs_zl(2, 'BT_SCHWELL', 'Z02', 'Z02_PARAM', 'V = #1'),
    $dk_bs_vim(3, 'status/fehlt', 'Z03_PARAM'),
    $dk_bs_zl(4, 'BT_SCHWELL', 'Z04', 'Z04_PARAM', 'V = #3'),
    $dk_bs_zl(5, 'BT_ODER', 'Z05', '', 'I1 = #2, I2 = #4'),
    $dk_bs_vim(6, 'status/zaehler', 'Z06_PARAM'),
    $dk_bs_zl(7, 'BT_VALID', 'Z07', 'Z07_PARAM', 'V = #6, En = #11'),
    $dk_bs_zl(8, 'BT_ODER', 'Z08', '', 'I1 = #5, I2 = #43'),
    $dk_bs_zl(9, 'BT_EVZ', 'Z09', 'Z09_PARAM', $dk_bs_ein(8)),
    $dk_bs_zl(10, 'BT_BENACHR', 'Z10', 'Z10_PARAM', $dk_bs_ein(9)),
    $dk_bs_zl(11, 'BT_KONSTANTE', 'Z11', 'Z11_PARAM', $dk_bs_strich),
    $dk_bs_vim(12, 'status/gesamt', 'Z12_PARAM'),
    $dk_bs_vim(13, 'status/laeuft', 'Z13_PARAM'),
    $dk_bs_vim(14, 'status/gestoppt', 'Z14_PARAM'),
    $dk_bs_vim(15, 'status/pausiert', 'Z15_PARAM'),
    $dk_bs_vim(16, 'status/ungesund', 'Z16_PARAM'),
    $dk_bs_vim(17, 'status/schleife', 'Z17_PARAM'),
    $dk_bs_vim(18, 'status/portainer', 'Z18_PARAM'),
    $dk_bs_vim(19, 'platte/frei_mb', 'Z19_PARAM'),
    $dk_bs_vim(20, 'status/ok', 'Z20_PARAM'),
    $dk_bs_zl(21, 'BT_SCHWELL', 'Z21', 'Z21_PARAM', 'V = #16'),
    $dk_bs_zl(22, 'BT_SCHWELL', 'Z22', 'Z22_PARAM', 'V = #17'),
    $dk_bs_zl(23, 'BT_ODER', 'Z23', '', 'I1 = #21, I2 = #22'),
    $dk_bs_zl(24, 'BT_EVZ', 'Z24', 'Z24_PARAM', $dk_bs_ein(23)),
    $dk_bs_zl(25, 'BT_BENACHR', 'Z25', 'Z25_PARAM', $dk_bs_ein(24)),
    $dk_bs_zl(26, 'BT_FORMEL', 'Z26', 'Z26_PARAM', 'I1 = #19'),
    $dk_bs_zl(27, 'BT_SCHWELL', 'Z27', 'Z27_PARAM', 'V = #26'),
    $dk_bs_zl(28, 'BT_EVZ', 'Z28', 'Z28_PARAM', $dk_bs_ein(27)),
    $dk_bs_zl(29, 'BT_BENACHR', 'Z29', 'Z29_PARAM', $dk_bs_ein(28)),
    $dk_bs_vim(30, $dk_bs_cc . 'laeuft', 'Z30_PARAM'),
    $dk_bs_vim(31, $dk_bs_cc . 'gesund', 'Z31_PARAM'),
    $dk_bs_zl(32, 'BT_SCHWELL', 'Z32', 'Z32_PARAM', 'V = #39'),
    $dk_bs_zl(33, 'BT_EVZ', 'Z33', 'Z33_PARAM', $dk_bs_ein(32)),
    $dk_bs_zl(34, 'BT_BENACHR', 'Z34', 'Z34_PARAM', $dk_bs_ein(33)),
    $dk_bs_zl(35, 'BT_STATUS', 'Z35', 'Z35_PARAM', 'V1 = #13, V2 = #12, V3 = #14, V4 = #15, V5 = #1, V6 = #3, V7 = #16, V8 = #17'),
    $dk_bs_zl(36, 'BT_STATUS', 'Z36', 'Z36_PARAM', 'V1 = #19, V2 = #20, V3 = #6, V4 = ' . $dk_bs_aus('E', 7) . ', V5 = #18'),
    $dk_bs_zl(37, 'BT_STATUS', 'Z37', 'Z37_PARAM', 'V1 = #30, V2 = #31, V3 = #20, V4 = #40'),
    $dk_bs_zl(38, 'BT_NICHT', 'Z38', '', 'I = #20'),
    $dk_bs_zl(39, 'BT_FORMEL', 'Z39', 'Z39_PARAM', 'I1 = #30, I2 = #20'),
    $dk_bs_vim(40, $dk_bs_cc . 'oom', 'Z40_PARAM'),
    $dk_bs_zl(41, 'BT_TASTE', 'Z41', 'Z41_PARAM', $dk_bs_strich),
    $dk_bs_zl(42, 'BT_VQ', 'Z42', 'Z42_PARAM', $dk_bs_ein(41)),
    /* Nachzug der Hauptsitzung (Liste 3b731ab8, Regeln/09: ein ODER hat genau zwei Eingaenge, Config loescht einen
     * dritten still): statt #8 I3 = #38 die Kaskade wie APC - #43 buendelt #7 (error) und #38 fuer #8 I2. */
    $dk_bs_zl(43, 'BT_ODER', 'Z43', 'Z43_PARAM', 'I1 = ' . $dk_bs_aus('error', 7) . ', I2 = #38'),
);
$dk_bs_schritte = array(
    array('SCHRITT1', array(dk_t('REITER.EINSTELLUNGEN'), dk_t('EINST.B_WACHE'), dk_t('REITER.MQTT'), dk_t('MQTT.L_AKTIV'))),
    array('SCHRITT2', array($dk_prae)),
    array('SCHRITT3', array(dk_gateway_name($dk_prae, 'status/laeuft'), dk_gateway_name($dk_prae, 'platte/frei_mb'))),
    array('SCHRITT4', array(vsprintf(dk_t('LOX.Z34_NAME'), $dk_bs_args))),
    array('SCHRITT5', array(dk_t('LOX.B_EIN'), dk_t('LOX.B_PARAM'))),
    array('SCHRITT6', array()),
);
$dk_bs_hinweise = array('S4_ZU7', 'S4_ZU11', 'H_ZU38', 'S4_ZU3', 'S4_ZU4', 'H_ZU26', 'S4_EINZELN', 'H_OK', 'H_ZU42', 'H_DOPPELT', 'H_GRENZEN');
?>
<h4 class="sm-h4"><?= dk_e(dk_t('LOX.ABSCHNITT_H')) ?></h4>
<div class="sm-hinweis"><b><?= dk_e(dk_t('LOX.SCHRITTE_TITEL')) ?></b>
<ol class="sm-schritte">
<?php foreach ($dk_bs_schritte as $dk_bs_x) { ?>
<li><?= $dk_bs_t($dk_bs_x[0], $dk_bs_x[1]) ?></li>
<?php } ?>
</ol></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?= dk_e(dk_t('LOX.B_TYP')) ?></th><th><?= dk_e(dk_t('LOX.B_NAME')) ?></th><th><?= dk_e(dk_t('LOX.B_PARAM')) ?></th><th><?= dk_e(dk_t('LOX.B_EIN')) ?></th></tr>
<?php foreach ($dk_bs_zeilen as $dk_bs_z) { ?>
<tr><td><?= (int) $dk_bs_z[0] ?></td><td><?= $dk_bs_z[1] ?></td><td><?= $dk_bs_z[2] ?></td><td><?= $dk_bs_z[3] ?></td><td><?= $dk_bs_z[4] ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-warnung"><b><?= dk_e(dk_t('LOX.HINWEISE_TITEL')) ?></b>
<ul class="sm-schritte">
<?php foreach ($dk_bs_hinweise as $dk_bs_x) { ?>
<li><?= dk_t('LOX.' . $dk_bs_x) ?></li>
<?php } ?>
</ul></div>
<figure class="sm-bild">
<img src="einbindung_loxone.png" alt="<?= dk_e(dk_t('LOX.BILD_ALT')) ?>" loading="lazy">
<figcaption><?= dk_e(dk_t('LOX.BILD_UNTERSCHRIFT')) ?></figcaption>
</figure>
<p class="sm-hilfe"><?= dk_t('LOX.MUSTERPROJEKT') ?></p>
</div>

<div class="sm-step"><b><?= dk_e(dk_t('LOX.S5')) ?></b><br>
<?= dk_t('LOX.S5_TEXT') ?></div>

<div class="sm-step"><b><?= dk_e(dk_t('LOX.S6')) ?></b><br>
<?= dk_t('LOX.S6_TEXT') ?></div>

<?php /* Der alte Weg (Entscheidung 2, Entwurf 2.7/3.2): zugeklappt, hinter dem Haken endpunkt_ein. Adresse,
       * Feldtabelle und Importdatei nur, wenn der Haken an ist - sonst antwortet der Endpunkt 403. */ ?>
<details class="sm-alt"<?= ($dk_ep_an || dk_eingaben_aktiv() === 'endpunkt') ? ' open' : '' ?>>
<summary><?= dk_e(dk_t('LOX.ALT_TITEL')) ?></summary>
<p class="sm-hilfe"><?= dk_t('LOX.ALT_TEXT') ?></p>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone">
<div class="sm-feld">
	<label><input data-role="none" type="checkbox" name="endpunkt_ein" value="1" <?= dk_eingabe_an('endpunkt', 'endpunkt_ein', $dk_ep_an) ? 'checked' : '' ?>>
	<?= dk_e(dk_t('LOX.L_ENDPUNKT')) ?></label>
	<p class="sm-hilfe"><?= dk_t('LOX.H_ENDPUNKT') ?></p>
</div>
<div class="sm-knopfreihe">
	<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_endpunkt" value="1"><?= dk_e(dk_t('ALLGEMEIN.SPEICHERN')) ?></button>
</div>
</form>
<?php if (!$dk_ep_an) { ?>
<div class="sm-grau"><?= dk_t('LOX.ALT_AUS') ?></div>
<?php } else { ?>
<div class="sm-step"><b><?= dk_e(dk_t('LOX.S1')) ?></b><br>
<?= dk_t('LOX.S1_TEXT') ?><br>
<span class="sm-mono"><?= dk_e($dk_schema) ?>://<?= dk_e($dk_hostport) ?><?= dk_e($dk_basis) ?>&amp;aktion=status</span>
<p class="sm-hilfe"><?= dk_t('LOX.S1_HINWEIS') ?><br>
<?php /* Diese Beispielzeile wird aus DEMSELBEN Bauplan erzeugt wie die echte
	   * Antwort (dk_beispielzeile in dk_lib.php). */ ?>
<span class="sm-mono"><?= dk_e(dk_beispielzeile()) ?></span></p>
</div>

<div class="sm-step"><b><?= dk_e(dk_t('LOX.S2')) ?></b><br>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= dk_e(dk_t('LOX.T_TITEL')) ?></th><th><?= dk_e(dk_t('LOX.T_ERKENNUNG')) ?></th><th><?= dk_e(dk_t('LOX.T_BEDEUTUNG')) ?></th></tr>
<?php /* Die Zeilen kommen aus derselben Liste, aus der auch die Importdatei
	   * gebaut wird - so koennen Anleitung und Vorlage nicht auseinanderlaufen. */ ?>
<?php foreach (dk_lox_felder() as $dk_f) { ?>
<tr><td>DOCKERNG_<?= dk_e($dk_f[0]) ?></td>
	<td><span class="sm-mono"><?= dk_e($dk_f[0]) ?>=\v</span></td>
	<td><?= dk_e($dk_f[1]) ?></td></tr>
<?php } ?>
<?php foreach ($dk_z['liste'] as $dk_c) { $dk_s = preg_replace('/[^A-Za-z0-9_]/', '_', $dk_c['name']); ?>
<tr><td>DOCKERNG_C_<?= dk_e($dk_s) ?></td>
	<td><span class="sm-mono">C_<?= dk_e($dk_s) ?>=\v</span></td>
	<td><?= dk_e(sprintf(dk_t('LOX.F_CONTAINER'), $dk_c['name'])) ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= dk_t('LOX.S2_HINWEIS') ?></p>
<p class="sm-hilfe"><?= dk_t('LOX.S2_AUSFALL') ?></p>
</div>

<div class="sm-step"><b><?= dk_e(dk_t('LOX.S3')) ?></b><br>
<?= dk_t('LOX.S3_TEXT') ?>
<div class="sm-knopfreihe" style="margin-top:10px;">
	<form action="index.php" method="post">
	<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-loxone">
		<input data-role="none" type="hidden" name="download" value="xml_in">
		<button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= dk_e(dk_t('LOX.B_XML')) ?></button>
	</form>
</div>
<p class="sm-hilfe"><?= dk_t('LOX.S3_WARNUNG') ?></p>
</div>
<?php } ?>
</details>
</div>

<!-- ======================= Test ======================= -->
<div class="sm-seite<?= $dk_tab === 'tab-test' ? ' sm-active' : '' ?>" id="tab-test">
<h2><?= dk_e(dk_t('TEST.TITEL')) ?></h2>
<p class="sm-hilfe"><?= dk_t('TEST.EINLEITUNG') ?></p>

<?php
/* Die Tabelle wird mitgeschnitten (O5): der Gesamtbefund am Ende zaehlt die
 * Kreuze darueber und folgt der schlechtesten Zeile. Bis 1.3.9 stand
 * "Laeuft der Minutentakt? noch nie gelaufen" ueber einem "In Ordnung". */
ob_start();
?>
<table class="sm-tbl">
<tr><th><?= dk_e(dk_t('TEST.T_FRAGE')) ?></th><th><?= dk_e(dk_t('TEST.T_ANTWORT')) ?></th></tr>
<?php /* 1.3.33: Lade-Beanstandungen (Regeln/05, Sicherungsmodul 1.3.0) - rot, solange ein gespeicherter Wert beim Laden
   nicht so gilt, wie er gespeichert ist. */
$dk_lb = dk_sicherung_beschreibung();
$dk_la = dk_lade_beanstandungen(); ?>
<tr><td><?= dk_e(sicherung_t('K_LADE_FRAGE', $dk_lb)) ?></td>
	<td class="<?= $dk_la ? 'sm-aus' : 'sm-an' ?>"><?= $dk_la ? implode('<br>', sicherung_lade_saetze($dk_lb, $dk_la)) : dk_e(sicherung_t('K_LADE_KEINE', $dk_lb)) ?></td></tr>
<tr><td><?= dk_e(dk_t('TEST.F_DOCKER')) ?></td>
	<td class="<?= $dk_da !== '' ? 'sm-an' : 'sm-aus' ?>"><?= $dk_da !== '' ? '&#10003; ' . dk_e($dk_da) : '&#10007;' ?></td></tr>
<tr><td><?= dk_e(dk_t('TEST.F_VERSION')) ?></td>
	<td><?= $dk_da !== '' ? dk_e(dk_version()) : '&mdash;' ?></td></tr>
<tr><td><?= dk_e(dk_t('TEST.F_PORTAINER')) ?></td>
<?php if (!$dk_ok) { ?>
	<td>&mdash; <?= dk_e(dk_t('TEST.A_NICHT_MESSBAR_DOCKER')) ?></td></tr>
<?php } else { ?>
	<td class="<?= $dk_pl ? 'sm-an' : 'sm-aus' ?>"><?= $dk_pl ? '&#10003;' : '&#10007;' ?></td></tr>
<?php } ?>
<tr><td><?= dk_e(dk_t('TEST.F_CONTAINER')) ?></td><td><?= $dk_ok ? (int) $dk_z['gesamt']
	: '&mdash; ' . dk_e(dk_t('TEST.A_NICHT_MESSBAR_DOCKER')) ?></td></tr>
<?php
/* Laeuft der Minutentakt noch?
 *
 * Das ist die wichtigste neue Zeile. Eine Prozessnummer beantwortet die Frage
 * nicht - ein Prozess kann dastehen und nichts mehr tun. Das ALTER der
 * Zustandsdatei beantwortet sie. Drei Ausgaenge, nicht zwei: nie gelaufen ist
 * etwas anderes als seit einer Stunde nicht mehr.
 */
?>
<tr><td><?= dk_e(dk_t('TEST.F_TAKT')) ?></td>
<?php if ($dk_alter < 0) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(dk_t('TEST.A_TAKT_NIE')) ?></td>
<?php } elseif ($dk_alter <= dk_takt_grenze()) { ?>
	<td class="sm-an">&#10003; <?= dk_e(sprintf(dk_t('TEST.A_TAKT_OK'), $dk_alter)) ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_TAKT_ALT'), (int) round($dk_alter / 60))) ?></td>
<?php } ?>
</tr>
<tr><td><?= dk_e(dk_t('TEST.F_HERZ')) ?></td>
	<td><?= isset($dk_zd['zaehler']) ? (int) $dk_zd['zaehler'] : '&mdash;' ?></td></tr>
<?php
/* Ist der MQTT-Weg vollstaendig? Der fehlende Eintrag <Thema>/# im Abo ist
 * der haeufigste Grund, warum am Miniserver nichts ankommt - deshalb steht er
 * als Warnung im Reiter MQTT und nicht nur hier. */
?>
<?php
/* SEIT 1.3.9 (M9, Fehlerklasse 8): "vollstaendig" steht nur da, wo es
 * gemessen ist - der UDP-Eingang ist eingerichtet UND der letzte Versand des
 * Minutentakts wurde ohne Fehler an ihn abgesetzt (Versand, nicht Ankunft:
 * der Eingang kann verwerfen, ohne dass ein Absender es merkt, Regeln/07).
 * Sonst heisst die Zeile "eingestellt". Bis 1.3.9 stand ein Haken, sobald
 * zwei Schluessel in general.json gesetzt waren. */
$dk_mv = (isset($dk_zd['mqtt']['versand']) && is_array($dk_zd['mqtt']['versand'])) ? $dk_zd['mqtt']['versand'] : array();
$dk_mv_alter = isset($dk_mv['zeit']) ? time() - (int) $dk_mv['zeit'] : -1;
$dk_mv_gemessen = $dk_mv_alter >= 0 && $dk_mv_alter <= dk_takt_grenze()
                  && ((int) ($dk_mv['gesendet'] ?? 0) + (int) ($dk_mv['gescheitert'] ?? 0)) > 0;
$dk_mqtt_weg = $dk_mqttlage['udpport'] && $dk_mqttlage['autostart'];
?>
<?php /* 1.3.33: faellt das Themen-Praefix auf einen gemeinsamen Bereich unter haus/ (Regeln/07)? */
$dk_hb = dk_pruef_praefix_haus($dk_cfg); ?>
<tr><td><?= dk_e(dk_t('HAUSBEREICH.F_TEST')) ?></td>
	<td<?= $dk_hb[0] === 1 ? ' class="sm-an"' : ($dk_hb[0] === 0 ? ' class="sm-aus"' : '') ?>><?= $dk_hb[0] === 1 ? '&#10003; ' : ($dk_hb[0] === 0 ? '&#10007; ' : '') ?><?= dk_e($dk_hb[1]) ?></td></tr>
<?php if (!$dk_cfg['mqtt_aktiv']) { ?>
<tr><td><?= dk_e(dk_t('TEST.F_MQTT_EINGESTELLT')) ?></td>
	<td><?= dk_e(dk_t('TEST.A_MQTT_AUS')) ?></td></tr>
<?php } elseif (!$dk_mqtt_weg) { ?>
<tr><td><?= dk_e(dk_t('TEST.F_MQTT_EINGESTELLT')) ?></td>
	<td class="sm-aus">&#10007; <?= dk_e(dk_t('TEST.A_MQTT_FEHLT')) ?></td></tr>
<?php } elseif ($dk_mv_gemessen && (int) ($dk_mv['gescheitert'] ?? 0) === 0) { ?>
<tr><td><?= dk_e(dk_t('TEST.F_MQTT')) ?></td>
	<td class="sm-an">&#10003; <?= dk_e(sprintf(dk_t('TEST.A_MQTT_OK'), (int) $dk_mqttlage['udpport'],
		(int) $dk_mv['gesendet'], (int) $dk_mv_alter)) ?></td></tr>
<?php } elseif ($dk_mv_gemessen) { ?>
<tr><td><?= dk_e(dk_t('TEST.F_MQTT')) ?></td>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_MQTT_GESCHEITERT'), (int) $dk_mv['gescheitert'],
		(int) $dk_mv['gescheitert'] + (int) ($dk_mv['gesendet'] ?? 0))) ?></td></tr>
<?php } else { ?>
<tr><td><?= dk_e(dk_t('TEST.F_MQTT_EINGESTELLT')) ?></td>
	<td>&bull; <?= dk_e(sprintf(dk_t('TEST.A_MQTT_EINGESTELLT'), (int) $dk_mqttlage['udpport'])) ?></td></tr>
<?php } ?>
<?php
/* Retain-Tabelle gegen Sendecode (O5, M1). BIS 1.3.9 zaehlte diese Zeile
 * nur, und ihr eigener Kommentar sagte "bauartbedingt ja" - sie konnte nie
 * rot werden. Jetzt ein Vergleich in BEIDE Richtungen: jedes Thema, das
 * dk_mqtt_themen() erzeugt, braucht einen Eintrag in der Retain-Tabelle
 * (sonst ginge es ungeplant fluechtig hinaus), und jeder Eintrag der
 * Tabelle muss von einem erzeugten Thema getroffen werden (sonst beschreibt
 * die Spalte "zurueckbehalten" etwas, das nie gesendet wird). Eintraege, die
 * nur mit Containern oder einer Plattenmessung entstehen, zaehlen erst, wenn
 * es beides gibt. Antwortet Docker nicht, ist die Zeile nicht messbar.
 */
$dk_themen = dk_mqtt_themen();
$dk_th_ohne = array();
foreach (array_keys($dk_themen) as $dk_t1) {
    if (dk_mqtt_retain_eintrag($dk_t1) < 0) { $dk_th_ohne[] = $dk_t1; }
}
$dk_th_leer = array();
$dk_th_geprueft = 0;
foreach (dk_mqtt_retain_tabelle() as $dk_m1 => $dk_r1) {
    if (strpos($dk_m1, '*') !== false && !$dk_z['wache']) { continue; }
    if (strpos($dk_m1, 'platte/') === 0 && !isset($dk_themen[$dk_m1])
        && !(dk_takt_frisch() && isset($dk_zd['platz'][substr($dk_m1, 7)]))) { continue; }
    $dk_th_geprueft++;
    $dk_re1 = '#^' . str_replace('\*', '[^/]+', preg_quote($dk_m1, '#')) . '\z#';
    $dk_hit = false;
    foreach (array_keys($dk_themen) as $dk_t1) { if (preg_match($dk_re1, $dk_t1)) { $dk_hit = true; break; } }
    if (!$dk_hit) { $dk_th_leer[] = $dk_m1; }
}
?>
<tr><td><?= dk_e(dk_t('TEST.F_THEMEN')) ?></td>
<?php if (!$dk_ok) { ?>
	<td>&mdash; <?= dk_e(dk_t('TEST.A_NICHT_MESSBAR_DOCKER')) ?></td>
<?php } elseif ($dk_th_ohne || $dk_th_leer) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_THEMEN_ABWEICHUNG'),
		$dk_th_ohne ? implode(', ', $dk_th_ohne) : '-', $dk_th_leer ? implode(', ', $dk_th_leer) : '-')) ?></td>
<?php } else { ?>
	<td class="sm-an">&#10003; <?= dk_e(sprintf(dk_t('TEST.A_THEMEN_OK'), count($dk_themen), $dk_th_geprueft)) ?></td>
<?php } ?>
</tr>
<?php
/* Gruppe 21 (1.3.19): Namenstabelle in beiden Richtungen (Entwurf 2.5), Upgrade-Marke (D19/E2), Befehlsbruecke
 * und Sperren je Container (V3). */
list($dk_np_ohne, $dk_np_leer, $dk_np_n) = dk_namen_pruefung($dk_cfg);
list($dk_ml, $dk_mz, $dk_ma) = dk_marke_lage();
list($dk_bok, $dk_btext) = dk_bruecke_lage();
$dk_sp_txt = array();
foreach (dk_neustart_sperre_lesen() as $dk_sn => $dk_st) {
    if ($dk_st <= time() && time() - $dk_st < 600) { $dk_sp_txt[] = $dk_sn . ' ' . (int) ceil((600 - (time() - $dk_st)) / 60) . ' min'; }
}
?>
<tr><td><?= dk_e(dk_t('TEST.F_NAMEN')) ?></td>
<?php if (!$dk_np_ohne && !$dk_np_leer) { ?>
	<td class="sm-an">&#10003; <?= dk_e(sprintf(dk_t('TEST.A_NAMEN_OK'), $dk_np_n)) ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_NAMEN_ABW'), $dk_np_ohne ? implode(', ', $dk_np_ohne) : '-', $dk_np_leer ? implode(', ', $dk_np_leer) : '-')) ?></td>
<?php } ?>
</tr>
<tr><td><?= dk_e(dk_t('TEST.F_MARKE')) ?></td>
<?php if (!$dk_ml) { ?>
	<td class="sm-an">&#10003; <?= dk_e(dk_t('TEST.A_MARKE_KEINE')) ?></td>
<?php } elseif ($dk_ma >= 0 && $dk_ma < 3600) { ?>
	<td>&bull; <?= dk_e(sprintf(dk_t('TEST.A_MARKE_FRISCH'), date('Y-m-d H:i:s', $dk_mz))) ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_MARKE_ALT'), date('Y-m-d H:i:s', $dk_mz), $dk_p['marke'])) ?></td>
<?php } ?>
</tr>
<tr><td><?= dk_e(dk_t('BEFEHL.T_H')) ?></td>
<?php if ($dk_bok === true) { ?>
	<td class="sm-an">&#10003; <?= dk_e($dk_btext) ?><?= $dk_sp_txt ? ' ' . dk_e(sprintf(dk_t('BEFEHL.T_SPERREN'), implode(', ', $dk_sp_txt))) : '' ?></td>
<?php } elseif ($dk_bok === null) { ?>
	<td>&mdash; <?= dk_e($dk_btext) ?><?= $dk_sp_txt ? ' ' . dk_e(sprintf(dk_t('BEFEHL.T_SPERREN'), implode(', ', $dk_sp_txt))) : '' ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e($dk_btext) ?></td>
<?php } ?>
</tr>
<?php /* Nachtwelle N5 (1.3.20): stehen unter MQTT-Gateway V2 die Haken der V2-Hakenliste (Reiter MQTT) in
   config/system/subscriptions.json - und "Noncached" bei status/ok? Unter V1 trifft es nicht zu. */
list($dk_v2ok, $dk_v2txt) = dk_v2_haken_lage($dk_cfg); ?>
<tr><td><?= dk_e(dk_t('TEST.F_V2')) ?></td>
<?php if ($dk_v2ok === true) { ?>
	<td class="sm-an">&#10003; <?= dk_e($dk_v2txt) ?></td>
<?php } elseif ($dk_v2ok === null) { ?>
	<td>&mdash; <?= dk_e($dk_v2txt) ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e($dk_v2txt) ?></td>
<?php } ?>
</tr>
<tr><td><?= dk_e(dk_t('TEST.F_ROTATION')) ?></td>
<?php if ($dk_rot['gesetzt'] === 1) { ?>
	<td class="sm-an">&#10003; <?= dk_e($dk_rot['max']) ?></td>
<?php } elseif ($dk_rot['gesetzt'] === 0) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(dk_t('TEST.A_ROTATION_NEIN')) ?></td>
<?php } else { ?>
	<td><?= dk_e(dk_t('TEST.A_ROTATION_UNKLAR')) ?></td>
<?php } ?>
</tr>
<?php /* Der Gesamtbefund steht seit 1.3.9 am ENDE der Tabelle (O5). */ ?>
<?php /* BERICHTIGT in 1.2.4: diese Zeile war fest auf sm-an verdrahtet und
	   * zeigte "24 Zeichen" auch dann, wenn sich die Konfiguration gar nicht
	   * schreiben liess und auf Platte kein Merkwort stand. Der Endpunkt
	   * antwortete folgerichtig 403, und bei jedem Seitenaufruf stand hier ein
	   * anderer Wert. Der Anwender jagte einem Merkwort nach, das es nie gab. */ ?>
<tr><td><?= dk_e(dk_t('TEST.F_TOKEN')) ?></td>
<?php if ($dk_token !== '') { ?>
	<td class="sm-an">&#10003; <?= (int) strlen($dk_token) ?> <?= dk_e(dk_t('TEST.ZEICHEN')) ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e(dk_t('TEST.A_KEIN_TOKEN')) ?></td>
<?php } ?>
</tr>
<?php
/* Ist die Konfiguration heil? SEIT 1.3.9 (O4) wird die Lage gezeigt, die
 * dk_config() beim ERSTEN Lesen dieses Seitenaufrufs vorfand - vor der
 * Selbstheilung. Bis dahin las diese Zeile die schon geheilte Datei und
 * zeigte "gelesen, Merkwort vorhanden", waehrend daneben eine .kaputt lag
 * (gemessen). Ein geheilter Schaden ist kein Nicht-Schaden (Regeln/05). */
$dk_klage = dk_konfig_lage();
$dk_kaputt_datei = $dk_p['config'] . '.kaputt';
if ($dk_klage === 'ok') {
    $dk_kklasse = 'sm-an';  $dk_ktext = '&#10003; ' . dk_e(dk_t('TEST.A_KONFIG_OK'));
} elseif ($dk_klage === 'leer' || $dk_klage === 'fehlt') {
    // Frische Installation: postinstall.sh legt {} an, das Merkwort entsteht
    // beim ersten Oeffnen dieser Seite. Das ist der Normalfall, kein Mangel.
    $dk_kklasse = '';       $dk_ktext = '&bull; ' . dk_e(dk_t('TEST.A_KONFIG_NEU'));
} elseif (strpos($dk_klage, '_geheilt') !== false) {
    $dk_kklasse = 'sm-aus'; $dk_ktext = '&#10007; ' . dk_e(dk_t('TEST.A_KONFIG_GEHEILT'));
} elseif ($dk_klage === 'kaputt_ohne_zweitschrift') {
    $dk_kklasse = 'sm-aus'; $dk_ktext = '&#10007; ' . dk_e(dk_t('TEST.A_KONFIG_KAPUTT_NEU'));
} else {
    $dk_kklasse = 'sm-aus'; $dk_ktext = '&#10007; ' . dk_e(dk_t('TEST.A_KONFIG_KAPUTT'));
}
if (@is_file($dk_kaputt_datei)) {
    $dk_ktext .= ' ' . dk_e(sprintf(dk_t('TEST.A_KONFIG_KAPUTT_DATEI'), $dk_kaputt_datei));
}
?>
<tr><td><?= dk_e(dk_t('TEST.F_KONFIG')) ?></td>
	<td class="<?= $dk_kklasse ?>"><?= $dk_ktext ?></td></tr>
<tr><td><?= dk_e(dk_t('TEST.F_SICHERUNG')) ?></td>
	<td class="<?= @is_file($dk_p['sicherung']) && dk_konfig_taugt(@file_get_contents($dk_p['sicherung'])) ? 'sm-an' : 'sm-aus' ?>"><?=
		@is_file($dk_p['sicherung']) && dk_konfig_taugt(@file_get_contents($dk_p['sicherung']))
		? '&#10003;' : '&#10007;' ?></td></tr>
<?php
/* Kongruenzprobe: nennt die Anleitung genau die Felder, die der Endpunkt
 * sendet? Bis 1.2.3 liefen die drei Listen auseinander - PORTAINER wurde
 * gesendet und stand nirgends, GRUND fehlte in der Beispielzeile. Geprueft
 * wird am Quelltext des Endpunkts, nicht an einer Vermutung.
 *
 * Geeicht wird die Zeile durch Rueckbau: nimmt man in html/index.php ein Feld
 * aus der sprintf-Zeile heraus, muss sie rot werden.
 */
$dk_ep = '';
foreach (array($dk_p['home'] . '/webfrontend/html/plugins/' . $dk_p['plugin'] . '/index.php',
               dirname(dirname(__DIR__)) . '/html/plugins/' . basename(__DIR__) . '/index.php',
               dirname(__DIR__) . '/html/index.php') as $dk_k) {
    if (@is_file($dk_k)) { $dk_ep = (string) @file_get_contents($dk_k); break; }
}
$dk_kongruent = -1; $dk_fehlend = array(); $dk_gesendet = array();
/* D20 (1.3.19): BEIDE Richtungen - jedes gesendete Feld ist genannt, und jedes genannte wird gesendet - und die
 * Anhaengezeilen des Endpunkts zaehlen mit (';TAKTALTER=' und die Vorsaetze C_, H_, O_ je Container). Bis
 * 1.3.18 las die Probe nur die sprintf-Zeile in einer Richtung: ohne die TAKTALTER-Zeile und ohne ;PLATZFREI=%d
 * blieb sie gruen (Pruefbericht, Probe d20). Genannt ist, was die Anleitung zeigt: dk_lox_felder() und die
 * Beispielzeile dk_beispielzeile() (GRUND und je ein Beispiel C_/H_/O_). */
if ($dk_ep !== '' && preg_match('/\$dk_zeile\s*=\s*sprintf\(([^,]*),/s', $dk_ep, $dk_tr)) {
    if (preg_match_all("/'([^']*)'/", $dk_tr[1], $dk_teile)) {
        $dk_formatzeile = implode('', $dk_teile[1]);
        if (preg_match_all('/;([A-Z_]+)=/', $dk_formatzeile, $dk_tr2)) { $dk_gesendet = $dk_tr2[1]; }
    }
    if (preg_match_all("/\\\$dk_zeile\s*\.=\s*';([A-Z_]+)='/", $dk_ep, $dk_tr3)) {
        $dk_gesendet = array_merge($dk_gesendet, $dk_tr3[1]);
    }
    if (preg_match_all("/\\\$dk_zeile\s*\.=\s*';([A-Z])_'/", $dk_ep, $dk_tr4)) {
        foreach ($dk_tr4[1] as $dk_v1) { $dk_gesendet[] = $dk_v1 . '_'; }
    }
    $dk_gesendet = array_values(array_unique($dk_gesendet));
    if ($dk_gesendet) {
        $dk_genannt = array();
        foreach (dk_lox_felder() as $dk_f) { $dk_genannt[] = $dk_f[0]; }
        foreach (explode(';', dk_beispielzeile()) as $dk_b1) {
            if (preg_match('/^([A-Z])_[A-Za-z0-9]/', $dk_b1, $dk_bv)) { $dk_genannt[] = $dk_bv[1] . '_'; continue; }
            if (preg_match('/^([A-Z_]+)=/', $dk_b1, $dk_bm)) { $dk_genannt[] = $dk_bm[1]; }
        }
        $dk_genannt = array_values(array_unique($dk_genannt));
        $dk_nicht_genannt = array_values(array_diff($dk_gesendet, $dk_genannt));
        $dk_nicht_gesendet = array_values(array_diff($dk_genannt, $dk_gesendet));
        if ($dk_nicht_genannt) { $dk_fehlend[] = sprintf(dk_t('TEST.A_KONG_NICHT_GENANNT'), implode(', ', $dk_nicht_genannt)); }
        if ($dk_nicht_gesendet) { $dk_fehlend[] = sprintf(dk_t('TEST.A_KONG_NICHT_GESENDET'), implode(', ', $dk_nicht_gesendet)); }
        $dk_kongruent = $dk_fehlend ? 0 : 1;
    }
}
?>
<tr><td><?= dk_e(dk_t('TEST.F_KONGRUENZ')) ?></td>
<?php if ($dk_kongruent === 1) { ?>
	<td class="sm-an">&#10003; <?= dk_e(sprintf(dk_t('TEST.A_KONGRUENZ_OK'), count($dk_gesendet))) ?></td>
<?php } elseif ($dk_kongruent === 0) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_KONGRUENZ_FEHLT'), implode(', ', $dk_fehlend))) ?></td>
<?php } else { ?>
	<td><?= dk_e(dk_t('TEST.A_KONGRUENZ_UNKLAR')) ?></td>
<?php } ?>
</tr>
<?php
/* Ist die erzeugbare Importdatei wohlgeformt? Geprueft wird die Datei, die der
 * Knopf im Reiter Loxone gerade ausliefern wuerde - nicht eine nachgebaute. */
$dk_xmlroh = dk_xml_virtual_in_http($dk_hostport, $dk_token !== '' ? $dk_token : 'x');
$dk_xmlalt = libxml_use_internal_errors(true);
$dk_xmlok  = simplexml_load_string($dk_xmlroh) !== false;
libxml_clear_errors();
libxml_use_internal_errors($dk_xmlalt);
?>
<tr><td><?= dk_e(dk_t('TEST.F_XML')) ?></td>
	<td class="<?= $dk_xmlok ? 'sm-an' : 'sm-aus' ?>"><?= $dk_xmlok
		? '&#10003; ' . dk_e(sprintf(dk_t('TEST.A_XML_OK'), substr_count($dk_xmlroh, '<VirtualInHttpCmd')))
		: '&#10007;' ?></td></tr>
<tr><td><?= dk_e(dk_t('TEST.F_KOLLISION')) ?></td>
<?php if (!$dk_ok) { ?>
	<td>&mdash; <?= dk_e(dk_t('TEST.A_NICHT_MESSBAR_DOCKER')) ?></td>
<?php } elseif (!$dk_z['liste']) { ?>
	<td>&bull; <?= dk_e(dk_t('TEST.A_KOLLISION_LEER')) ?></td>
<?php } else { ?>
	<td class="<?= $dk_koll ? 'sm-aus' : 'sm-an' ?>"><?= $dk_koll
		? '&#10007; ' . dk_e(implode(', ', array_keys($dk_koll)))
		: '&#10003; ' . dk_e(sprintf(dk_t('TEST.A_KOLLISION_OK'), count($dk_z['liste']))) ?></td>
<?php } ?>
</tr>
<?php
/* Antwortet der eigene Endpunkt WIRKLICH?
 *
 * Bis 1.3.0 bot dieser Reiter dafuer nur einen Link an, den der Anwender
 * selbst anklicken musste - das ist keine Pruefung, sondern eine Einladung zu
 * einer. Jetzt ein echter Aufruf mit drei Ausgaengen, gebremst auf 300
 * Sekunden. Der Knopf weiter unten misst neu.
 */
/* Frisch gemessen wird im Handler oben, der danach umleitet - hier wird
 * nur noch der gemerkte Stand gelesen. */
$dk_ep_probe = dk_endpunkt_probe();
?>
<tr><td><?= dk_e(dk_t('TEST.F_ENDPUNKT')) ?></td>
<?php if ((int) $dk_ep_probe['stand'] === 1) { ?>
	<td class="sm-an">&#10003; <?= dk_e($dk_ep_probe['text']) ?></td>
<?php } elseif ((int) $dk_ep_probe['stand'] === 0) { ?>
	<td class="sm-aus">&#10007; <?= dk_e($dk_ep_probe['text']) ?></td>
<?php } else { ?>
	<td><?= dk_e($dk_ep_probe['text']) ?></td>
<?php } ?>
</tr>
<?php
/* Setzt die Seite sm-active SERVERSEITIG - an der Leiste UND an den Bereichen?
 *
 * Diese Zeile ERSETZT eine Pruefung, die blind ist: hausstandard_pruefen.py
 * meldet bei zusammengesetzten Klassen "nicht pruefbar", und ein "nicht
 * pruefbar" liest sich beim Ueberfliegen wie ein Haken. Wer eine Pruefung
 * blind macht, ersetzt sie.
 *
 * Ohne serverseitiges sm-active waere die Seite ohne JavaScript vollstaendig
 * leer - jeder Bereich traegt display:none.
 */
$dk_quelle  = (string) @file_get_contents(__FILE__);
preg_match_all('/data-ziel="tab-([a-z]+)"/', $dk_quelle, $dk_zy);
$dk_anz     = count($dk_zy[1]);
$dk_leiste  = preg_match_all('/class="sm-tab<\?=[^>]*sm-active/', $dk_quelle);
$dk_bereich = preg_match_all('/class="sm-seite<\?=[^>]*sm-active/', $dk_quelle);
?>
<tr><td><?= dk_e(dk_t('TEST.F_SMACTIVE')) ?></td>
<?php if ($dk_anz > 0 && $dk_leiste >= $dk_anz && $dk_bereich >= $dk_anz) { ?>
	<td class="sm-an">&#10003; <?= dk_e(sprintf(dk_t('TEST.A_SMACTIVE_OK'), $dk_anz)) ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_SMACTIVE_FEHLT'),
		$dk_leiste, $dk_bereich, $dk_anz)) ?></td>
<?php } ?>
</tr>
<?php
/* Tragen ALLE Formulare das Merkmal gegen fremde Formulare?
 *
 * Der Wachposten am Eingang nuetzt nichts, wenn ein Formular das Merkmal nicht
 * mitschickt - dann tut es einfach nichts mehr, und der Anwender sucht den
 * Fehler bei sich. Gezaehlt wird an der Quelle, Block fuer Block, und die
 * ZAHL wird genannt: eine Pruefung ohne Fundstellen ist kein Nachweis.
 */
$dk_form_a = 0; $dk_form_ohne = 0;
if (preg_match_all('/<form\s/', $dk_quelle, $dk_fy, PREG_OFFSET_CAPTURE)) {
    foreach ($dk_fy[0] as $dk_ff) {
        $dk_form_a++;
        $dk_ende = strpos($dk_quelle, '</form>', $dk_ff[1]);
        $dk_blk  = substr($dk_quelle, $dk_ff[1], ($dk_ende === false ? 400 : $dk_ende - $dk_ff[1]));
        if (strpos($dk_blk, 'name="fmt"') === false) { $dk_form_ohne++; }
    }
}
?>
<tr><td><?= dk_e(dk_t('TEST.F_CSRF')) ?></td>
<?php if ($dk_form_a > 0 && $dk_form_ohne === 0) { ?>
	<td class="sm-an">&#10003; <?= dk_e(sprintf(dk_t('TEST.A_CSRF_OK'), $dk_form_a)) ?></td>
<?php } elseif ($dk_form_a === 0) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(dk_t('TEST.A_CSRF_LEER')) ?></td>
<?php } else { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_CSRF_FEHLT'), $dk_form_ohne, $dk_form_a)) ?></td>
<?php } ?>
</tr>
<?php
/* Steht der Cron-Eintrag? (O4, Regeln/04, Raumklima 0.11.8) Gesucht wird
 * an ALLEN Takt-Orten: so zeigt die Zeile auch Reste frueherer Fassungen.
 * Ein Verzeichnis an der Stelle laeuft nie (Regeln/06). Ohne LoxBerry-Baum
 * (entpacktes Archiv) ist die Zeile nicht messbar - ein Strich, kein Haken. */
$dk_cronwurzel = $dk_p['home'] . '/system/cron';
$dk_crondateien = array(); $dk_cronordner = array(); $dk_cronrest = array();
if (@is_dir($dk_cronwurzel)) {
    foreach ((glob($dk_cronwurzel . '/cron.*min/' . $dk_p['plugin']) ?: array()) as $dk_cf) {
        if (@is_dir($dk_cf)) { $dk_cronordner[] = $dk_cf; continue; }
        $dk_crondateien[] = $dk_cf;
        if (basename(dirname($dk_cf)) !== 'cron.01min') { $dk_cronrest[] = $dk_cf; }
    }
}
?>
<tr><td><?= dk_e(dk_t('TEST.F_CRON')) ?></td>
<?php if (!@is_dir($dk_cronwurzel)) { ?>
	<td>&mdash; <?= dk_e(dk_t('TEST.A_CRON_KEIN_BAUM')) ?></td>
<?php } elseif ($dk_cronordner) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_CRON_ORDNER'), implode(', ', $dk_cronordner))) ?></td>
<?php } elseif (!$dk_crondateien) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(dk_t('TEST.A_CRON_FEHLT')) ?></td>
<?php } elseif ($dk_cronrest) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_CRON_REST'), implode(', ', $dk_cronrest))) ?></td>
<?php } else { ?>
	<td class="sm-an">&#10003; <?= dk_e($dk_crondateien[0]) ?></td>
<?php } ?>
</tr>
<?php list($dk_est, $dk_etext) = dk_pruef_entfernen(); ?>
<tr><td><?= dk_e(dk_t('TEST.F_ENTFERNEN')) ?></td>
	<td<?= $dk_est === 1 ? ' class="sm-an"' : ($dk_est === 0 ? ' class="sm-aus"' : '') ?>><?= $dk_est === 1 ? '&#10003; ' : ($dk_est === 0 ? '&#10007; ' : '&mdash; ') ?><?= dk_e($dk_etext) ?></td></tr>
<?php /* Nr. 36 b: die Ansage (Ausgabeart, Erreichbarkeit, letzte Ansage). */
// D22 (1.3.19): die Erreichbarkeit nur bei ausdruecklich angefordertem Reiter Test (?form=test).
list($dk_ast, $dk_atext) = dk_pruefe_ansage($dk_cfg, $dk_tab === 'tab-test'); ?>
<tr><td><?= dk_e(dk_t('DURCHSAGE.PRUEF')) ?></td>
	<td<?= $dk_ast === 1 ? ' class="sm-an"' : ($dk_ast === 0 ? ' class="sm-aus"' : '') ?>><?= $dk_ast === 1 ? '&#10003; ' : ($dk_ast === 0 ? '&#10007; ' : '&mdash; ') ?><?= $dk_atext ?></td></tr>
<?php list($dk_sbst, $dk_sbtext) = schaubild_pruefzeile($dk_sb); ?>
<tr><td><?= dk_e(dk_t('SCHAUBILD.PRUEFUNG')) ?></td>
	<td class="<?= $dk_sbst ? 'sm-an' : 'sm-aus' ?>"><?= $dk_sbst ? '&#10003; ' : '&#10007; ' ?><?= dk_e($dk_sbtext) ?></td></tr>
<?php
$dk_testtabelle = ob_get_contents();
ob_end_flush();
$dk_mangel = substr_count($dk_testtabelle, 'sm-aus">&#10007;');
?>
<tr><td><?= dk_e(dk_t('TEST.F_BEFUND')) ?></td>
<?php if ($dk_befund['schwere'] <= 4) { ?>
	<td class="sm-aus">&#10007; <?= dk_e($dk_befund['text']) ?></td>
<?php } elseif ($dk_mangel > 0) { ?>
	<td class="sm-aus">&#10007; <?= dk_e(sprintf(dk_t('TEST.A_BEFUND_ZEILEN'), $dk_befund['text'], $dk_mangel)) ?></td>
<?php } else { ?>
	<td class="sm-an">&#10003; <?= dk_e($dk_befund['text']) ?></td>
<?php } ?>
</tr>
</table>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= dk_e(dk_t('LEGENDE.LESEN')) ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?= dk_e(dk_t('LEGENDE.TECHNIK')) ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= dk_e(dk_t('LEGENDE.AKTION')) ?></span>
</div>

<?php if (!dk_endpunkt_an($dk_cfg)) { /* N7 (1.3.19): HTTP-Weg aus - keine Knoepfe, die nur 403 bekaemen. */ ?>
<div class="sm-grau"><?= dk_t('TEST.EP_AUS') ?></div>
<?php } else { ?>
<h3><?= dk_e(dk_t('TEST.G_LESEN')) ?></h3>
<div class="sm-knopfreihe">
	<a data-role="none" class="sm-btn sm-b-lesen" target="_blank" href="<?= dk_e($dk_basis) ?>&amp;aktion=status"><?= dk_e(dk_t('TEST.B_STATUS')) ?></a>
	<a data-role="none" class="sm-btn sm-b-lesen" target="_blank" href="<?= dk_e($dk_basis) ?>&amp;aktion=liste"><?= dk_e(dk_t('TEST.B_LISTE')) ?></a>
</div>

<h3><?= dk_e(dk_t('TEST.G_TECHNIK')) ?></h3>
<div class="sm-knopfreihe">
	<a data-role="none" class="sm-btn sm-b-technik" target="_blank" href="<?= dk_e($dk_basis) ?>&amp;aktion=roh"><?= dk_e(dk_t('TEST.B_ROH')) ?></a>
	<a data-role="none" class="sm-btn sm-b-technik" target="_blank" href="/plugins/<?= dk_e($dk_p['plugin']) ?>/index.php?aktion=status"><?= dk_e(dk_t('TEST.B_OHNETOKEN')) ?></a>
	<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-test">
		<button data-role="none" class="sm-btn sm-b-technik" type="submit" name="ep_neu" value="1"><?= dk_e(dk_t('TEST.B_EP_NEU')) ?></button>
	</form>
</div>
<p class="sm-hilfe"><?= dk_t('TEST.H_OHNETOKEN') ?></p>
<p class="sm-hilfe"><?= dk_t('TEST.H_EP_NEU') ?></p>
<?php } ?>

<?php /* Das Protokoll eines beliebigen Containers - rein lesend, im
	   * angemeldeten Bereich. Bis 1.2.4 gab es das nur fuer Portainer,
	   * obwohl der Aufruf fuer jeden Container derselbe ist. */ ?>
<h3><?= dk_e(dk_t('TEST.G_CLOG')) ?></h3>
<p class="sm-hilfe"><?= dk_t('TEST.H_CLOG') ?></p>
<?php if ($dk_z['liste']) { ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-test">
<div class="sm-feld">
	<label for="clog_name"><?= dk_e(dk_t('TEST.L_CLOG')) ?></label>
	<select data-role="none" id="clog_name" name="clog_name">
<?php foreach ($dk_z['liste'] as $dk_c) { ?>
		<option value="<?= dk_e($dk_c['name']) ?>"<?= $dk_cname === $dk_c['name'] ? ' selected' : '' ?>><?= dk_e($dk_c['name']) ?></option>
<?php } ?>
	</select>
</div>
<div class="sm-knopfreihe">
	<button data-role="none" class="sm-btn sm-b-technik" type="submit" name="containerlog" value="1"><?= dk_e(dk_t('TEST.B_CLOG')) ?></button>
</div>
</form>
<?php if ($dk_clog !== '') { ?>
<p class="sm-hilfe"><span class="sm-mono"><?= dk_e($dk_cname) ?></span></p>
<pre class="sm-pre"><?= dk_e($dk_clog) ?></pre>
<?php } ?>
<?php } else { ?>
<div class="sm-hinweis"><?= dk_t('EINST.KEINE_CONTAINER') ?></div>
<?php } ?>

<h3><?= dk_e(dk_t('TEST.G_AKTION')) ?></h3>
<p class="sm-hilfe"><?= dk_t('TEST.H_AKTION') ?></p>
<?php if ($dk_takt_ergebnis !== null) { ?>
<div class="sm-hinweis"><?= dk_e(sprintf(dk_t('TEST.TAKT_ERGEBNIS'),
	(int) $dk_takt_ergebnis[0], (int) $dk_takt_ergebnis[1],
	(int) $dk_takt_ergebnis[2])) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
	<?php /* Die Hausregel verlangt, jeden Cron-Dienst nach der Installation
		   * einmal von Hand zu starten und das Ergebnis anzusehen. Dieser Knopf
		   * ersetzt den Gang auf die Kommandozeile. */ ?>
	<form action="index.php" method="post">
	<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-test">
		<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="takt_jetzt" value="1"><?= dk_e(dk_t('TEST.B_TAKT')) ?></button>
	</form>
	<form action="index.php" method="post">
	<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-test">
		<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_test" value="1"><?= dk_e(dk_t('DURCHSAGE.K_TEST')) ?></button>
<?php /* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): je weiteres Ziel ein Knopf "Testansage an Ziel n (Geraet (Plugin))";
   ohne weitere Ziele nichts. */
if (dk_mit_zielen()) { echo ansage_testknoepfe_html(dk_tts($dk_cfg), dk_ansage_k(), array('klasse' => 'sm-btn sm-b-aktion')); } ?>
	</form>
	<form action="index.php" method="post">
	<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-test">
		<input data-role="none" type="hidden" name="portainerneu" value="1">
		<button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?= dk_e($dk_knopf_neustart) ?></button>
	</form>
</div>
</div>

<!-- ======================= Logdateien ======================= -->
<div class="sm-seite<?= $dk_tab === 'tab-log' ? ' sm-active' : '' ?>" id="tab-log">
<h2><?= dk_e(dk_t('REITER.LOG')) ?></h2>
<?php
/* Kein LBWeb::loglist_html() hier.
 *
 * Die Funktion baut eine Auswahlliste ueber die Logdateien, die ueber das
 * Log-SDK von LoxBerry angelegt wurden. Dieses Plugin fuehrt sein Protokoll
 * aber als schlichte Textdatei (siehe dk_paths) - der Log-Manager kennt sie
 * gar nicht. Die Liste blieb deshalb leer und stand als leeres Bedienelement
 * ueber dem Protokolltext, den es darunter ohnehin gibt. Ein Bedienelement,
 * das nie etwas anbietet, laesst den Anwender suchen, was er falsch gemacht
 * hat.
 */
$dk_logtext = dk_log_lesen(200);
?>
<div class="sm-warnung"><?= dk_t('LOG.RAMDISK') ?></div>
<p class="sm-hilfe"><?= dk_t('LOG.ORT') ?><br>
<span class="sm-mono"><?= dk_e($dk_p['log']) ?></span></p>
<?php if (trim($dk_logtext) !== '') { ?>
<pre class="sm-pre"><?= dk_e($dk_logtext) ?></pre>
<?php } elseif (dk_zustand_alter() >= 0) {
    /* Leer, obwohl der Minutentakt laeuft. Am Geraet gemessen (17.09.2026):
     * sieben Tage nach einem Neustart war log/plugins/dockerng/ leer, zuletzt
     * veraendert um xx:13 - der Minute der stuendlichen Protokollwartung von
     * LoxBerry, die nur die juengsten Dateien behaelt. Bis 1.3.6 stand hier
     * "Es liegt noch kein Protokoll vor", und das sah nach einem Fehler des
     * Plugins aus. Die Zustandsdatei liegt unter data/ und wird nicht
     * gekuerzt - sie beantwortet die eigentliche Frage. */
    $dk_zd = dk_zustandsdatei(); ?>
<div class="sm-hinweis"><?= sprintf(dk_t('MELDUNG.KEIN_LOG_TAKT'), dk_zustand_alter(), isset($dk_zd['zaehler']) ? (int) $dk_zd['zaehler'] : 0) ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= dk_t('MELDUNG.KEIN_LOG') ?></div>
<?php } ?>
<?php
/* Fehlerausgabe des Minutentakts - erst seit 1.3.7 ueberhaupt erfasst.
 * Nur anzeigen, wenn etwas darin steht: eine leere Warnung waere Rauschen. */
$dk_cronerr = dk_log_ende($dk_p['cronerr'], 20);
if ($dk_cronerr) { ?>
<div class="sm-warnung"><?= sprintf(dk_t('LOG.CRONERR'), dk_e($dk_p['cronerr'])) ?></div>
<pre class="sm-pre"><?= dk_e(implode("\n", $dk_cronerr)) ?></pre>
<?php } ?>
<?php
/* D21 (1.3.19): Laufzeitfehler des Hintergrundvorgangs (Portainer aktualisieren) wie cron.err - nur, wenn etwas
 * darin steht; die Datei kappt bin/dk_vorgang.php selbst. */
$dk_vorgangerr = dk_log_ende($dk_p['vorgangerr'], 20);
if ($dk_vorgangerr) { ?>
<div class="sm-warnung"><?= sprintf(dk_t('LOG.VORGANGERR'), dk_e($dk_p['vorgangerr'])) ?></div>
<pre class="sm-pre"><?= dk_e(implode("\n", $dk_vorgangerr)) ?></pre>
<?php } ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?= dk_t('LEGENDE.AKTION_LOG') ?></span>
</div>
<div class="sm-knopfreihe">
	<form action="index.php" method="post">
	<input data-role="none" type="hidden" name="fmt" value="<?= dk_e($dk_fmt) ?>">
		<input data-role="none" type="hidden" name="activetab" value="tab-log">
		<label style="display:flex; align-items:center; gap:6px; margin-right:10px;"><input data-role="none" type="checkbox" name="log_bestaetigt" value="1"> <?= dk_e(dk_t('LOG.L_BESTAETIGT')) ?></label>
		<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="log_leeren" value="1"><?= dk_e(dk_t('LOG.B_LEEREN')) ?></button>
	</form>
</div>
</div>

</div>

<script>
(function () {
	var reiter = document.querySelectorAll('.sm-tab');
	function zeige(id) {
		reiter.forEach(function (r) { r.classList.toggle('sm-active', r.dataset.ziel === id); });
		document.querySelectorAll('.sm-seite').forEach(function (s) { s.classList.toggle('sm-active', s.id === id); });
		document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
		if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
	}
	reiter.forEach(function (r) {
		/* D22 (1.3.19): der Reiter Test ist ein echter Seitenwechsel (?form=test) - nur dann fragt die Pruefzeile der
		 * Ansage die Erreichbarkeit; per Umschalten saehe man sonst nur einen Strich. */
		r.addEventListener('click', function (e) {
			if (r.dataset.ziel === 'tab-test') { return; }
			e.preventDefault(); zeige(r.dataset.ziel);
		});
	});
	// Namenstabelle und Befehlszeilen (1.3.19): in die Zwischenablage; ohne Zwischenablage ueber ein Textfeld.
	document.querySelectorAll('.sm-kopie').forEach(function (k) {
		k.addEventListener('click', function () {
			var n = k.getAttribute('data-name');
			if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(n); return; }
			var f = document.createElement('textarea');
			f.value = n; document.body.appendChild(f); f.select();
			try { document.execCommand('copy'); } catch (x) { /* nichts */ }
			document.body.removeChild(f);
		});
	});
	zeige(<?= json_encode($dk_tab) ?>);
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>

<?php
if (class_exists('LBWeb', false)) { LBWeb::lbfooter(); }
