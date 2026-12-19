<?php

// To support running PHP CS Fixer via PHAR file (e.g. in GitHub Actions)
require_once __DIR__ . '/vendor/netgen/coding-standard/lib/PhpCsFixer/Config.php';

return (new Netgen\CodingStandard\PhpCsFixer\Config())
    // The 5.0 line supports PHP 8.3: keep mb_str_functions from rewriting calls
    // into functions that exist only on PHP 8.4 and later (e.g. mb_trim)
    ->addRules(['mb_str_functions' => false])
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->in(['bundle', 'tests'])
            // Twig debug template for the legacy kernel, excluded from static analysis as well
            ->notPath('Templating/Twig/LegacyDebugTemplate.php')
    )
;
