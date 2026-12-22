# Console component

English | [日本語](../../ja/components/console/README.md)

**Package:** `wppack/console`
**Namespace:** `WPPack\Component\Console\`
**Category:** Substrate (Runtime)

The Console component is a framework for writing type-safe WP-CLI commands with a `configure()` + `execute()` pattern modeled on Symfony Console. With the DI container, a compiler pass finds and registers command classes that have the `#[AsCommand]` attribute.

## Installation

```bash
composer require wppack/console
```

## Features

- **`configure()` + `execute()` pattern** — separates argument/option definitions from the logic
- **Type-safe input and output** — typed access through `InputInterface` / `OutputStyle`
- **Generated WP-CLI synopsis** — builds the definition for `wp help` from `InputDefinition`
- **DI registration** — `RegisterCommandsPass` registers services that have `#[AsCommand]` in `CommandRegistry`
- **Testability** — unit-test commands with `ArrayInput` + `BufferedOutput`
- **Rich output** — output helpers such as success/error/warning/table/progress

## Basic concepts

### Before (plain WordPress)

```php
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('myplugin import-users', function ($args, $assoc_args) {
        $file = $args[0] ?? WP_CLI::error('Please provide a CSV file path.');
        $role = $assoc_args['role'] ?? 'subscriber';

        WP_CLI::log('Starting user import...');
        // ... import logic ...
        WP_CLI::success("Imported users.");
    });
}
```

### After (WPPack)

```php
use WPPack\Component\Console\AbstractCommand;
use WPPack\Component\Console\Attribute\AsCommand;
use WPPack\Component\Console\Input\InputArgument;
use WPPack\Component\Console\Input\InputDefinition;
use WPPack\Component\Console\Input\InputInterface;
use WPPack\Component\Console\Input\InputOption;
use WPPack\Component\Console\Output\OutputStyle;

#[AsCommand(name: 'myplugin import-users', description: 'Import users from CSV')]
final class ImportUsersCommand extends AbstractCommand
{
    public function __construct(
        private readonly UserRepository $userRepo,
    ) {}

    protected function configure(InputDefinition $definition): void
    {
        $definition
            ->addArgument(new InputArgument('file', InputArgument::REQUIRED, 'CSV file path'))
            ->addOption(new InputOption('role', InputOption::VALUE_OPTIONAL, 'Default role', 'subscriber'))
            ->addOption(new InputOption('skip-email', InputOption::VALUE_NONE, 'Skip welcome emails'));
    }

    protected function execute(InputInterface $input, OutputStyle $output): int
    {
        $file = $input->getArgument('file');
        $output->info("Importing from {$file}...");

        $rows = $this->parseCsv($file);
        $progress = $output->progress(count($rows));

        foreach ($rows as $row) {
            $this->userRepo->create($row, $input->getOption('role'));
            $progress->advance();
        }

        $progress->finish();
        $output->success(sprintf('Imported %d users.', count($rows)));
        return self::SUCCESS;
    }
}
```

## Quick start

### Creating a command

1. Extend `AbstractCommand` and add the `#[AsCommand]` attribute
2. Define the arguments and options in `configure()`
3. Implement the logic in `execute()`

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

### `#[AsCommand]` parameters

| Parameter | Type | Default | Description |
|-----------|-----|-----------|------|
| `name` | `string` | *(required)* | Command name (the part after `wp`) |
| `description` | `string` | `''` | Short description in `wp help` |
| `usage` | `string` | `''` | Long description in `wp help` |

### Defining arguments

Define positional arguments with `InputArgument`:

```php
// Required argument
$definition->addArgument(new InputArgument('file', InputArgument::REQUIRED, 'CSV file path'));

// Optional argument (with a default value)
$definition->addArgument(new InputArgument('format', InputArgument::OPTIONAL, 'Output format', 'json'));

// Array argument (takes all remaining arguments)
$definition->addArgument(new InputArgument('files', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Files'));
```

### Defining options

Define named options with `InputOption`:

```php
// Flag (--verbose)
$definition->addOption(new InputOption('verbose', InputOption::VALUE_NONE, 'Verbose output'));

// The option itself is required (--format=csv)
$definition->addOption(new InputOption('format', InputOption::VALUE_REQUIRED, 'Output format'));

// The option can be omitted (--role=editor). The default value is used if it is
$definition->addOption(new InputOption('role', InputOption::VALUE_OPTIONAL, 'User role', 'subscriber'));
```

`InputArgument::REQUIRED` arguments and `InputOption::VALUE_NONE` flags cannot have a default value (`InvalidArgumentException`). Adding a required argument after an optional one, or any argument after an array argument, throws a `LogicException`. The value of a flag is `true` if it is given and `false` if it is not.

### Exit codes

```php
return self::SUCCESS; // 0 — success
return self::FAILURE; // 1 — general error
return self::INVALID; // 2 — invalid input
```

If the command returns a value other than 0, the process ends with that exit code through `WP_CLI::halt()`.

