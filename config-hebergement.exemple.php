<?php
declare(strict_types=1);

// Copiez ce fichier en config-hebergement.php, puis complétez l'utilisateur et le hash du mot de passe.
return [
    'public_url' => 'https://4719.s3.nuage-peda.fr/TPXSS/public/index.php',
    // Passez à true uniquement si un reverse proxy de confiance remplace X-Forwarded-Proto.
    'trust_proxy_https' => false,
    'access_user' => 'tp-bts-sio',
    'access_password_hash' => 'REMPLACER_PAR_UN_HASH_GENERE_AVEC_PHP',
];
