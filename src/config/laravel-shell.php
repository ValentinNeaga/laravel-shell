<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Laravel Shell Enabled
    |--------------------------------------------------------------------------
    |
    | This option controls whether Laravel Shell is enabled or not.
    |
    */

    'enabled' => env('LARAVEL_SHELL_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Command Timeout
    |--------------------------------------------------------------------------
    |
    | The maximum number of seconds a command may run before it is stopped.
    | Set to 0 to disable the timeout.
    |
    */

    'timeout' => env('LARAVEL_SHELL_TIMEOUT', 60),

    /*
    |--------------------------------------------------------------------------
    | Maximum Output
    |--------------------------------------------------------------------------
    |
    | The maximum amount of output, in kilobytes, shown for a command.
    | Set to 0 to disable the limit.
    |
    */

    'max_output' => env('LARAVEL_SHELL_MAX_OUTPUT', 1024),

    /*
    |--------------------------------------------------------------------------
    | Shell
    |--------------------------------------------------------------------------
    |
    | The shell used to run commands. When empty, bash is used if available,
    | otherwise sh. On Windows, PowerShell is used.
    |
    */

    'shell' => env('LARAVEL_SHELL_SHELL'),

    /*
    |--------------------------------------------------------------------------
    | Route Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure the route that will be used to access Laravel
    | Shell.
    |
    | Access is controlled by the "viewLaravelShell" gate, which only allows
    | the "local" environment by default.
    |
    */

    'route' => [
        'prefix' => 'laravel-shell',
        'middleware' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Terminal Customization
    |--------------------------------------------------------------------------
    |
    | Here you may configure how the terminal will look.
    |
    */

    'terminal' => [
        'colors' => [
            'foreground' => '#eff0eb',
            'background' => '#282a36',
            'cursorAccent' => '#282a36',
            'selection' => '#97979b33',
            'black' => '#282a36',
            'brightBlack' => '#686868',
            'red' => '#890301',
            'brightRed' => '#ff5c57',
            'green' => '#5af78e',
            'brightGreen' => '#5af78e',
            'yellow' => '#f3f99d',
            'brightYellow' => '#f3f99d',
            'blue' => '#57c7ff',
            'brightBlue' => '#57c7ff',
            'magenta' => '#ff6ac1',
            'brightMagenta' => '#ff6ac1',
            'cyan' => '#9aedfe',
            'brightCyan' => '#9aedfe',
            'white' => '#f1f1f0',
            'brightWhite' => '#eff0eb',
        ],
        'startup' => [
            'Welcome to \x1b[34;1mLaravel Shell\x1b[0m \x1b[93;1mv' . \Jakyeru\LaravelShell\LaravelShellServiceProvider::VERSION . '\x1b[0m!',
            'Running Laravel \x1b[93;1mv' . Illuminate\Foundation\Application::VERSION . '\x1b[0m (PHP \x1b[93;1mv' . PHP_VERSION . '\x1b[0m)\r\n',
        ],
        'showInteractiveWarning' => true,
        'cursorBlink' => true,
        'prompt' => '$ ',
    ],

];