## Output methods

`OutputStyle` provides rich output helpers. Under WP-CLI, it delegates to `WP_CLI::success()` and so on. For any other `OutputInterface` (such as `BufferedOutput` for tests), it writes in the format shown in the comments.

```php
$output->info('Informational message');     // [INFO] text (no prefix under WP-CLI)
$output->success('Success message');         // [SUCCESS] text
$output->warning('Warning message');         // [WARNING] text
$output->error('Error message');             // [ERROR] text (ends the process under WP-CLI)
$output->line('Plain text');                 // No formatting
$output->newLine();                          // Blank line
```

### Tables

```php
$output->table(
    ['ID', 'Name', 'Email'],
    [
        ['1', 'Alice', 'alice@example.com'],
        ['2', 'Bob', 'bob@example.com'],
    ],
);
```

### Progress bar

```php
$progress = $output->progress(count($items), 'Importing');

foreach ($items as $item) {
    $this->process($item);
    $progress->advance();
}

$progress->finish();
```

### Interactive input

```php
$confirmed = $output->confirm('Continue?', true);
$name = $output->ask('Enter name:', 'default');
```

## DI integration

### Automatic registration

`RegisterCommandsPass` finds commands that have the `#[AsCommand]` attribute and registers them in `CommandRegistry`.

```php
use WPPack\Component\Console\DependencyInjection\CommandServiceProvider;
use WPPack\Component\Console\DependencyInjection\RegisterCommandsPass;

// Register CommandRegistry
$builder->addServiceProvider(new CommandServiceProvider());

// Register the command in the DI container
$builder->register(ImportUsersCommand::class)->autowire();

// Add the compiler pass
$builder->addCompilerPass(new RegisterCommandsPass());
```

The commands are registered with WP-CLI when the container creates `CommandRegistry`. Get it in the `boot()` method of your plugin:

```php
use WPPack\Component\Console\CommandRegistry;
use WPPack\Component\DependencyInjection\Container;

public function boot(Container $container): void
{
    $container->get(CommandRegistry::class);
}
```

> [!WARNING]
> Add `RegisterCommandsPass` to a container only once. If it runs twice, a `LogicException` is thrown when `CommandRegistry` is created.

### Tag-based registration

Commands with the `console.command` tag (`RegisterCommandsPass::TAG`) are registered too. The command name is read from `#[AsCommand]`, so the attribute is required even when you use the tag. Without the attribute, a `LogicException` is thrown on registration:

```php
$builder->register(ImportUsersCommand::class)
    ->autowire()
    ->addTag('console.command');
```

### Manual registration

Without DI, you can use `CommandRegistry` directly:

```php
use WPPack\Component\Console\CommandRegistry;

$registry = new CommandRegistry();
$registry->add(new ImportUsersCommand($userRepo));
$registry->register(); // Calls WP_CLI::add_command() for every command
```

Calling `add()` after `register()` throws a `LogicException`.

## Testing

With `ArrayInput` and `BufferedOutput`, you can test commands without WP-CLI:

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

`ArrayInput` does not look at the definitions in `configure()`. It does not fill in default values, and reading an argument or option you did not pass throws an `InvalidArgumentException`. Pass every value that `execute()` reads in `arguments` / `options`. On `BufferedOutput`, `getBuffer()` returns the contents, and `fetch()` returns the contents and then empties the buffer.

## Architecture

```
AsCommand attribute → RegisterCommandsPass auto-detect → CommandRegistry.add()
                                                                  ↓
                                                             register()
                                                                  ↓
                                                      WP_CLI::add_command()
                                                                  ↓
                                                      CommandRunner(__invoke)
                                                                  ↓
                                                Build WpCliInput + OutputStyle
                                                                  ↓
                                                    AbstractCommand::execute()
```

### WP-CLI compatibility

- **Additive integration**: `CommandRegistry::register()` only calls `WP_CLI::add_command()` internally. It does not replace any WP-CLI mechanism
- **Coexists with existing commands**: commands registered directly with `WP_CLI::add_command()` keep working
- **`wp help` support**: `InputDefinition::toSynopsis()` generates the WP-CLI synopsis format
- **Without WP-CLI**: `CommandRegistry::register()` checks `class_exists('WP_CLI')` and causes no error

## Usage

```bash
# Run the commands
wp myplugin import-users /path/to/users.csv --skip-email --role=editor
wp myapp generate-report content --format=table --include-drafts
```

## When to use this component

**Good fit:**
- Importing and exporting data
- Database maintenance tasks
- Deployment automation
- Content migration
- Batch processing
- Site setup and configuration

**Consider alternatives:**
- Simple one-off scripts → calling `WP_CLI::add_command()` directly is enough
- Tasks better suited to an admin screen → Admin component

## Dependencies

### Required
- **WP-CLI** (`wp-cli/wp-cli` ^2.11) — installed as a Composer dependency

### Recommended
- **DependencyInjection component** — finds and registers commands automatically
