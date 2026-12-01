<?php
declare(strict_types=1);

function page_start(string $title, string $area = 'parcours', ?string $mode = null): void
{
    ?>
    <!doctype html>
    <html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> · XSS Lab</title>
        <link rel="stylesheet" href="/assets/style.css">
        <script src="/assets/app.js" defer></script>
    </head>
    <body>
    <a class="skip" href="#contenu">Aller au contenu</a>
    <header class="topbar">
        <a class="brand" href="<?= e(app_url()) ?>"><span class="brand-mark"><?= $area === 'victime' ? 'C' : '&lt;/&gt;' ?></span> <?= $area === 'victime' ? 'Campus <span>étudiant</span>' : 'XSS <span>LAB</span>' ?></a>
        <nav aria-label="Navigation principale">
            <a <?= $area === 'parcours' ? 'aria-current="page"' : '' ?> href="<?= e(app_url()) ?>">Le parcours</a>
            <a <?= $area === 'victime' ? 'aria-current="page"' : '' ?> href="<?= e(app_url()) ?>/<?= e($mode ?? 'vulnerable') ?>/connexion">Site victime</a>
            <a <?= $area === 'attaquant' ? 'aria-current="page"' : '' ?> href="<?= e(collector_url()) ?>/?mode=<?= e($mode ?? 'vulnerable') ?>">Panneau attaquant</a>
        </nav>
        <span class="local-label">LOCAL · DONNÉES FICTIVES</span>
    </header>
    <main id="contenu" class="container">
    <?php
}

function page_end(): void
{
    ?>
    </main>
    <footer class="footer"><span>TP BTS SIO · XSS stockée</span><span>Local · Données fictives</span></footer>
    </body></html>
    <?php
}

function mode_tabs(string $mode, string $destination, bool $collector = false): void
{
    echo '<nav class="mode-tabs" aria-label="Version du laboratoire">';
    foreach (MODES as $key => $settings) {
        $url = $collector ? '/?mode=' . $key : '/' . $key . '/' . $destination;
        echo '<a class="mode-' . $key . '" href="' . e($url) . '"'
            . ($mode === $key ? ' aria-current="page"' : '') . '>' . e($settings['label']) . '</a>';
    }
    echo '</nav>';
}

function mode_explanation(string $mode): string
{
    return match ($mode) {
        'vulnerable' => 'Le script peut lire le cookie.',
        'httponly' => 'Le script tourne, le cookie reste caché.',
        'protegee' => 'Le commentaire reste du texte.',
    };
}
