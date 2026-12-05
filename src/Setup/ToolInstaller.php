<?php

declare(strict_types=1);

namespace CarthageSoftware\ToolChainBenchmarks\Setup;

use CarthageSoftware\ToolChainBenchmarks\Configuration;
use CarthageSoftware\ToolChainBenchmarks\Configuration\Tool;
use CarthageSoftware\ToolChainBenchmarks\Configuration\ToolInstance;
use CarthageSoftware\ToolChainBenchmarks\Support\Output;
use Psl\File;
use Psl\Filesystem;
use Psl\Json;
use Psl\Shell;
use Psl\Str;
use Psl\Vec;

/**
 * Installs each tool version into its own isolated tools/<slug>/ directory,
 * preventing autoloader conflicts between the benchmark suite and the tools.
 */
final readonly class ToolInstaller
{
    /**
     * All tool packages to install.
     * Each entry: [package-short-name, composer-package, version].
     * Mago appears once per version — one install serves fmt + lint + analyze + guard.
     *
     * @var list<array{non-empty-string, non-empty-string, non-empty-string}>
     */
    private const array PACKAGES = [
        ['mago',          'carthage-software/mago',    '1.65.0'],
        ['mago',          'carthage-software/mago',    '1.56.0'],
        ['mago',          'carthage-software/mago',    '1.55.0'],
        ['pretty-php',    'lkrms/pretty-php',          '0.4.95'],
        ['php-cs-fixer',  'php-cs-fixer/shim',         '3.95.27'],
        ['phpcs',         'squizlabs/php_codesniffer', '4.0.4'],
        ['pun',           'shipfastlabs/pun',          '0.4.7'],
        ['phpstan',       'phpstan/phpstan',           '2.3.0'],
        ['phpstan-turbo', 'phpstan/phpstan',           '2.3.0'],
        ['psalm',         'vimeo/psalm',               '7.28.0'],
        ['phan',          'phan/phan',                 '6.0.7'],
        ['phan-helpers',  'phan/phan',                 '6.0.7'],
        ['deptrac',       'deptrac/deptrac',           '4.7.3'],
        ['structarmed',   'boundwize/structarmed',     '0.22.24'],
    ];

    /**
     * Plugins that need to be allowed per package.
     *
     * @var array<string, list<non-empty-string>>
     */
    private const array ALLOWED_PLUGINS = [
        'mago' => ['carthage-software/mago'],
        'phpstan' => ['phpstan/extension-installer'],
        'phpstan-turbo' => ['phpstan/extension-installer'],
    ];

    /**
     * @param non-empty-string $rootDir
     * @param non-empty-string $phpBinary The PHP that runs the benchmarks; native extensions are built for it.
     */
    public static function install(string $rootDir, string $phpBinary): bool
    {
        Output::section('Installing isolated tool packages');

        $toolsDir = $rootDir . '/tools';
        Filesystem\create_directory($toolsDir);

        foreach (self::PACKAGES as [$name, $package, $version]) {
            if (!self::installPackage($toolsDir, $name, $package, $version, $phpBinary)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns all tool instances, expanding Mago packages into four tools each.
     *
     * @return list<ToolInstance>
     */
    public static function allTools(): array
    {
        $instances = [];
        foreach (self::PACKAGES as [$name, $package, $version]) {
            $installSlug = Str\format('%s-%s', $name, $version);
            $tools = self::toolsForPackage($name);

            foreach ($tools as $tool) {
                $slug = Str\format('%s-%s', $tool->value, $version);
                $instances[] = new ToolInstance($tool, $version, $slug, $installSlug);
            }
        }

        return $instances;
    }

    /**
     * Returns unique tool instances for a given kind, deduplicating by tool+version.
     *
     * @return list<ToolInstance>
     */
    public static function allToolsOfKind(Configuration\ToolKind $kind): array
    {
        return Vec\filter(self::allTools(), static fn(ToolInstance $t): bool => $t->tool->getKind() === $kind);
    }

    /**
     * Get all Tool cases that belong to a given package name.
     *
     * @param non-empty-string $packageName
     *
     * @return list<Tool>
     */
    private static function toolsForPackage(string $packageName): array
    {
        return Vec\filter(Tool::cases(), static fn(Tool $t): bool => $t->getPackageName() === $packageName);
    }

    /**
     * @param non-empty-string $toolsDir
     * @param non-empty-string $phpBinary
     */
    private static function installPackage(
        string $toolsDir,
        string $name,
        string $package,
        string $version,
        string $phpBinary,
    ): bool {
        $toolDir = Str\format('%s/%s-%s', $toolsDir, $name, $version);
        Filesystem\create_directory($toolDir);

        $allowPlugins = [];
        foreach (self::ALLOWED_PLUGINS[$name] ?? [] as $plugin) {
            $allowPlugins[$plugin] = true;
        }

        $composerJson = Str\format('%s/composer.json', $toolDir);
        $composerContent = Json\encode([
            'require' => [
                $package => $version,
            ],
            'config' => [
                'allow-plugins' => $allowPlugins !== [] ? $allowPlugins : (object) [],
                'platform-check' => false,
            ],
        ], true);

        if (Filesystem\is_file($composerJson)) {
            Filesystem\delete_file($composerJson);
        }

        File\write($composerJson, $composerContent, File\WriteMode::MustCreate);

        $label = Str\format('%s %s', $name, $version);
        try {
            Output::withSpinner(
                Str\format('Installing %s', $label),
                static function () use ($toolDir, $name, $version, $phpBinary): void {
                    $args = ['install', '--no-interaction'];
                    if ($name === 'phan' || $name === 'phan-helpers') {
                        $args[] = '--ignore-platform-req=ext-tokenizer';
                    }

                    Shell\execute('composer', $args, $toolDir);

                    PostInstall::run($name, $version, $toolDir, $phpBinary);
                },
                '  ',
            );
        } catch (Shell\Exception\FailedExecutionException $e) {
            Output::error(Str\format('Failed to install %s: %s', $label, $e->getErrorOutput()));
            return false;
        }

        if ($name === 'phan-helpers') {
            PostInstall::buildPhanHelpers($toolDir, $phpBinary);
        }

        return true;
    }
}
