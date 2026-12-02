<?php

namespace Jakyeru\LaravelShell\Http\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Jakyeru\LaravelShell\LaravelShellServiceProvider;
use Jakyeru\LaravelShell\Rules\CommandRule;
use Jakyeru\LaravelShell\Support\CommandRunner;
use Livewire\Attributes\Async;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

class Terminal extends Component
{
    /**
     * The current directory.
     *
     * @var string
     */
    #[Locked]
    public string $currentDirectory;

    /**
     * Authorize every request.
     */
    public function boot(): void
    {
        abort_unless(Gate::allows(LaravelShellServiceProvider::GATE), 403);
    }

    /**
     * Mount the component.
     */
    #[Layout('laravel-shell::layouts.app')]
    public function mount(): void
    {
        $this->changeDirectory(base_path(), false);
    }

    /**
     * Render the component.
     */
    public function render(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View|\Illuminate\Contracts\Foundation\Application
    {
        return view('laravel-shell::livewire.terminal');
    }

    /**
     * Run a command.
     */
    public function runCommand(string $command): void
    {
        $command = trim($command);

        if (! is_dir($this->currentDirectory)) {
            $this->changeDirectory(base_path(), false);
            $this->dispatch('laravel-shell:terminal-output', [
                'output' => [__('The current directory no longer exists. Returned to the application root.')],
                'directory' => $this->currentDirectory,
            ]);
            return;
        }

        if ($command === 'cd' || Str::startsWith($command, 'cd ')) {
            $target = trim(substr($command, 2));
            $this->changeDirectory($target === '' ? base_path() : $target);
            return;
        }

        $validator = validator(['command' => $command], [
            'command' => ['required', new CommandRule],
        ]);

        if ($validator->fails()) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [$validator->errors()->first()]]);
            return;
        }

        if (! function_exists('proc_open')) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Laravel Shell needs the proc_open PHP function, which is disabled on this server.')]]);
            return;
        }

        $output = $this->runner()->run($command, $this->currentDirectory);

        $this->dispatch('laravel-shell:terminal-output', ['output' => $this->splitLines($output)]);
    }

    /**
     * Stop the running command.
     */
    #[Async]
    #[Renderless]
    public function cancelCommand(): void
    {
        $this->runner()->cancel();
    }

    /**
     * Get the command runner for this terminal.
     */
    protected function runner(): CommandRunner
    {
        return new CommandRunner(session()->getId() . '|' . $this->getId());
    }

    /**
     * Split the command output into lines.
     *
     * @return array<string>
     */
    protected function splitLines(string $output): array
    {
        $output = rtrim($output);

        if ($output === '') {
            return [];
        }

        return array_map('rtrim', preg_split('/\r?\n/', $output));
    }

    /**
     * Change the current directory.
     */
    protected function changeDirectory(string $directory, bool $dispatch = true): void
    {
        if (! $this->isAbsolutePath($directory) && isset($this->currentDirectory)) {
            $directory = $this->currentDirectory . '/' . $directory;
        }

        if (! is_dir($directory)) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Directory does not exist.')]]);
            return;
        }

        if (PHP_OS_FAMILY !== 'Windows' && ! is_executable($directory)) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Permission denied.')]]);
            return;
        }

        $this->currentDirectory = str_replace('\\', '/', realpath($directory));

        if ($dispatch) {
            $this->dispatch('laravel-shell:directory-change', ['directory' => $this->currentDirectory]);
        }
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
