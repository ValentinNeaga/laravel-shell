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
    | Force Colors
    |--------------------------------------------------------------------------
    |
    | Ask commands to print colored output, as they would in a real terminal.
    |
    */

    'force_colors' => env('LARAVEL_SHELL_FORCE_COLORS', true),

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
            'foreground' => '#cacaca',
            'background' => '#171717',
            'cursor' => '#bbbbbb',
            'cursorAccent' => '#171717',
            'selectionBackground' => '#88888866',
            'black' => '#000000',
            'red' => '#ff615a',
            'green' => '#b1e969',
            'yellow' => '#ebd99c',
            'blue' => '#5da9f6',
            'magenta' => '#e86aff',
            'cyan' => '#82fff7',
            'white' => '#dedacf',
            'brightBlack' => '#313131',
            'brightRed' => '#f58c80',
            'brightGreen' => '#ddf88f',
            'brightYellow' => '#eee5b2',
            'brightBlue' => '#a5c7ff',
            'brightMagenta' => '#ddaaff',
            'brightCyan' => '#b7fff9',
            'brightWhite' => '#ffffff',
        ],
        'font' => [
            'family' => '"Cascadia Code", "JetBrains Mono", "Fira Code", Menlo, Consolas, "Liberation Mono", monospace',
            'size' => 14,
            'weight' => 'normal',
            'weightBold' => 'bold',
            'lineHeight' => 1.2,
        ],
        'cursor' => [
            'style' => 'block', // block, bar or underline
            'blink' => true,
        ],
        'scrollback' => 10000,
        'copyOnSelect' => false,
        'webgl' => true,
        'startup' => [
            'Welcome to \x1b[34;1mLaravel Shell\x1b[0m \x1b[93;1mv' . \Jakyeru\LaravelShell\LaravelShellServiceProvider::VERSION . '\x1b[0m!',
            'Running Laravel \x1b[93;1mv' . Illuminate\Foundation\Application::VERSION . '\x1b[0m (PHP \x1b[93;1mv' . PHP_VERSION . '\x1b[0m)\r\n',
        ],
        'showInteractiveWarning' => true,
        'prompt' => '$ ',
    ],

];
