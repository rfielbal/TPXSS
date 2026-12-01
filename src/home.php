<?php page_start('TP XSS stockée'); ?>
<section class="hero hero-simple">
    <div><p class="eyebrow">TP BTS SIO · <?= hosted_mode() ? 'HÉBERGÉ' : 'LOCAL' ?></p>
        <h1>XSS stockée</h1>
        <p>Publie le lien, connecte Alice, clique dessus et observe le résultat.</p>
        <div class="actions"><a class="button light" href="<?= e(collector_route('/', ['mode' => 'vulnerable'])) ?>">Commencer le test</a></div>
    </div>
</section>
<section class="section">
    <div class="section-heading"><h2>Le test en 4 étapes</h2></div>
    <div class="steps">
        <article class="card"><span class="step">1</span><h3>Publier le lien</h3></article>
        <article class="card"><span class="step">2</span><h3>Connecter Alice</h3></article>
        <article class="card"><span class="step">3</span><h3>Cliquer sur le lien</h3></article>
        <article class="card"><span class="step">4</span><h3>Voir le résultat</h3></article>
    </div>
</section>
<section id="comparaison" class="section">
    <details>
        <summary>Comparer les protections</summary>
        <div class="mode-cards compact-modes">
        <?php foreach (MODES as $key => $settings): ?>
            <article class="card mode-card mode-<?= e($key) ?>"><span class="badge"><?= e($settings['label']) ?></span><p><?= e(mode_explanation($key)) ?></p><a class="text-link" href="<?= e(collector_route('/', ['mode' => $key])) ?>">Tester</a></article>
        <?php endforeach; ?>
        </div>
    </details>
</section>
<?php page_end(); ?>
