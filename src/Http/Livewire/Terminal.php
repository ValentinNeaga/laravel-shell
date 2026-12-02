<?php

namespace Jakyeru\LaravelShell\Http\Livewire;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Jakyeru\LaravelShell\LaravelShellServiceProvider;
use Jakyeru\LaravelShell\Rules\CommandRule;
use Jakyeru\LaravelShell\Support\CommandRunner;
use Livewire\Attributes\Async;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Throwable;

#[Layout('laravel-shell::layouts.app')]
class Terminal extends Component
{
    /**
     * The most completions returned at once.
     */
    protected const int MAX_COMPLETIONS = 500;

    /**
     * Authorize every request.
     */
    public function boot(): void
    {
        abort_unless(Gate::allows(LaravelShellServiceProvider::GATE), 403);
    }

    /**
     * Render the component.
     */
    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View|\Illuminate\Contracts\Foundation\Application
    {
        return view('laravel-shell::livewire.terminal', [
            'settings' => $this->settings(),
        ]);
    }

    /**
     * Run a command, streaming its output to the given tab.
     *
     * @param  array{directory?: string, previous?: string|null, cols?: int, rows?: int}  $context
     * @return array{directory: string, exitCode: int|null, notices: array<string>, error?: string}
     */
    #[Async]
    #[Renderless]
    public function runCommand(string $tab, string $command, array $context = []): array
    {
        $this->ensureValidTab($tab);

        $command = trim($command);
        $directory = $this->resolveDirectory($context['directory'] ?? null);

        if ($directory === null) {
            return $this->failed(base_path(), __('The current directory no longer exists. Returned to the application root.'));
        }

        $runner = $this->runner($tab);

        if (! $runner->tracksDirectory() && ($command === 'cd' || Str::startsWith($command, 'cd '))) {
            return $this->changeDirectory($directory, trim(substr($command, 2)));
        }

        if ($command === 'cd') {
            $command = 'cd ' . escapeshellarg(base_path());
        }

        $validator = validator(['command' => $command], [
            'command' => ['required', new CommandRule],
        ]);

        if ($validator->fails()) {
            return $this->failed($directory, $validator->errors()->first());
        }

        $result = $runner->run($command, $directory, function (string $output) use ($tab) {
            $this->stream(content: base64_encode($output), name: 'laravel-shell.' . $tab);
        }, $this->environment($context));

        return [
            'directory' => $result['directory'] ?? $directory,
            'exitCode' => $result['exitCode'],
            'notices' => $result['notices'],
        ];
    }

    /**
     * Stop the command running in the given tab.
     */
    #[Async]
    #[Renderless]
    public function cancelCommand(string $tab): void
    {
        $this->ensureValidTab($tab);

        $this->runner($tab)->cancel();
    }

    /**
     * Get completions for the last word of the given line.
     *
     * @return array<string>
     */
    #[Async]
    #[Renderless]
    public function complete(string $directory, string $line): array
    {
        $directory = $this->resolveDirectory($directory) ?? base_path();

        if (preg_match('/^\s*(?:php\s+)?artisan\s+([\w:-]*)$/', $line, $matches)) {
            return $this->artisanCompletions($matches[1]);
        }

        preg_match('/(?:\\\\.|[^\s\\\\])*$/', $line, $matches);

        return $this->pathCompletions($directory, $matches[0] ?? '');
    }

    /**
     * Get the artisan commands starting with the given text.
     *
     * @return array<string>
     */
    protected function artisanCompletions(string $prefix): array
    {
        try {
            $commands = Artisan::all();
        } catch (Throwable) {
            return [];
        }

        $names = [];

        foreach ($commands as $name => $command) {
            if (! $command->isHidden() && str_starts_with($name, $prefix)) {
                $names[] = $name;
            }
        }

        sort($names);

        return array_slice($names, 0, self::MAX_COMPLETIONS);
    }

    /**
     * Get the files and directories matching the given path.
     *
     * @return array<string>
     */
    protected function pathCompletions(string $directory, string $word): array
    {
        $path = preg_replace('/\\\\(.)/', '$1', $word);
        $slash = strrpos($path, '/');
        $parent = $slash === false ? '' : substr($path, 0, $slash + 1);
        $prefix = $slash === false ? $path : substr($path, $slash + 1);

        $base = match (true) {
            $parent === '' => $directory,
            str_starts_with($parent, '~/') => rtrim((string) getenv('HOME'), '/') . substr($parent, 1),
            $this->isAbsolutePath($parent) => $parent,
            default => $directory . '/' . $parent,
        };

        $entries = is_dir($base) ? @scandir($base) : false;

        if (! $entries) {
            return [];
        }

        $completions = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || ! str_starts_with($entry, $prefix)) {
                continue;
            }

            if (str_starts_with($entry, '.') && ! str_starts_with($prefix, '.')) {
                continue;
            }

            $completions[] = $this->escapePath($parent . $entry) . (is_dir($base . '/' . $entry) ? '/' : '');

