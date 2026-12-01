<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/payload.php';
require __DIR__ . '/../src/layout.php';

local_only();
$path = request_path();

// Liste fermée de fichiers publics : la base, les sessions et les sources sont inaccessibles par HTTP.
if (in_array($path, ['/assets/style.css', '/assets/app.js'], true)) {
    header('Content-Type: ' . ($path === '/assets/style.css' ? 'text/css' : 'application/javascript') . '; charset=UTF-8');
    readfile(__DIR__ . $path);
    exit;
}
if ($path === '/favicon.ico') { http_response_code(204); exit; }
if (getenv('TP_ROLE') === 'collector'
    || (hosted_mode() && in_array($path, ['/panel', '/collecte', '/rejouer', '/journal'], true))) {
    require __DIR__ . '/../src/collector.php';
    exit;
}
if ($path === '/') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') stop_request(405, 'GET uniquement.');
    security_headers();
    require __DIR__ . '/../src/home.php';
    exit;
}
if (!preg_match('~^/(vulnerable|httponly|protegee)/(connexion|compte|deposer|deconnexion|api/compte)$~', $path, $parts)) {
    stop_request(404, 'Page inconnue. Revenez à ' . app_route('/'));
}
$mode = $parts[1];
$action = $parts[2];
security_headers(!MODES[$mode]['escape']);
start_session($mode);
require __DIR__ . '/../src/victim.php';
