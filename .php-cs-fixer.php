<?php

$finder = (new PhpCsFixer\Finder())->in(['core', 'installer', 'panel', 'public', 'tests', 'tools'])->notPath('migrations')->exclude(['assets', 'media']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        'declare_strict_types' => true,
        'concat_space' => ['spacing' => 'one'],
        'yoda_style' => false,
        'phpdoc_align' => ['align' => 'left'],
        'phpdoc_to_comment' => false,
        'global_namespace_import' => false,
        'native_function_invocation' => false,
        'single_line_throw' => false,
        'phpdoc_summary' => false,
        'blank_line_after_opening_tag' => true,
        'nullable_type_declaration_for_default_null_value' => true,
        'method_argument_space' => ['on_multiline' => 'ignore'],
        'types_spaces' => ['space' => 'none'],
        'fully_qualified_strict_types' => false,
        'phpdoc_separation' => true,
        'ordered_imports' => ['imports_order' => ['class', 'function', 'const']],
    ])
    ->setCacheFile('.php-cs-fixer.cache')
    ->setFinder($finder);
