<?php

return [
    // Nom affiché (titre des pages, Open Graph, expéditeur des mails)
    'name' => env('APP_NAME', 'Laravel'),
    // Description par défaut (meta description et Open Graph)
    'description' => env('SITE_DESCRIPTION', ''),
    // Signature « Fait avec (cœur) par DevMeb » en bas du pied de page ; SITE_CREDIT=false la retire
    'credit' => env('SITE_CREDIT', true) ? ['nom' => 'DevMeb', 'url' => 'https://devmeb.com'] : null,
];
