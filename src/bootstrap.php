<?php
declare(strict_types=1);

// Toute la configuration réseau est limitée à la boucle locale.
const DEMO_EMAIL = 'alice@tp.local';
const DEMO_PASSWORD = 'AliceTP!2026';
define('DATA_DIR', getenv('TP_DATA_DIR') ?: __DIR__ . '/../var');
const MODES = [
    'vulnerable' => ['label' => 'Vulnérable', 'cookie' => 'TPXSS_VULNERABLE', 'httponly' => false, 'escape' => false],
    'httponly' => ['label' => 'HttpOnly seul', 'cookie' => 'TPXSS_HTTPONLY', 'httponly' => true, 'escape' => false],
    'protegee' => ['label' => 'Corrigé', 'cookie' => 'TPXSS_PROTEGEE', 'httponly' => true, 'escape' => true],
];

function port(string $variable, int $default): int
{
    $value = getenv($variable);
    $port = $value === false ? $default : filter_var($value, FILTER_VALIDATE_INT);
    if ($port === false || $port < 1024 || $port > 65535) {
        throw new RuntimeException('Port invalide : ' . $variable);
    }
    return $port;
}

function app_url(): string { return 'http://127.0.0.1:' . port('TP_APP_PORT', 8080); }
function collector_url(): string { return 'http://127.0.0.1:' . port('TP_COLLECTOR_PORT', 8081); }
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function stop_request(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    exit;
}

// Le lanceur du TP active explicitement cette application, uniquement en boucle locale.
function local_only(): void
{
    $expected = getenv('TP_ROLE') === 'collector' ? collector_url() : app_url();
    if (!in_array(PHP_SAPI, ['cli-server', 'fpm-fcgi', 'apache2handler'], true)
        || getenv('TP_LOCAL_LAB') !== '1'
        || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
        || ($_SERVER['HTTP_HOST'] ?? '') !== substr($expected, 7)) {
        stop_request(403, 'TP local uniquement. Lancez demarrer.sh et utilisez 127.0.0.1.');
    }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        stop_request(405, 'Méthode non autorisée.');
    }
    // Un POST issu d'un autre site n'est pas accepté. /collecte est volontairement interorigine.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_ORIGIN'])) {
        $allowed = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/collecte'
            && getenv('TP_ROLE') === 'collector' ? app_url() : $expected;
        // Certains aperçus locaux isolent l’origine du document et envoient littéralement "null".
        // L’accès reste limité à la boucle locale et les formulaires de l’application vérifient leur jeton CSRF.
        if ($_SERVER['HTTP_ORIGIN'] !== $allowed && $_SERVER['HTTP_ORIGIN'] !== 'null') {
            stop_request(403, 'Origine étrangère au TP refusée.');
        }
    }
}

function security_headers(bool $vulnerable = false): void
{
    $scripts = $vulnerable ? "'self' 'unsafe-inline'" : "'self'";
    $connections = $vulnerable ? "'self' " . collector_url() : "'self'";
    // Seuls les deux services locaux sont utiles au TP ; aucun CDN ni service externe.
    header("Content-Security-Policy: default-src 'none'; script-src $scripts; style-src 'self'; "
        . "img-src 'self'; connect-src $connections; form-action 'self'; base-uri 'none'; "
        . "object-src 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=UTF-8');
}

function database(string $name): PDO
{
    static $connections = [];
    if (isset($connections[$name])) return $connections[$name];
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0700, true);
    $db = new PDO('sqlite:' . DATA_DIR . '/' . $name . '.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA busy_timeout = 3000');
    if ($name === 'app') {
        $db->exec('CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, email TEXT UNIQUE, password_hash TEXT, name TEXT, private_code TEXT)');
        $db->exec('CREATE TABLE IF NOT EXISTS comments (id INTEGER PRIMARY KEY AUTOINCREMENT, mode TEXT, author TEXT, body TEXT, created_at TEXT)');
        $insert = $db->prepare('INSERT OR IGNORE INTO users VALUES (1, ?, ?, ?, ?)');
        // Compte de laboratoire uniquement. Le mot de passe n'est jamais stocké en clair dans la base.
        if (!$db->query('SELECT 1 FROM users LIMIT 1')->fetchColumn()) {
            $insert->execute([DEMO_EMAIL, password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT), 'Alice Martin (fictif)', 'DOSSIER-TP-0427']);
        }
    } elseif ($name === 'collector') {
        $db->exec('CREATE TABLE IF NOT EXISTS captures (id INTEGER PRIMARY KEY AUTOINCREMENT, mode TEXT, session TEXT, email TEXT, private_code TEXT, created_at TEXT)');
    } else {
        throw new InvalidArgumentException('Base inconnue.');
    }
    return $connections[$name] = $db;
}

function start_session(string $mode): void
{
    $panel = $mode === 'panel';
    $path = DATA_DIR . '/sessions/' . $mode;
    if (!is_dir($path)) mkdir($path, 0700, true);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', '1800');
    session_save_path($path);
    session_name($panel ? 'TPXSS_PANEL' : MODES[$mode]['cookie']);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $panel ? '/' : '/' . $mode . '/',
        'secure' => false, // HTTP sur 127.0.0.1 pour le TP. En production : HTTPS + Secure.
        'httponly' => $panel || MODES[$mode]['httponly'],
        'samesite' => 'Strict',
    ]);
    session_start();
    if (isset($_SESSION['logged_at']) && time() - $_SESSION['logged_at'] > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function require_csrf(): void
{
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        stop_request(403, 'Formulaire expiré : rechargez la page.');
    }
}

function post_value(string $key): string
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function current_user(): ?array
{
    if (!isset($_SESSION['user_id'])) return null;
    $query = database('app')->prepare('SELECT id, name, email, private_code FROM users WHERE id = ?');
    $query->execute([$_SESSION['user_id']]);
    return $query->fetch() ?: null;
}
