<?php

declare(strict_types=1);

namespace App;

final class Application
{
    /**
     * @param list<string> $arguments
     */
    public function run(array $arguments): int
    {
        $command = $arguments[1] ?? 'help';

        return match ($command) {
            'hello' => $this->hello($arguments[2] ?? 'world'),
            'version', '--version', '-V' => $this->version(),
            'help', '--help', '-h' => $this->help(),
            default => $this->unknownCommand($command),
        };
    }

    private function hello(string $name): int
    {
        fwrite(STDOUT, sprintf("Hello, %s!%s", $name, PHP_EOL));

        return 0;
    }

    private function version(): int
    {
        fwrite(STDOUT, "static-php-app 0.1.0" . PHP_EOL);

        return 0;
    }

    private function help(): int
    {
        fwrite(STDOUT, <<<'TEXT'
static-php-app

Usage:
  app <command> [arguments]

Commands:
  hello [name]  Print a greeting
  version       Print the application version
  help          Show this help

TEXT);

        return 0;
    }

    private function unknownCommand(string $command): int
    {
        fwrite(STDERR, sprintf("Unknown command: %s%s", $command, PHP_EOL));
        fwrite(STDERR, "Run `app help` to see available commands." . PHP_EOL);

        return 1;
    }
}
