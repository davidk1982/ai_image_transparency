<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'AI Image Transparency',
    'description' => 'EU AI Act image transparency: mark, manage and label AI-generated or AI-modified images in TYPO3. Runs standalone without theme_base or aa_starterkit.',
    'category' => 'be',
    'author' => 'David Kohr',
    'author_email' => 't3@davidkohr.de',
    'author_company' => 'David Kohr',
    'state' => 'stable',
    'version' => '13.4.1',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-13.4.99',
            'php' => '8.2.0-8.4.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'theme_base' => '',
        ],
    ],
];
