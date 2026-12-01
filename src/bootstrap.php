<?php
declare(strict_types=1);

// Le mode local reste le défaut. L'hébergement est activé uniquement par un fichier ignoré par Git.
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

function hosting_config(): ?array
{
    static $loaded = false;
    static $config = null;
    if ($loaded) return $config;
    $loaded = true;
    $file = dirname(__DIR__) . '/config-hebergement.php';
    if (!is_file($file)) return null;
    $value = require $file;
    if (!is_array($value)) throw new RuntimeException('config-hebergement.php doit retourner un tableau.');
    $url = $value['public_url'] ?? null;
    $parsed = is_string($url) ? parse_url($url) : false;
    $hash = $value['access_password_hash'] ?? '';
    if (!is_array($parsed) || ($parsed['scheme'] ?? '') !== 'https'
        || empty($parsed['host']) || empty($parsed['path'])
        || !str_ends_with($parsed['path'], '/index.php')
        || isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['query']) || isset($parsed['fragment'])
        || !is_string($value['access_user'] ?? null) || trim($value['access_user']) === ''
        || !is_string($hash) || $hash === '' || (password_get_info($hash)['algo'] ?? null) === null) {
        throw new RuntimeException('Complétez public_url, access_user et access_password_hash dans config-hebergement.php.');
    }
    $config = $value + ['parsed_url' => $parsed, 'trust_proxy_https' => false];
    $config['parsed_url'] = $parsed;
    return $config;
}

function hosted_mode(): bool { return hosting_config() !== null; }
function app_url(): string
{
    return hosted_mode() ? hosting_config()['public_url'] : 'http://127.0.0.1:' . port('TP_APP_PORT', 8080);
}
function collector_url(): string
{
    return hosted_mode() ? app_url() : 'http://127.0.0.1:' . port('TP_COLLECTOR_PORT', 8081);
}
function app_origin(): string
{
    if (!hosted_mode()) return app_url();
    $url = hosting_config()['parsed_url'];
    return $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
}

function route_url(string $service, string $path, array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    if (hosted_mode()) {
        if ($service === 'collector' && $path === '/') $path = '/panel';
        return app_url() . '?' . http_build_query(['route' => $path] + $query, '', '&', PHP_QUERY_RFC3986);
    }
    $base = $service === 'collector' ? collector_url() : app_url();
    $url = $base . ($path === '/' ? '/' : $path);
    return $query ? $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : $url;
}
function app_route(string $path, array $query = []): string { return route_url('app', $path, $query); }
function collector_route(string $path, array $query = []): string { return route_url('collector', $path, $query); }

function request_path(): string
{
    if (hosted_mode()) {
        $configuredPath = hosting_config()['parsed_url']['path'];
        $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if ($requestPath !== $configuredPath) stop_request(404, 'Utilisez l’adresse publique configurée pour ce TP.');
        $route = $_GET['route'] ?? '/';
        if (!is_string($route) || !preg_match('~\A/(?:[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*)?/?\z~', $route)) {
            stop_request(400, 'Route invalide.');
        }
        return $route;
    }
    return parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
}

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function stop_request(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $message;
    exit;
}

function require_hosted_access(string $path): void
{
    // Cette route ne renvoie rien sans un cookie de session valide; le panneau l'utilise pour le rejeu.
    if (preg_match('~^/(vulnerable|httponly|protegee)/api/compte$~', $path)) return;
    $config = hosting_config();
    $user = $_SERVER['PHP_AUTH_USER'] ?? null;
    $password = $_SERVER['PHP_AUTH_PW'] ?? null;
    if ((!is_string($user) || !is_string($password)) && preg_match('~^Basic\s+(.+)$~i', $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '', $matches)) {
        $decoded = base64_decode($matches[1], true);
        if (is_string($decoded) && str_contains($decoded, ':')) [$user, $password] = explode(':', $decoded, 2);
    }
    if (!is_string($user) || !is_string($password)
        || !hash_equals($config['access_user'], $user)
        || !password_verify($password, $config['access_password_hash'])) {
        header('WWW-Authenticate: Basic realm="TP XSS BTS SIO", charset="UTF-8"');
        stop_request(401, 'Accès réservé à la classe. Demandez les identifiants du TP.');
    }
}

