#!/bin/bash
# Lance Apache et PHP-FPM pour ce projet, sans sudo et sans modifier les services système.
set -euo pipefail
cd "$(dirname "$0")"
export TP_PROJECT_ROOT="$PWD"
export TP_APP_PORT="${TP_APP_PORT:-8080}"
export TP_COLLECTOR_PORT="${TP_COLLECTOR_PORT:-8081}"
export TP_FPM_PORT="${TP_FPM_PORT:-19004}"
export TP_DATA_DIR="${TP_DATA_DIR:-$TP_PROJECT_ROOT/var}"
export TP_RUN_USER="$(id -un)"
export TP_RUN_GROUP="$(id -gn)"
export TP_LOCAL_LAB=1
export TP_APACHE_MODULES="${TP_APACHE_MODULES:-/usr/libexec/apache2}"
TP_HTTPD="${TP_HTTPD:-/usr/sbin/httpd}"
TP_FPM="${TP_FPM:-/opt/homebrew/opt/php/sbin/php-fpm}"
TP_BACKEND="${1:-apache}"

command -v php >/dev/null || { echo 'PHP 8.1+ est nécessaire.'; exit 1; }
php -r 'if (PHP_VERSION_ID < 80100) { fwrite(STDERR, "PHP 8.1+ requis.\n"); exit(1); } foreach (["pdo_sqlite", "curl", "mbstring"] as $m) { if (!extension_loaded($m)) { fwrite(STDERR, "Extension PHP manquante : $m\n"); exit(1); } }'
if [[ "$TP_BACKEND" != "apache" && "$TP_BACKEND" != "php" ]]; then
    echo 'Usage : ./demarrer.sh [apache|php]'; exit 1
fi
if [[ "$TP_BACKEND" == "apache" && (! -x "$TP_HTTPD" || ! -x "$TP_FPM") ]]; then
    echo 'Apache ou PHP-FPM introuvable. Adaptez TP_HTTPD/TP_FPM, ou utilisez ./demarrer.sh php.'; exit 1
fi
umask 077
mkdir -p "$TP_DATA_DIR"
# Refuser les ports déjà occupés, plutôt que d'arrêter un service existant.
php -r '
require "src/bootstrap.php";
$ports = [port("TP_APP_PORT", 8080), port("TP_COLLECTOR_PORT", 8081)];
if ($argv[1] === "apache") $ports[] = port("TP_FPM_PORT", 19004);
if (count(array_unique($ports)) !== count($ports)) { fwrite(STDERR, "Les ports doivent être distincts.\n"); exit(1); }
foreach ($ports as $p) {
    $connection = @fsockopen("127.0.0.1", $p, $errno, $error, 0.2);
    if ($connection) { fclose($connection); fwrite(STDERR, "Le port $p est déjà utilisé. Arrêtez votre ancien TP ou changez les ports.\n"); exit(1); }
}' "$TP_BACKEND"

TP_CHILDREN=()
TP_APACHE_ROOT=''
cleanup() {
    for pid in "${TP_CHILDREN[@]:-}"; do
        if [[ -n "$pid" ]] && kill -0 "$pid" 2>/dev/null; then kill "$pid" 2>/dev/null || true; fi
    done
    wait 2>/dev/null || true
    # Ce répertoire mktemp ne contient que notre relais Apache et des copies des assets.
    if [[ -n "$TP_APACHE_ROOT" && -d "$TP_APACHE_ROOT" ]]; then rm -rf -- "$TP_APACHE_ROOT"; fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if [[ "$TP_BACKEND" == "apache" ]]; then
    # macOS interdit à son Apache système de lire directement certains dossiers iCloud.
    # Un petit relais temporaire évite de changer les autorisations du Mac.
    # PHP-FPM lit les sources originales : les fichiers PHP et la DB restent dans simulation.
    export TP_APACHE_ROOT="$(mktemp -d /private/tmp/xss-lab.XXXXXX)"
    mkdir "$TP_APACHE_ROOT/public"
    cp -R public/assets "$TP_APACHE_ROOT/public/assets"
    cp apache/httpd.conf "$TP_APACHE_ROOT/httpd.conf"
    php -r 'file_put_contents(getenv("TP_APACHE_ROOT") . "/public/index.php", "<?php require " . var_export(getenv("TP_PROJECT_ROOT") . "/public/index.php", true) . ";\n");'
    "$TP_HTTPD" -t -f "$TP_APACHE_ROOT/httpd.conf"
    "$TP_FPM" -t -y "$TP_PROJECT_ROOT/apache/php-fpm.conf"
    "$TP_FPM" -F -y "$TP_PROJECT_ROOT/apache/php-fpm.conf" >"$TP_DATA_DIR/php-fpm-console.log" 2>&1 &
    TP_CHILDREN+=("$!")
    "$TP_HTTPD" -DFOREGROUND -f "$TP_APACHE_ROOT/httpd.conf" >"$TP_DATA_DIR/apache-console.log" 2>&1 &
    TP_CHILDREN+=("$!")
else
    TP_ROLE=victim php -S "127.0.0.1:$TP_APP_PORT" -t public public/index.php >"$TP_DATA_DIR/php-victim.log" 2>&1 &
    TP_CHILDREN+=("$!")
    TP_ROLE=collector php -S "127.0.0.1:$TP_COLLECTOR_PORT" -t public public/index.php >"$TP_DATA_DIR/php-collector.log" 2>&1 &
    TP_CHILDREN+=("$!")
fi

ready=0
for attempt in {1..40}; do
    if curl --noproxy '*' -fsS "http://127.0.0.1:$TP_APP_PORT/" >/dev/null 2>&1 && curl --noproxy '*' -fsS "http://127.0.0.1:$TP_COLLECTOR_PORT/" >/dev/null 2>&1; then ready=1; break; fi
    sleep 0.2
done
if [[ "$ready" != 1 ]]; then
    echo "Démarrage impossible. Consultez les fichiers .log dans $TP_DATA_DIR."; exit 1
fi
printf '\nTP XSS prêt (%s).\n' "$TP_BACKEND"
printf 'Parcours :  http://127.0.0.1:%s/\n' "$TP_APP_PORT"
printf 'Attaquant : http://127.0.0.1:%s/\n' "$TP_COLLECTOR_PORT"
printf 'Compte : alice@tp.local / AliceTP!2026\n'
printf 'Ctrl+C arrête uniquement les processus de ce TP.\n\n'
while true; do
    for pid in "${TP_CHILDREN[@]}"; do
        if ! kill -0 "$pid" 2>/dev/null; then echo 'Un service du TP s’est arrêté. Consultez var/*.log.'; exit 1; fi
    done
    sleep 1
done
