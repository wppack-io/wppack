# Console

English | [日本語](../../ja/components/console/README.md)

A component for writing WP-CLI commands as classes. Define the arguments and options in `configure()`, and implement the logic in `execute()`.

## Where to start

| Goal | Page |
|---|---|
| Create a command | [Creating a command](#creating-a-command) on this page |
| Register a command with WP-CLI | [Registering a command](#registering-a-command) on this page |
| Define arguments, options and exit codes | [Input and output](input-output.md) |
| Show messages, tables and progress, or ask for input | [Input and output](input-output.md#output) |
| Test a command | [Testing](#testing) on this page |

## Installation

```bash
composer require wppack/console
```

WP-CLI (`wp-cli/wp-cli` ^2.11) is installed as a dependency. To register commands in a DI container, also add `wppack/dependency-injection`.

## Creating a command

Extend `AbstractCommand` and add the `#[AsCommand]` attribute.

```php
use WPPack\Component\Console\AbstractCommand;
use WPPack\Component\Console\Attribute\AsCommand;
use WPPack\Component\Console\Input\InputArgument;
use WPPack\Component\Console\Input\InputDefinition;
use WPPack\Component\Console\Input\InputInterface;
use WPPack\Component\Console\Input\InputOption;
use WPPack\Component\Console\Output\OutputStyle;

#[AsCommand(name: 'myapp generate-report', description: 'Generate a site report')]
final class GenerateReportCommand extends AbstractCommand
{
    protected function configure(InputDefinition $definition): void
    {
        $definition
            ->addArgument(new InputArgument('type', InputArgument::REQUIRED, 'Report type'))
            ->addOption(new InputOption('format', InputOption::VALUE_OPTIONAL, 'Output format', 'table'))
            ->addOption(new InputOption('include-drafts', InputOption::VALUE_NONE, 'Include draft posts'));
    }

    protected function execute(InputInterface $input, OutputStyle $output): int
    {
        $type = $input->getArgument('type');
        $format = $input->getOption('format');
        $includeDrafts = $input->getOption('include-drafts');

        $output->info("Generating {$type} report...");

        // Build report data
        $headers = ['ID', 'Title', 'Status'];
        $rows = [
            ['1', 'Hello World', 'publish'],
            ['2', 'Draft Post', 'draft'],
        ];

        match ($format) {
            'table' => $output->table($headers, $rows),
            'json' => $output->line(json_encode(['headers' => $headers, 'rows' => $rows], JSON_PRETTY_PRINT)),
            default => $output->error("Unknown format: {$format}"),
        };

        $output->success('Report generated successfully!');
        return self::SUCCESS;
    }
}
```

After you [register](#registering-a-command) the command, run it with its name after `wp`.

```bash
wp myapp generate-report content --format=table --include-drafts
```

### `#[AsCommand]` parameters

| Parameter | Type | Default | Description |
|-----------|-----|-----------|------|
| `name` | `string` | *(required)* | Command name (the part after `wp`) |
| `description` | `string` | `''` | Short description in `wp help` |
| `usage` | `string` | `''` | Long description in `wp help` |

The arguments and options shown by `wp help` are generated from the definitions in `configure()`.

## Registering a command

### With the DI container

`RegisterCommandsPass` finds the services that have `#[AsCommand]` and adds them to `CommandRegistry`.

```php
use WPPack\Component\Console\DependencyInjection\CommandServiceProvider;
use WPPack\Component\Console\DependencyInjection\RegisterCommandsPass;

// Register CommandRegistry
$builder->addServiceProvider(new CommandServiceProvider());

// Register the command in the DI container
$builder->register(GenerateReportCommand::class)->autowire();

// Add the compiler pass
$builder->addCompilerPass(new RegisterCommandsPass());
```

The commands are registered with WP-CLI when the container creates `CommandRegistry`. Get it in the `boot()` method of your plugin.

```php
use WPPack\Component\Console\CommandRegistry;
use WPPack\Component\DependencyInjection\Container;

public function boot(Container $container): void
{
    $container->get(CommandRegistry::class);
}
```

Even if several plugins add `RegisterCommandsPass`, the commands are registered only once.

Services with the `console.command` tag (`RegisterCommandsPass::TAG`) are registered too. The command name is read from `#[AsCommand]`, so the attribute is required even with the tag. Without it, a `LogicException` is thrown on registration.

```php
$builder->register(GenerateReportCommand::class)
    ->autowire()
    ->addTag('console.command');
```

### Without a DI container

Add the command to `CommandRegistry` and call `register()`.

```php
use WPPack\Component\Console\CommandRegistry;

$registry = new CommandRegistry();
$registry->add(new GenerateReportCommand());
$registry->register(); // Registers all added commands with WP_CLI::add_command()
```

Calling `add()` after `register()` throws a `LogicException`. Outside WP-CLI, `register()` does nothing.

### From registration to execution

```mermaid
flowchart TB
    pass["RegisterCommandsPass<br/>finds the services with #[AsCommand]"] --> registry["CommandRegistry::register()"]
    registry --> add["WP_CLI::add_command()"]
    add --> runner["CommandRunner<br/>creates WpCliInput and OutputStyle"]
    runner --> execute["AbstractCommand::execute()"]
```

Existing commands that are registered directly with `WP_CLI::add_command()` keep working.

## Testing

With `ArrayInput` and `BufferedOutput`, you can test commands without WP-CLI.

```php
use PHPUnit\Framework\Attributes\Test;
use WPPack\Component\Console\AbstractCommand;
use WPPack\Component\Console\Attribute\AsCommand;
use WPPack\Component\Console\Input\ArrayInput;
use WPPack\Component\Console\Input\InputArgument;
use WPPack\Component\Console\Input\InputDefinition;
use WPPack\Component\Console\Input\InputInterface;
use WPPack\Component\Console\Output\BufferedOutput;
use WPPack\Component\Console\Output\OutputStyle;

#[Test]
public function greetingCommandOutputsMessage(): void
{
    $command = new #[AsCommand(name: 'test greet', description: 'Greet')] class extends AbstractCommand {
        protected function configure(InputDefinition $definition): void
        {
            $definition->addArgument(new InputArgument('name', InputArgument::REQUIRED, 'Name'));
        }

        protected function execute(InputInterface $input, OutputStyle $output): int
        {
            $output->success('Hello, ' . $input->getArgument('name') . '!');
            return self::SUCCESS;
        }
    };

    $input = new ArrayInput(arguments: ['name' => 'World']);
    $buffer = new BufferedOutput();
    $output = new OutputStyle($buffer);

    $exitCode = $command->run($input, $output);

    self::assertSame(AbstractCommand::SUCCESS, $exitCode);
    self::assertStringContainsString('Hello, World!', $buffer->getBuffer());
}
```

`ArrayInput` does not look at the definitions in `configure()`. It does not fill in default values, and reading an argument or option you did not pass throws an `InvalidArgumentException`. Pass every value that `execute()` reads in `arguments` and `options`.

On `BufferedOutput`, `getBuffer()` returns the contents. `fetch()` returns the contents and then empties the buffer.
