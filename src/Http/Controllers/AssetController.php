<?php

namespace Jakyeru\LaravelShell\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssetController extends Controller
{
    /**
     * The assets that may be served.
     *
     * @var array<string, array{string, string}>
     */
    protected static array $assets = [
        'xterm.css' => ['css/xterm.css', 'text/css'],
        'xterm.js' => ['js/xterm.js', 'application/javascript'],
        'terminal.css' => ['css/terminal.css', 'text/css'],
        'terminal.js' => ['js/terminal.js', 'application/javascript'],
    ];

    /**
     * Get the URL of an asset, versioned by its last change.
     */
    public static function url(string $asset): string
    {
        return route('laravel-shell.assets.serve', [
            'asset' => $asset,
            'v' => substr(md5((string) @filemtime(static::path($asset))), 0, 8),
        ]);
    }

    /**
     * Serve the asset.
     */
    public function serve(Request $request, string $asset): BinaryFileResponse
    {
        abort_unless(isset(static::$assets[$asset]), 404);

        return response()->file(static::path($asset), [
            'Content-Type' => static::$assets[$asset][1],
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * Get the full path of an asset.
     */
    protected static function path(string $asset): string
    {
        return __DIR__ . '/../../resources/' . static::$assets[$asset][0];
    }
}
