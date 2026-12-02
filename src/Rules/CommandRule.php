<?php


namespace Jakyeru\LaravelShell\Rules;

use Illuminate\Contracts\Validation\Rule;

class CommandRule implements Rule
{
    /**
     *
     * The error message.
     *
     * @var string
     */
    private string $error_message = '';

    /**
     * The list of commands that are not allowed to be run.
     *
     * @var array<string>
     */
    private array $interactiveCommands = [
        'php artisan tinker',
        'php artisan serve',
        'php artisan queue:work',
        'php artisan queue:listen',
        'php artisan schedule:work',
    ];

    /**
     * Create a new rule.
     */
    public function __construct(protected bool $interactive = false)
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     */
    public function passes(mixed $attribute, mixed $value): bool
    {
        if (empty($value)) {
            $this->error_message = __('The command cannot be empty.');
            return false;
        }

        if ($this->interactive) {
            return true;
        }

        foreach ($this->interactiveCommands as $command) {
            if (str_contains($value, $command)) {
                $this->error_message = __('This command needs interactive mode, which this server does not support.');
                return false;
            }
        }

        return true;
    }

    /**
     * Get the validation error message.
     */
    public function message(): string
    {
        return $this->error_message;
    }
}