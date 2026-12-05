<?php

declare(strict_types=1);

namespace CarthageSoftware\ToolChainBenchmarks\Configuration;

use Psl\Str;

/**
 * Resolved binary paths for all tools used in benchmark runs.
 */
final readonly class ToolPaths
{
    public const string OPCACHE_FLAGS = '-dopcache.enable=1 -dopcache.enable_cli=1 -dmemory_limit=-1';

    /**
     * @param non-empty-string $rootDir
     * @param non-empty-string $phpBinary
     */
    public function __construct(
        public string $rootDir,
        public string $phpBinary,
    ) {}

    /**
     * @param non-empty-string $rootDir
     */
    public static function resolve(string $rootDir, ?string $phpBinary = null): self
    {
        return new self($rootDir, $phpBinary !== null && $phpBinary !== '' ? $phpBinary : \PHP_BINARY);
    }

    /**
     * Get the path to a Composer-installed tool binary.
     *
     * @return non-empty-string
     */
    public function toolBin(ToolInstance $instance): string
    {
        return Str\format('%s/tools/%s/vendor/bin/%s', $this->rootDir, $instance->installSlug, match ($instance->tool) {
            Tool::PhpStanTurbo => 'phpstan',
            Tool::PhanHelpers => 'phan',
            default => $instance->tool->getPackageName(),
        });
    }

    /**
     * The native binary of a Mago or Pun install.
     *
     * @return non-empty-string
     */
    public function nativeBinaryFor(ToolInstance $instance): string
    {
        if ($instance->tool->getPackageName() === 'pun') {
            return $this->punBinaryFor($instance->installSlug);
        }

        return $this->magoBinaryFor($instance->installSlug);
    }

    /**
     * Resolve the native pun binary that the Composer shim downloads next to itself.
     *
     * @param non-empty-string $installSlug e.g. "pun-0.4.7"
     *
     * @return non-empty-string
     */
    public function punBinaryFor(string $installSlug): string
    {
        $version = Str\after($installSlug, 'pun-') ?? $installSlug;

        // TODO(azjezz): hardcoded platform, improve this later.
        return Str\format('%s/tools/%s/vendor/bin/pun-%s-aarch64-apple-darwin', $this->rootDir, $installSlug, $version);
    }

    /**
     * The phan_helpers extension built for a Phan install.
     *
     * @param non-empty-string $installSlug e.g. "phan-helpers-6.0.7"
     *
     * @return non-empty-string
     */
    public function phanHelpersExtensionFor(string $installSlug): string
    {
        return Str\format('%s/tools/%s/ext/phan_helpers.so', $this->rootDir, $installSlug);
    }

    /**
     * Resolve the native mago binary for a specific versioned install slug.
     *
     * @param non-empty-string $installSlug e.g. "mago-1.10.0"
     *
     * @return non-empty-string
     */
    public function magoBinaryFor(string $installSlug): string
    {
        $toolDir = Str\format('%s/tools/%s', $this->rootDir, $installSlug);
        $version = Str\after($installSlug, 'mago-') ?? $installSlug;

        // TODO(azjezz): hardcoded platform, improve this later.
        return Str\format(
            '%s/vendor/carthage-software/mago/composer/bin/%s/mago-%s-aarch64-apple-darwin/mago',
            $toolDir,
            $version,
            $version,
        );
    }
}
