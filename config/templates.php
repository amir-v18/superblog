<?php

/*
 * The templates the code knows about, keyed by immutable templates.seed_key values.
 *
 * Only what the code needs lives here: which template is preselected, which theme belongs to it,
 * which views render its site and the description shown in the "Nytt magasin" modal. The name lives
 * in the database, where admins can rename it; 'name' below is only used when TemplateSeeder creates
 * a missing row.
 *
 * The order of 'list' is the order of the cards in the "Nytt magasin" modal.
 */

return [

    // Preselected in the "Nytt magasin" modal. If it is missing or inactive, the first active template is chosen.
    'default' => 'template-modern',

    'list' => [

        'template-modern' => [
            'name' => 'Modern magasin',
            'description' => 'Stor huvudartikel med bild, mest läst och ljusa kort. Lugnt och luftigt.',
            // A name from Theme::NAMES, or null for none. It draws the template's thumbnail, is saved as a new
            // magazine's starting theme and is shown for a magazine that has no saved theme.
            'theme' => 'bondebladet',
            // The folder of the site's views (home.blade.php and so on).
            'site' => 'templates.news',
            // The view of one article page.
            'article_view' => 'templates.news.article',
            // The layout around one inner page (Om oss, Kontakt, Integritetspolicy), the same as the article page's.
            'page_layout' => 'layouts.public',
        ],

        'template-classic' => [
            'name' => 'Klassisk tidning',
            'description' => 'Nyhetsblad med spalter, dubbla linjer, titelblock och retroannonser.',
            'theme' => 'budbararen',
            'site' => 'templates.classic',
            'article_view' => 'templates.classic.article',
            'page_layout' => 'templates.classic.layout',
        ],

        'template-rutor' => [
            'name' => 'Rutor',
            'description' => 'Rutnät med stor huvudartikel, nyhetsband i färg och mest läst i ett mörkt band.',
            'theme' => 'neutral',
            'site' => 'templates.rutor',
            'article_view' => 'templates.rutor.article',
            'page_layout' => 'templates.rutor.layout',
        ],

        'template-aventyr' => [
            'name' => 'Äventyr',
            'description' => 'Omslag i full bredd, höga artikelkort och mest läst bredvid en stor bild.',
            'theme' => 'skog',
            'site' => 'templates.aventyr',
            'article_view' => 'templates.aventyr.article',
            'page_layout' => 'templates.aventyr.layout',
        ],

        'template-inredning' => [
            'name' => 'Inredning',
            'description' => 'Lugnt magasin med centrerad huvudartikel, numrerade artiklar och mest läst i ett mörkt band.',
            'theme' => 'papper',
            'site' => 'templates.inredning',
            'article_view' => 'templates.inredning.article',
            'page_layout' => 'templates.inredning.layout',
        ],

    ],

];
