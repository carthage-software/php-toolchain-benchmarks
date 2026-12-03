<?php

declare(strict_types=1);

use Boundwize\StructArmed\Analyser\ClassNode;
use Boundwize\StructArmed\Architecture;
use Boundwize\StructArmed\Rule\RuleInterface;
use Boundwize\StructArmed\Rule\RuleViolation;

// Mirrors Mago's `[[guard.structural.rules]]` `must-extend`: StructArmed has no built-in rule for it.
if (! class_exists('WordPressMustExtendRule', false)) {
    final readonly class WordPressMustExtendRule implements RuleInterface
    {
        public function __construct(
            private string $classNamePattern,
            private string $parent,
        ) {}

        public function appliesTo(ClassNode $classNode): bool
        {
            return $classNode->isClass() && preg_match($this->classNamePattern, $classNode->className) === 1;
        }

        public function evaluate(ClassNode $classNode): ?RuleViolation
        {
            if ($classNode->extends !== null && strcasecmp(ltrim($classNode->extends, '\\'), $this->parent) === 0) {
                return null;
            }

            return new RuleViolation(
                message: sprintf('Class [%s] must extend [%s]', $classNode->className, $this->parent),
                file: $classNode->file,
                line: $classNode->line,
                className: $classNode->className,
                layer: $classNode->layer,
            );
        }
    }
}

// Namespaces the global namespace may depend on, next to itself and PHP (Mago's `@global` perimeter rule).
$permitted = [
    'Requests' => 'WpOrg\\\\Requests',
    'PHPMailer' => 'PHPMailer\\\\PHPMailer',
    'SimplePie' => 'SimplePie',
    'Avifinfo' => 'Avifinfo',
    'PHPUnit' => 'PHPUnit',
    'PHPUnitPolyfills' => 'Yoast\\\\PHPUnitPolyfills',
];

// Namespaces PHP itself declares (Mago's `@native`).
$native = 'BcMath|Dba|Dom|FFI|FTP|IMAP|LDAP|Odbc|Pcntl|Pdo|PgSql|Random|Soap|Uri';

$architecture = Architecture::define()
    ->cacheDirectory('{{CACHE_DIR}}')
    // The Source layer pins the scanned paths; without it StructArmed scans every composer.json PSR-4 path.
    ->layer('Source', ['src/', 'tests/'])
    // Global-namespace code: everything scanned, minus the files that declare a namespace.
    ->layer('Global', ['src/', 'tests/'], [
        'src/wp-includes/Requests/src/',
        'src/wp-includes/PHPMailer/',
        'src/wp-includes/SimplePie/src/',
        'src/wp-includes/class-avif-info.php',
        'src/wp-includes/php-ai-client/src/',
        'src/wp-includes/php-ai-client/third-party/',
        'src/wp-includes/sodium_compat/namespaced/',
        'src/wp-includes/sodium_compat/lib/constants.php',
        'src/wp-includes/sodium_compat/lib/sodium_compat.php',
        'tests/phpstan/',
    ]);

foreach ($permitted as $layer => $namespace) {
    $architecture->layerPattern($layer, '/^' . $namespace . '\\\\/');
}

return $architecture
    // Every other namespace, PHP's own excepted: not permitted for the global namespace.
    ->layerPattern('Other', '/\\\\/', '/^(' . implode('|', $permitted) . '|' . $native . ')\\\\/i')
    ->ruleset([
        'Global' => ['Requests', 'PHPMailer', 'SimplePie', 'Avifinfo', 'PHPUnit', 'PHPUnitPolyfills'],
        // Bundled third-party libraries only depend on themselves and PHP.
        'Requests' => [],
        'PHPMailer' => [],
        'SimplePie' => [],
        'Avifinfo' => [],
    ])
    ->rule(
        'wordpress.rest_controllers_must_extend_base_controller',
        new WordPressMustExtendRule('/^WP_REST_.*_Controller$/', 'WP_REST_Controller'),
    )
    ->rule('wordpress.widgets_must_extend_base_widget', new WordPressMustExtendRule('/^WP_Widget_.*$/', 'WP_Widget'))
    ->rule(
        'wordpress.customize_controls_must_extend_base_control',
        new WordPressMustExtendRule('/^WP_Customize_.*_Control$/', 'WP_Customize_Control'),
    )
    ->rule(
        'wordpress.tests_must_extend_base_test_case',
        new WordPressMustExtendRule('/^Tests_.*$/', 'WP_UnitTestCase'),
    )
    ->skip([
        'src/js/',
    ]);
