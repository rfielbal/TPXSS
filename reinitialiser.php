<?php
declare(strict_types=1);
// Disponible uniquement en terminal : efface les données fictives et invalide toutes les sessions du TP.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/src/bootstrap.php';
database('app')->exec('DELETE FROM comments');
database('collector')->exec('DELETE FROM captures');
foreach (glob(DATA_DIR . '/sessions/*/sess_*') ?: [] as $sessionFile) {
    if (is_file($sessionFile)) unlink($sessionFile);
}
echo "TP réinitialisé : commentaires, captures et sessions supprimés. Le compte fictif est conservé.\n";
