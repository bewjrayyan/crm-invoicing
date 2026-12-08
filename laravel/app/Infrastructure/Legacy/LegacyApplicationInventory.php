<?php

namespace App\Infrastructure\Legacy;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;

final class LegacyApplicationInventory
{
    public function __construct(private readonly Filesystem $files) {}

    /**
     * @return array{
     *     framework: array{name: string, version: string|null},
     *     modules: list<string>,
     *     controllers: list<string>,
     *     models: list<string>,
     *     views: list<string>,
     *     services: list<string>,
     *     libraries: list<string>,
     *     helpers: list<string>,
     *     migrations: list<string>,
     *     routes: list<string>,
     *     configuration: list<string>,
     *     dependencies: array<string, string>
     * }
     */
    public function inspect(?string $legacyPath = null): array
    {
        $root = realpath($legacyPath ?? (string) config('legacy.path'));

        if ($root === false || ! is_dir($root.'/application')) {
            throw new RuntimeException('The configured legacy application path is not readable.');
        }

        return [
            'framework' => [
                'name' => 'CodeIgniter',
                'version' => $this->codeIgniterVersion($root),
            ],
            'modules' => $this->modules($root),
            'controllers' => $this->applicationAndModuleFiles($root, 'controllers'),
            'models' => $this->applicationAndModuleFiles($root, 'models'),
            'views' => $this->applicationAndModuleFiles($root, 'views'),
            'services' => $this->applicationAndModuleFiles($root, 'services'),
            'libraries' => $this->applicationAndModuleFiles($root, 'libraries'),
            'helpers' => $this->applicationAndModuleFiles($root, 'helpers'),
            'migrations' => $this->applicationAndModuleFiles($root, 'migrations'),
            'routes' => $this->matchingFiles($root, [
                'application/config/routes.php',
                'modules/*/config/routes.php',
            ]),
            'configuration' => $this->matchingFiles($root, [
                'application/config/*.php',
                'modules/*/config/*.php',
            ]),
            'dependencies' => $this->composerDependencies($root),
        ];
    }

    /**
     * @return list<string>
     */
    private function applicationAndModuleFiles(string $root, string $directory): array
    {
        $directories = [$root.'/application/'.$directory];

        foreach ($this->files->directories($root.'/modules') as $module) {
            $directories[] = $module.'/'.$directory;
        }

        return collect($directories)
            ->filter(fn (string $path): bool => is_dir($path))
            ->flatMap(fn (string $path): array => $this->files->allFiles($path))
            ->filter(fn (\SplFileInfo $file): bool => $file->getExtension() === 'php')
            ->map(fn (\SplFileInfo $file): string => str_replace($root.'/', '', $file->getPathname()))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function matchingFiles(string $root, array $patterns): array
    {
        return collect($patterns)
            ->flatMap(fn (string $pattern): array => $this->files->glob($root.'/'.$pattern))
            ->filter(fn (string $path): bool => is_file($path))
            ->map(fn (string $path): string => str_replace($root.'/', '', $path))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function modules(string $root): array
    {
        if (! is_dir($root.'/modules')) {
            return [];
        }

        return collect($this->files->directories($root.'/modules'))
            ->map(fn (string $directory): string => basename($directory))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function composerDependencies(string $root): array
    {
        $composerFile = $root.'/application/composer.json';

        if (! is_readable($composerFile)) {
            return [];
        }

        $composer = json_decode(
            $this->files->get($composerFile),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $dependencies = $composer['require'] ?? [];
        ksort($dependencies);

        return $dependencies;
    }

    private function codeIgniterVersion(string $root): ?string
    {
        $codeIgniter = $root.'/system/core/CodeIgniter.php';

        if (! is_readable($codeIgniter)) {
            return null;
        }

        $contents = $this->files->get($codeIgniter);

        return preg_match("/CI_VERSION\s*=\s*'([^']+)'/", $contents, $matches) === 1
            ? $matches[1]
            : null;
    }
}
