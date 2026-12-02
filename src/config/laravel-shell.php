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
    | Interactive Mode
    |--------------------------------------------------------------------------
    |
    | When the server allows it, commands run in a real terminal and can read
    | your input, so tinker, prompts and long-running commands such as
    | "php artisan reverb:start" work. Interactive commands have their own
    | timeout in seconds, where 0 means they run until you stop them.
    |
    */

    'interactive' => env('LARAVEL_SHELL_INTERACTIVE', true),

    'interactive_timeout' => env('LARAVEL_SHELL_INTERACTIVE_TIMEOUT', 0),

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
            'foreground' => '#d4d7dd',
            'background' => '#16181d',
            'cursor' => '#e2e5ea',
            'cursorAccent' => '#16181d',
            'selectionBackground' => '#6aaef044',
            'black' => '#1f2228',
            'red' => '#ef6f6c',
            'green' => '#a3d67b',
            'yellow' => '#e8c77d',
            'blue' => '#6aaef0',
            'magenta' => '#c98ff2',
            'cyan' => '#6fd6cf',
            'white' => '#d8dbe0',
            'brightBlack' => '#4a505a',
            'brightRed' => '#ff9590',
            'brightGreen' => '#c2ec9c',
            'brightYellow' => '#f6dca2',
            'brightBlue' => '#9ccbff',
            'brightMagenta' => '#e0b5ff',
            'brightCyan' => '#9ef0e8',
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
        'showInteractiveWarning' => true, // Print why commands can't take input when the terminal starts
        'prompt' => '$ ',
    ],

];
