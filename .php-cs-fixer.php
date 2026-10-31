<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->notPath('templates/')
    // wp-build (@wordpress/build) output of plugin admin screens.
    ->notPath('#^Plugin/[^/]+/build/#')
    ->notPath('node_modules/')
    ->notPath('Debug/src/Toolbar/Panel/ToolbarIcons.php')
    ->notPath('Mime/src/MimeTypeMap.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS2.0' => true,
        '@PER-CS2.0:risky' => true,
        'declare_strict_types' => true,
        'ordered_imports' => [
            'imports_order' => ['class', 'function', 'const'],
            'sort_algorithm' => 'alpha',
        ],
        'header_comment' => [
            'header' => <<<'EOF'
This file is part of the WPPack package.

(c) Tsuyoshi Tsurushima

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
EOF,
            'comment_type' => 'comment',
            'location' => 'after_open',
            'separate' => 'both',
        ],
    ])
    ->setFinder($finder);
