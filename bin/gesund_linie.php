<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Docker NG',
    'bibliothek' => 'html/dk_lib.php',
    'lage' => 'dk_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('dockerng.json' => '.backup.json'),
    'vorher' => function () { dk_config(false); },
);
