<?php
declare(strict_types=1);
$error = '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) require_csrf();

if ($action === 'connexion') {
    if ($isPost) {
        $query = database('app')->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $query->execute([post_value('email')]);
        $account = $query->fetch();
        if ($account && password_verify(post_value('password'), $account['password_hash'])) {
            // Renouveler à la connexion évite la fixation de session, pas le vol d'un cookie valide.
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$account['id'];
            $_SESSION['logged_at'] = time();
            $_SESSION['csrf'] = bin2hex(random_bytes(24));
            redirect(app_route('/' . $mode . '/compte'));
        }
        $error = 'Identifiants incorrects. Utilisez le compte fictif indiqué.';
        http_response_code(422);
    } elseif (current_user()) {
        redirect(app_route('/' . $mode . '/compte'));
    }
    page_start('Connexion de la victime', 'victime', $mode);
    mode_tabs($mode, 'connexion');
    ?>
    <div class="page-heading"><p class="eyebrow">ÉTAPE 2/4 · VICTIME</p><h1>Connexion d’Alice</h1></div>
    <?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <section class="card compact-form"><h2>Compte de démonstration</h2>
        <form method="post">
            <?= csrf_field() ?>
            <label for="email">E-mail</label><input id="email" name="email" type="email" value="<?= e(DEMO_EMAIL) ?>" autocomplete="off" required>
            <label for="password">Mot de passe</label><input id="password" name="password" type="password" value="<?= e(DEMO_PASSWORD) ?>" autocomplete="off" required>
            <button type="submit">Se connecter</button>
        </form>
        <p class="muted">Compte fictif · TP local</p>
    </section>
    <?php page_end(); return;
}

if ($action === 'deconnexion') {
    if (!$isPost) stop_request(405, 'La déconnexion utilise un formulaire POST.');
    $_SESSION = [];
    session_destroy(); // Le cookie capturé ne permet plus d'accéder au compte.
    $params = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'], 'secure' => $params['secure'], 'httponly' => $params['httponly'], 'samesite' => 'Strict']);
    redirect(app_route('/' . $mode . '/connexion'));
}

if ($action === 'deposer') {
    if ($isPost) {
        $author = trim(post_value('author'));
        $body = trim(post_value('body'));
        if ($author === '' || $body === '' || mb_strlen($author) > 60 || mb_strlen($body) > 6000) {
            $error = 'Indiquez un auteur (1 à 60 caractères) et un commentaire (1 à 6 000 caractères).';
            http_response_code(422);
        } else {
            // Une requête préparée protège le SQL. Elle ne protège PAS l'affichage HTML contre les XSS.
            $query = database('app')->prepare('INSERT INTO comments (mode, author, body, created_at) VALUES (?, ?, ?, ?)');
            $query->execute([$mode, $author, $body, gmdate('c')]);
            redirect(app_route('/' . $mode . '/deposer', ['publie' => '1']));
        }
    }
    $isDemo = !$isPost && isset($_GET['exemple']);
    $prefill = $isDemo ? demo_payload($mode, ($_GET['type'] ?? '') === 'auto') : '';
    page_start('Déposer un commentaire', 'victime', $mode);
    mode_tabs($mode, 'deposer');
    ?>
    <div class="page-heading"><p class="eyebrow">ÉTAPE 1/4 · VISITEUR</p><h1>Publier le lien</h1></div>
    <?php if (isset($_GET['publie'])): ?><div class="alert success" role="status">Commentaire publié. <a href="<?= e(app_route('/' . $mode . '/connexion')) ?>">Passer à Alice</a></div><?php endif; ?>
    <?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <section class="card compact-form">
        <form method="post">
            <?= csrf_field() ?>
            <label for="author">Nom affiché</label><input id="author" name="author" value="<?= e($isPost ? post_value('author') : 'Visiteur du TP') ?>" maxlength="60" required>
            <?php if ($isDemo): ?>
                <input type="hidden" name="body" value="<?= e($prefill) ?>">
                <p class="demo-ready">Lien de démonstration prêt.</p>
                <details><summary>Afficher le commentaire</summary><pre class="payload-code"><?= e($prefill) ?></pre></details>
                <button type="submit">Publier le lien</button>
            <?php else: ?>
                <label for="body">Commentaire</label><textarea class="code-input" id="body" name="body" rows="7" maxlength="6000" required><?= e($isPost ? post_value('body') : '') ?></textarea>
                <button type="submit">Publier le commentaire</button>
            <?php endif; ?>
        </form>
    </section>
    <?php if (!$isDemo): ?><p class="compact-link"><a href="<?= e(app_route('/' . $mode . '/deposer', ['exemple' => '1'])) ?>">Charger le commentaire de démonstration</a></p><?php endif; ?>
    <?php page_end(); return;
}

