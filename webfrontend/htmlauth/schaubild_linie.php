<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('dk_config')) {
    $dk_sb_dir = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $dk_sb_dir . '/dk_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('dk_schaubild')) {

/** Container aus dem letzten Minutentakt; fragt Docker nicht. */
function dk_schaubild_container()
{
    $z = dk_zustandsdatei();
    $aus = array();
    foreach (isset($z['container']) && is_array($z['container']) ? $z['container'] : array() as $c) {
        if (!is_array($c) || !isset($c['name']) || !is_string($c['name'])) { continue; }
        $aus[] = $c + array('image' => '', 'zustand' => '', 'laeuft' => 0, 'ausfall' => 0, 'gesund' => 0, 'ports' => '', 'lb_ordner' => '', 'autostart' => -1, 'neustarts' => -1, 'seit' => 0, 'endecode' => -1, 'oom' => 0);
    }
    return $aus;
}

/** Container, die sich hier neu starten lassen: nicht der eigene Portainer, kein Broker oder Gateway. */
function dk_schaubild_startbar()
{
    $ports = dk_schutzports();
    $aus = array();
    foreach (dk_schaubild_container() as $c) {
        $eigen = $c['lb_ordner'] === dk_paths()['plugin'] || ($c['name'] === 'portainer' && strpos($c['image'], 'portainer/portainer-') !== false);
        if (!$eigen && dk_name_gueltig($c['name']) && dk_neustart_schutz($c, $ports) === '') { $aus[$c['name']] = $c['name']; }
    }
    return $aus;
}

function dk_schaubild_karte(array $c, $delta, $grenze, $neuer, array $L)
{
    $werte = array();
    if ($c['laeuft'] && $c['seit'] > 0) { $werte[] = array(dk_t('BILD.LAEUFT_SEIT'), schaubild_dauer(max(0, time() - $c['seit']), $L)); }
    if ($c['zustand'] === 'exited' && $c['endecode'] >= 0) { $werte[] = array(dk_t('BILD.ENDECODE'), (string) $c['endecode']); }
    if ($c['oom'] && !$c['laeuft']) { $werte[] = array(dk_t('BILD.GRUND'), dk_t('BILD.OOM')); }
    if ($c['neustarts'] >= 0) { $werte[] = array(dk_t('BILD.NEUSTARTS'), (string) $c['neustarts']); }
    if ($c['gesund'] > 0) { $werte[] = array(dk_t('EINST.T_GESUND'), dk_t('GESUND.G' . (int) $c['gesund'])); }
    if ($c['autostart'] >= 0) { $werte[] = array(dk_t('BILD.AUTOSTART'), dk_t('AUTOSTART.A' . (int) $c['autostart'])); }
    if ($neuer) { $werte[] = array(dk_t('EINST.T_ABBILD'), dk_t('EINST.T_UPDATE')); }
    $lage = $c['zustand'] === 'paused' || $c['gesund'] === 1 ? 'warn' : ($c['ausfall'] || $c['gesund'] === 3 || $delta >= $grenze ? 'fehler' : ($c['laeuft'] ? 'an' : 'aus'));
    $namen = array('created', 'running', 'paused', 'restarting', 'exited', 'removing', 'dead');
    return array('name' => $c['name'], 'text' => in_array($c['zustand'], $namen, true) ? dk_t('STAND.' . strtoupper($c['zustand'])) : (string) $c['zustand'], 'lage' => $lage, 'werte' => $werte);
}

function dk_schaubild()
{
    $L = dk_schaubild_linie();
    $c = dk_config();
    $z = dk_zustandsdatei();
    $da = isset($z['container']) && !empty($z['ok']);
    $grenze = (int) $c['schleife_grenze'];
    $fenster = isset($z['neustarts']) && is_array($z['neustarts']) ? $z['neustarts'] : array();
    $neuer = !empty($c['updates_aktiv']) && isset($z['updates']) && is_array($z['updates']) ? $z['updates'] : array();
    $karten = array();
    $balken = array();
    $namen = array();
    $laufen = 0;
    foreach ($da ? dk_schaubild_container() : array() as $x) {
        $n = $x['name'];
        $namen[$n] = 1;
        $laufen += (int) $x['laeuft'];
        $delta = isset($fenster[$n]['delta']) ? (int) $fenster[$n]['delta'] : 0;
        $karten[] = dk_schaubild_karte($x, $delta, $grenze, isset($neuer[$n]) && (int) $neuer[$n] === 1, $L);
        if ($delta > 0) { $balken[] = array('name' => $n, 'wert' => $delta, 'art' => $delta >= $grenze ? 'schlecht' : 0); }
    }
    $gesamt = count($karten);
    foreach ($da ? $c['wachliste'] : array() as $n) {
        if (!isset($namen[$n])) { $karten[] = array('name' => $n, 'text' => dk_t('BILD.FEHLT'), 'lage' => 'fehler'); }
    }
    $rang = array('fehler' => 0, 'warn' => 1, 'an' => 2, 'aus' => 3);
    usort($karten, function ($a, $b) use ($rang) { return $rang[$a['lage']] !== $rang[$b['lage']] ? $rang[$a['lage']] - $rang[$b['lage']] : strcmp($a['name'], $b['name']); });
    usort($balken, function ($a, $b) { return $a['wert'] !== $b['wert'] ? $b['wert'] - $a['wert'] : strcmp($a['name'], $b['name']); });
    $platz = array();
    $mb = isset($z['platz']) && is_array($z['platz']) ? $z['platz'] : array();
    foreach (array('frei_mb' => 'BILD.FREI', 'images_mb' => 'BILD.BELEGT', 'freigebbar_mb' => 'BILD.FREIGEBBAR') as $k => $t) {
        if (isset($mb[$k]) && (int) $mb[$k] >= 0) { $platz[] = array(dk_t($t), schaubild_mit((int) $mb[$k] / 1024, array('einheit' => 'GB', 'stellen' => 1), $L)); }
    }
    $schwelle = (int) $c['platz_grenze_mb'];
    $knapp = $schwelle > 0 && isset($mb['frei_mb']) && (int) $mb['frei_mb'] >= 0 && (int) $mb['frei_mb'] < $schwelle;
    $regler = array();
    $start = $da ? dk_schaubild_startbar() : array();
    if ($start) {
        $regler[] = array('id' => 'neustart', 'name' => dk_t('BEFEHL.K_NEUSTART'), 'befehl' => 'neustart', 'werte' => $start, 'anfang' => (string) reset($start), 'knopf' => dk_t('BEFEHL.B_NEUSTART'), 'rueckmeldung' => false,
            'gefahr' => true, 'frage' => dk_t('BILD.F_NEUSTART'), 'hilfe' => dk_t('BILD.H_NEUSTART'));
    }
    $regler[] = array('id' => 'schleife_grenze', 'name' => dk_t('BILD.R_GRENZE'), 'einstellung' => true, 'art' => 'ganz', 'min' => 1, 'max' => 100, 'wert' => $grenze, 'hilfe' => dk_t('BILD.H_GRENZE'));
    $regler[] = array('id' => 'platz_grenze_mb', 'name' => dk_t('BILD.R_PLATZ'), 'einstellung' => true, 'art' => 'ganz', 'einheit' => 'MB', 'min' => 0, 'max' => max(10240, $schwelle), 'schritt' => $schwelle % 64 === 0 ? 64 : 1, 'wert' => $schwelle, 'hilfe' => dk_t('BILD.H_PLATZ'));
    return array('stand' => isset($z['zeit']) ? (int) $z['zeit'] : null, 'alt_ab' => dk_takt_grenze(), 'hinweis' => isset($z['ok']) && empty($z['ok']) ? dk_t('BILD.STUMM') : '', 'regler' => $regler, 'teile' => array(
        array('art' => 'karten', 'id' => 'container', 'titel' => dk_t('BILD.T_CONTAINER'), 'text' => $da ? sprintf(dk_t('BILD.X_CONTAINER'), $laufen, $gesamt) : '', 'karten' => $karten, 'leer' => dk_t($da ? 'BILD.LEER_KEINE' : 'BILD.LEER')),
        array('art' => 'balken', 'id' => 'neustarts', 'titel' => dk_t('BILD.T_NEUSTARTS'), 'text' => dk_t('BILD.X_NEUSTARTS'), 'stellen' => 0, 'min' => 0, 'balken' => $balken,
            'linien' => array(array('name' => dk_t('BILD.L_GRENZE'), 'wert' => $grenze, 'regler' => 'schleife_grenze')), 'leer' => dk_t($da ? 'BILD.LEER_NEUSTARTS' : 'BILD.LEER')),
        array('art' => 'karten', 'id' => 'platz', 'titel' => dk_t('BILD.T_PLATZ'), 'karten' => $platz ? array(array('name' => dk_t('BILD.KARTE_PLATZ'), 'lage' => $knapp ? 'warn' : 'an', 'text' => $knapp ? dk_t('BILD.KNAPP') : '', 'werte' => array_merge($platz, empty($z['platz_zeit']) ? array() : array(array(dk_t('BILD.GEMESSEN'), date('H:i', (int) $z['platz_zeit'])))))) : array(), 'leer' => dk_t('BILD.LEER'))));
}

function dk_schaubild_setzen($k, $w)
{
    $m = dk_marke_lage();
    if ($m[0] && $m[2] >= 0 && $m[2] < 3600) { return dk_t('BILD.G_UPDATE'); }
    $c = dk_config();
    $c[$k] = $w;
    return dk_config_schreiben($c) ? true : dk_t('FEHLER.SCHREIBEN');
}

function dk_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'dk_t',
        'titel' => 'Docker NG',
        'bild' => 'dk_schaubild',
        'cfg' => 'dk_config',
        'speichern' => function ($block) { return dk_schaubild_setzen('schaubild', $block); },
        'einstellen' => function ($id, $wert) {
            if (!in_array($id, array('schleife_grenze', 'platz_grenze_mb'), true)) { return dk_t('BILD.G_UNBEKANNT'); }
            list($ok, $w, $grund) = dk_wert_pruefen($id, $wert);
            return $ok ? dk_schaubild_setzen($id, $w) : $grund;
        },
        'befehle' => function () {
            $p = dk_paths();
            $f = '';
            foreach (array($p['home'] . '/bin/plugins/' . $p['plugin'], dirname(__DIR__, 2) . '/bin') as $o) { if ($f === '' && is_file($o . '/befehle_zuordnung.php')) { $f = $o . '/befehle_zuordnung.php'; } }
            if ($f === '') { return array(); }
            $z = require $f;
            $z['befehle']['neustart']['art'] = 'auswahl';
            $z['befehle']['neustart']['werte'] = array_values(dk_schaubild_startbar());
            $z['befehle']['neustart']['tun'] = function ($w, $t) {
                $r = dk_befehl_neustart($w, 'oberflaeche');
                return array(!empty($r['ok']), !empty($r['ok']) ? '' : dk_befehl_grund($r['grund']));
            };
            return $z;
        },
        'sperre' => function ($befehl, $wert) {
            $m = dk_marke_lage();
            if ($m[0] && $m[2] >= 0 && $m[2] < 3600) { return dk_t('BILD.G_UPDATE'); }
            return dk_vorgang_laeuft() ? dk_t('BILD.G_VORGANG') : '';
        },
    );
    return $L;
}

}
return dk_schaubild_linie();
