<?php

declare(strict_types=1);

namespace CarthageSoftware\ToolChainBenchmarks\Setup;

use CarthageSoftware\ToolChainBenchmarks\Support\Output;
use Psl\Filesystem;
use Psl\Shell;
use Psl\Str;

/**
 * Steps that make an installed tool package ready to benchmark.
 */
final readonly class PostInstall
{
    /**
     * The phan_helpers release built for the `phan-helpers` install.
     */
    private const string PHAN_HELPERS_REF = 'v1.0.0';

    /**
     * @param non-empty-string $toolDir
     * @param non-empty-string $phpBinary
     */
    public static function run(string $name, string $version, string $toolDir, string $phpBinary): void
    {
        match ($name) {
            // PHPStan loads its Turbo extension whenever it ships next to the phar; without it, this
            // install benchmarks PHPStan as it runs without Turbo.
            'phpstan' => self::removeDirectory($toolDir . '/vendor/phpstan/phpstan/turbo-ext'),
            // The shim downloads the native binary on its first run.
            'pun' => Shell\execute($phpBinary, [$toolDir . '/vendor/bin/pun', '--version'], $toolDir),
            'mago' => version_compare($version, '1.10.0', '>=')
                ? Shell\execute($toolDir . '/vendor/bin/mago', ['--version'], $toolDir)
                : Shell\execute('composer', ['mago:install-binary', '--no-interaction'], $toolDir),
            default => null,
        };
    }

    /**
     * Build the phan_helpers extension for the benchmark PHP into <tool>/ext/phan_helpers.so.
     *
     * A failed build leaves Phan + Helpers unavailable, so the benchmark skips it.
     *
     * @param non-empty-string $phpBinary
     */
    public static function buildPhanHelpers(string $toolDir, string $phpBinary): void
    {
        $phpDir = Filesystem\get_directory($phpBinary);
        $source = $toolDir . '/phan_helpers';

        try {
            Output::withSpinner(
                Str\format('Building phan_helpers %s', self::PHAN_HELPERS_REF),
                static function () use ($toolDir, $source, $phpDir): void {
                    // libtool leaves symlinks that point into the tree, which Filesystem\delete_directory() trips on.
                    Shell\execute('rm', ['-rf', $source]);
                    Shell\execute('git', [
                        'clone',
                        '--quiet',
                        '--depth=1',
                        '--branch=' . self::PHAN_HELPERS_REF,
                        'https://github.com/phan/phan_helpers.git',
                        $source,
                    ]);
                    Shell\execute($phpDir . '/phpize', [], $source);
                    Shell\execute($source . '/configure', ['--with-php-config=' . $phpDir . '/php-config'], $source);
                    Shell\execute('make', [], $source);

                    Filesystem\create_directory($toolDir . '/ext');
                    Filesystem\copy($source . '/modules/phan_helpers.so', $toolDir . '/ext/phan_helpers.so', true);
                },
                '  ',
            );
        } catch (Shell\Exception\FailedExecutionException $e) {
            Output::error(Str\format(
                'Failed to build phan_helpers, Phan + Helpers will be skipped: %s',
                $e->getErrorOutput(),
            ));
        }
    }

    private static function removeDirectory(string $directory): void
    {
        if (Filesystem\is_directory($directory)) {
            Filesystem\delete_directory($directory, true);
        }
    }
}
