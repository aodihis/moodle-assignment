<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/../../packages/api-contract/php', __DIR__ . '/../../packages/db/src', __DIR__ . '/../../packages/logger/src']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules(['@PER-CS' => true, 'declare_strict_types' => true, 'no_unused_imports' => true])
    ->setFinder($finder);
