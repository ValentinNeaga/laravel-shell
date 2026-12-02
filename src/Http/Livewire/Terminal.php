<?php

namespace Jakyeru\LaravelShell\Http\Livewire;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Jakyeru\LaravelShell\LaravelShellServiceProvider;
use Jakyeru\LaravelShell\Rules\CommandRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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

        chdir($this->currentDirectory);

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

        $output = [];

        exec($this->shellCommand($command) . ' 2>&1', $output);

        $output = array_map('rtrim', $output);

        $this->dispatch('laravel-shell:terminal-output', ['output' => array_values($output)]);
    }

    /**
     * Change the current directory.
     */
    protected function changeDirectory(string $directory, bool $dispatch = true): void
    {
        if (! is_dir($directory)) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Directory does not exist.')]]);
            return;
        }

        if (! @chdir($directory)) {
            $this->dispatch('laravel-shell:terminal-output', ['output' => [__('Permission denied.')]]);
            return;
        }

        $this->currentDirectory = str_replace('\\', '/', getcwd());

        if ($dispatch) {
            $this->dispatch('laravel-shell:directory-change', ['directory' => $this->currentDirectory]);
        }
    }

    /**
     * Create the shell command for the current operating system.
     **/
    protected function shellCommand(string $command): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return 'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe -Command ' . escapeshellarg($command);
        }

        return 'bash -c ' . escapeshellarg($command);
    }
}