            if (count($completions) >= self::MAX_COMPLETIONS) {
                break;
            }
        }

        sort($completions);

        return $completions;
    }

    /**
     * Escape the characters the shell treats specially.
     */
    protected function escapePath(string $path): string
    {
        return preg_replace('/([\s\'"\\\\$`!&;|()<>*?#{}\[\]])/', '\\\\$1', $path);
    }

    /**
     * Get the environment variables for a command.
     *
     * @param  array{previous?: string|null, cols?: int, rows?: int}  $context
     * @return array<string, string>
     */
    protected function environment(array $context): array
    {
        $env = [
            'TERM' => 'xterm-256color',
            'COLORTERM' => 'truecolor',
            'COLUMNS' => (string) max(20, min(1000, (int) ($context['cols'] ?? 80))),
            'LINES' => (string) max(5, min(1000, (int) ($context['rows'] ?? 24))),
        ];

        if (config('laravel-shell.force_colors', true)) {
            $env['FORCE_COLOR'] = '1';
            $env['CLICOLOR_FORCE'] = '1';
        }

        // An empty value keeps "cd -" from using the server's own previous directory.
        $env['OLDPWD'] = $this->resolveDirectory($context['previous'] ?? null) ?? '';

        return $env;
    }

    /**
     * Change the directory, for shells that cannot report it.
     *
     * @return array{directory: string, exitCode: int|null, notices: array<string>, error?: string}
     */
    protected function changeDirectory(string $current, string $target): array
    {
        $target = trim($target, " \t\"'");

        if ($target === '') {
            $target = base_path();
        } elseif (! $this->isAbsolutePath($target)) {
            $target = $current . '/' . $target;
        }

        if (! is_dir($target)) {
            return $this->failed($current, __('Directory does not exist.'));
        }

        if (PHP_OS_FAMILY !== 'Windows' && ! is_executable($target)) {
            return $this->failed($current, __('Permission denied.'));
        }

        return ['directory' => $this->resolveDirectory($target), 'exitCode' => 0, 'notices' => []];
    }

    /**
     * Get a failed command result.
     *
     * @return array{directory: string, exitCode: int, notices: array<string>, error: string}
     */
    protected function failed(string $directory, string $error): array
    {
        return ['directory' => $directory, 'exitCode' => 1, 'notices' => [], 'error' => $error];
    }

    /**
     * Get the full path of an existing directory.
     */
    protected function resolveDirectory(mixed $directory): ?string
    {
        if (! is_string($directory) || $directory === '' || ! is_dir($directory)) {
            return null;
        }

        return str_replace('\\', '/', realpath($directory));
    }

    /**
     * Abort unless the tab id is valid.
     */
    protected function ensureValidTab(string $tab): void
    {
        abort_unless(preg_match('/^[a-z0-9]{1,16}$/', $tab) === 1, 422);
    }

    /**
     * Get the command runner for the given tab.
     */
    protected function runner(string $tab): CommandRunner
    {
        return new CommandRunner(session()->getId() . '|' . $this->getId() . '|' . $tab);
    }

    /**
     * Get the settings passed to the terminal script.
     *
     * @return array<string, mixed>
     */
    protected function settings(): array
    {
        $terminal = config('laravel-shell.terminal', []);
        $colors = $terminal['colors'] ?? [];

        if (isset($colors['selection']) && ! isset($colors['selectionBackground'])) {
            $colors['selectionBackground'] = $colors['selection'];
        }

        unset($colors['selection']);

        return [
            'directory' => $this->resolveDirectory(base_path()),
            'prompt' => $terminal['prompt'] ?? '$ ',
            'startup' => array_map('stripcslashes', $terminal['startup'] ?? []),
            'interactiveWarning' => (bool) ($terminal['showInteractiveWarning'] ?? true),
            'canCancel' => CommandRunner::canCancel(),
            'colors' => $colors,
            'font' => [
                'family' => $terminal['font']['family'] ?? '"Cascadia Code", "JetBrains Mono", "Fira Code", Menlo, Consolas, "Liberation Mono", monospace',
                'size' => (int) ($terminal['font']['size'] ?? 14),
                'weight' => (string) ($terminal['font']['weight'] ?? 'normal'),
                'weightBold' => (string) ($terminal['font']['weightBold'] ?? 'bold'),
                'lineHeight' => (float) ($terminal['font']['lineHeight'] ?? 1.2),
            ],
            'cursor' => [
                'style' => $terminal['cursor']['style'] ?? 'block',
                'blink' => (bool) ($terminal['cursor']['blink'] ?? $terminal['cursorBlink'] ?? true),
            ],
            'scrollback' => (int) ($terminal['scrollback'] ?? 10000),
            'copyOnSelect' => (bool) ($terminal['copyOnSelect'] ?? false),
            'webgl' => (bool) ($terminal['webgl'] ?? true),
            'messages' => [
                'interactiveWarning' => __('Interactive commands are not supported.'),
                'cannotCancel' => __('Commands cannot be stopped on this server.'),
                'requestFailed' => __('The command could not be sent to the server.'),
                'pasteTitle' => __('Paste multiple lines?'),
                'pasteBody' => __('These :count lines will run as one script.'),
                'paste' => __('Paste'),
                'cancel' => __('Cancel'),
                'copy' => __('Copy'),
                'selectAll' => __('Select all'),
                'clear' => __('Clear'),
                'find' => __('Find'),
                'newTab' => __('New tab'),
                'closeTab' => __('Close tab'),
                'noResults' => __('No results'),
                'more' => __('…and :count more'),
            ],
        ];
    }

    /**
     * Determine if the given path is absolute.
     */
    protected function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('#^[a-zA-Z]:[\\\\/]#', $path) === 1;
    }
}