// En local, l'accès reste limité à 127.0.0.1. En hébergement, l'hôte HTTPS doit correspondre exactement.
function local_only(): void
{
    try {
        $hosted = hosted_mode();
    } catch (Throwable $error) {
        stop_request(503, $error->getMessage());
    }
    $path = request_path();
    $expected = getenv('TP_ROLE') === 'collector' ? collector_url() : app_url();
    $validServer = in_array(PHP_SAPI, ['cli-server', 'fpm-fcgi', 'apache2handler'], true);
    if ($hosted) {
        $url = hosting_config()['parsed_url'];
        $expectedHost = strtolower($url['host'] . (isset($url['port']) ? ':' . $url['port'] : ''));
        if (!$validServer || strtolower($_SERVER['HTTP_HOST'] ?? '') !== $expectedHost) {
            stop_request(403, 'Hôte refusé. Utilisez l’adresse HTTPS configurée pour le TP.');
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || strtolower($_SERVER['REQUEST_SCHEME'] ?? '') === 'https'
            || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
        $proxyReportsHttps = strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        if (!$https && hosting_config()['trust_proxy_https'] === true && $proxyReportsHttps) {
            $https = true;
        }
        if (!$https) {
            $message = $proxyReportsHttps
                ? 'PHP voit HTTP, mais reçoit X-Forwarded-Proto=https. Activez trust_proxy_https uniquement si cet en-tête est remplacé par un proxy de confiance.'
                : 'PHP ne détecte pas HTTPS. Demandez à l’hébergeur de transmettre le schéma HTTPS à PHP.';
            stop_request(403, $message);
        }
    } elseif (!$validServer || getenv('TP_LOCAL_LAB') !== '1'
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
    // Un POST issu d'un autre site n'est pas accepté. En local, /collecte se trouve sur le port du collecteur.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_ORIGIN'])) {
        $allowed = app_origin();
        // Certains aperçus locaux isolent l’origine du document et envoient littéralement "null".
        // L’accès reste limité à la boucle locale et les formulaires de l’application vérifient leur jeton CSRF.
        if ($_SERVER['HTTP_ORIGIN'] !== $allowed && !(!$hosted && $_SERVER['HTTP_ORIGIN'] === 'null')) {
            stop_request(403, 'Origine étrangère au TP refusée.');
        }
    }
    if ($hosted) require_hosted_access($path);
}

function security_headers(bool $vulnerable = false): void
{
    $scripts = $vulnerable ? "'self' 'unsafe-inline'" : "'self'";
    $connections = $vulnerable && !hosted_mode() ? "'self' " . collector_origin() : "'self'";
    // Les connexions du scénario restent limitées aux services du TP ; aucun CDN ni service externe.
    header("Content-Security-Policy: default-src 'none'; script-src $scripts; style-src 'self'; "
        . "img-src 'self'; connect-src $connections; form-action 'self'; base-uri 'none'; "
        . "object-src 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=UTF-8');
}

function collector_origin(): string
{
    if (hosted_mode()) return app_origin();
    $url = collector_url();
    return $url;
}

function database(string $name): PDO
{
    static $connections = [];
    if (isset($connections[$name])) return $connections[$name];
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0700, true) && !is_dir(DATA_DIR)) {
        throw new RuntimeException('Impossible de créer le dossier de données.');
    }
    if (!@chmod(DATA_DIR, 0700) && hosted_mode()) {
        throw new RuntimeException('Impossible de protéger le dossier var/. Vérifiez ses permissions.');
    }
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
    if (!@chmod(DATA_DIR . '/' . $name . '.sqlite', 0600) && hosted_mode()) {
        throw new RuntimeException('Impossible de protéger la base SQLite. Vérifiez les permissions de var/.');
    }
    return $connections[$name] = $db;
}

function start_session(string $mode): void
{
    $panel = $mode === 'panel';
    $path = DATA_DIR . '/sessions/' . $mode;
    if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Impossible de créer le dossier des sessions.');
    }
    if (!@chmod(DATA_DIR . '/sessions', 0700) || !@chmod($path, 0700)) {
        if (hosted_mode()) throw new RuntimeException('Impossible de protéger les fichiers de session. Vérifiez les permissions de var/.');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', '1800');
    session_save_path($path);
    session_name($panel ? 'TPXSS_PANEL' : MODES[$mode]['cookie']);
    $hosted = hosted_mode();
    $cookiePath = $panel ? '/' : '/' . $mode . '/';
    if ($hosted) {
        $cookiePath = rtrim(dirname(hosting_config()['parsed_url']['path']), '/') . '/';
        if ($cookiePath === '//') $cookiePath = '/';
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $panel && !$hosted ? '/' : $cookiePath,
        'secure' => $hosted,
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
