<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'AI Image Transparency',
    'description' => 'EU AI Act image transparency: mark, manage and label AI-generated or AI-modified images in TYPO3. Runs standalone without theme_base or aa_starterkit.',
    'category' => 'be',
    'author' => 'David Kohr',
    'author_email' => '',
    'state' => 'beta',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '11.5.0-13.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