if ($isPost) stop_request(405, 'GET uniquement.');
$user = current_user();
if ($action === 'api/compte') {
    header('Content-Type: application/json; charset=UTF-8');
    if (!$user) {
        http_response_code(401);
        echo json_encode(['authenticated' => false, 'message' => 'Session absente, expirée ou invalidée.']);
    } else {
        echo json_encode(['authenticated' => true, 'mode' => $mode, 'name' => $user['name'], 'email' => $user['email'], 'private_code' => $user['private_code']], JSON_UNESCAPED_UNICODE);
    }
    return;
}
if (!$user) redirect(app_route('/' . $mode . '/connexion'));
$query = database('app')->prepare('SELECT author, body, created_at FROM comments WHERE mode = ? ORDER BY id DESC LIMIT 50');
$query->execute([$mode]);
$comments = $query->fetchAll();
page_start('Compte de la victime', 'victime', $mode);
mode_tabs($mode, 'connexion');
?>
<div class="page-heading heading-row"><div><p class="eyebrow">ÉTAPE 3/4 · VICTIME</p><h1>Alice est connectée</h1></div><form action="<?= e(app_route('/' . $mode . '/deconnexion')) ?>" method="post"><?= csrf_field() ?><button class="secondary" type="submit">Déconnexion</button></form></div>
<section class="card compact-profile"><dl><dt>Compte</dt><dd><?= e($user['name']) ?> · <span data-demo-email><?= e($user['email']) ?></span></dd><dt>Code de démonstration</dt><dd><code data-demo-code><?= e($user['private_code']) ?></code></dd></dl>
    <p class="execution-status" data-xss-resultat aria-live="polite">En attente du clic sur le lien du commentaire.</p>
    <details class="session-details"><summary>Observer le cookie de session</summary><pre class="cookie-readout" data-cookie-name="<?= e(MODES[$mode]['cookie']) ?>">Lecture…</pre></details>
</section>
<section class="section"><div class="section-heading"><h2>Mur</h2><a class="button secondary" href="<?= e(app_route('/' . $mode . '/deposer')) ?>">Ajouter un commentaire</a></div>
    <div class="comments">
    <?php if (!$comments): ?><div class="empty">Aucun commentaire. <a href="<?= e(app_route('/' . $mode . '/deposer', ['exemple' => '1'])) ?>">Publier l’exemple</a>.</div><?php endif; ?>
    <?php foreach ($comments as $comment): ?>
        <article class="card comment"><div class="comment-heading"><strong><?= e($comment['author']) ?></strong><span>Commentaire enregistré</span></div><div class="comment-body"><?php
            if (MODES[$mode]['escape']) {
                // CORRECTION : cette donnée est insérée dans du texte HTML, donc échappement HTML.
                echo htmlspecialchars($comment['body'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } else {
                // FAILLE VOLONTAIRE DU TP : le navigateur interprète la donnée comme du HTML/JS.
                echo $comment['body'];
            }
        ?></div></article>
    <?php endforeach; ?>
    </div>
</section>
<?php page_end(); ?>
