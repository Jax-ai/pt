<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Serves the service worker from the app (not public/) so each deploy stamps it with the build's version:
 * a new build installs a new worker, which pre-caches the new assets and drops the old caches.
 */
class ServiceWorkerController extends Controller
{
    /** Vite entry points the app shell needs before it can render offline. */
    private const ENTRIES = ['resources/css/app.css', 'resources/js/app.js'];

    public function __invoke(): Response
    {
        $script = (string) file_get_contents(resource_path('js/sw.js'));
        $manifestPath = public_path('build/manifest.json');
        $manifest = is_file($manifestPath) ? (array) json_decode((string) file_get_contents($manifestPath), true) : [];

        $body = strtr($script, [
            '__PT_VERSION__' => substr(md5($script.json_encode($manifest)), 0, 12),
            '[/* __PT_PRECACHE__ */]' => json_encode($this->precacheUrls($manifest), JSON_UNESCAPED_SLASHES),
        ]);

        return response($body, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    /**
     * Built files for the entry points and everything they import.
     *
     * @param  array<string, array{file?: string, css?: list<string>, imports?: list<string>}>  $manifest
     * @return list<string>
     */
    private function precacheUrls(array $manifest): array
    {
        $files = [];
        $pending = self::ENTRIES;
        $seen = [];

        while ($pending) {
            $key = array_shift($pending);
            if (isset($seen[$key]) || ! isset($manifest[$key])) {
                continue;
            }
            $seen[$key] = true;
            $chunk = $manifest[$key];
            if (isset($chunk['file'])) {
                $files[] = $chunk['file'];
            }
            array_push($files, ...($chunk['css'] ?? []));
            array_push($pending, ...($chunk['imports'] ?? []));
        }

        return array_values(array_unique(array_map(fn (string $file): string => '/build/'.$file, $files)));
    }
}
