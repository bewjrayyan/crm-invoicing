<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

final class MigrationStatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $legacyPath = (string) config('legacy.path');

        return response()->json([
            'application' => 'MediaCreative Modernization',
            'runtime' => [
                'framework' => 'Laravel',
                'version' => app()->version(),
                'php' => PHP_VERSION,
            ],
            'legacy' => [
                'framework' => 'CodeIgniter',
                'version' => $this->legacyVersion($legacyPath),
                'detected' => is_file($legacyPath.'/system/core/CodeIgniter.php'),
                'mode' => 'reference-only',
            ],
            'database' => [
                'connection' => (string) config('legacy.database.connection'),
                'read_only' => (bool) config('legacy.database.read_only'),
                'configured' => filled(config('database.connections.legacy.database')),
            ],
        ]);
    }

    private function legacyVersion(string $legacyPath): ?string
    {
        $codeIgniter = $legacyPath.'/system/core/CodeIgniter.php';

        if (! is_readable($codeIgniter)) {
            return null;
        }

        $contents = file_get_contents($codeIgniter);

        if ($contents === false || preg_match("/CI_VERSION\s*=\s*'([^']+)'/", $contents, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
