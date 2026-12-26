# Console input and output

English | [日本語](../../ja/components/console/input-output.md)

How to define the arguments and options of a command, and how to write output. See [Console](README.md) for creating and registering commands.

## Arguments

Define positional arguments with `InputArgument` and read them with `$input->getArgument()`.

```php
// Required argument
$definition->addArgument(new InputArgument('file', InputArgument::REQUIRED, 'CSV file path'));

// Optional argument (with a default value)
$definition->addArgument(new InputArgument('format', InputArgument::OPTIONAL, 'Output format', 'json'));

// Array argument (takes all remaining arguments)
$definition->addArgument(new InputArgument('files', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Files'));
```

- A default value on a `REQUIRED` argument throws an `InvalidArgumentException`.
- Adding a required argument after an optional one, or any argument after an array argument, throws a `LogicException`.

## Options

Define named options with `InputOption` and read them with `$input->getOption()`.

```php
// Flag (--verbose)
$definition->addOption(new InputOption('verbose', InputOption::VALUE_NONE, 'Verbose output'));

// The option itself is required (--format=csv)
$definition->addOption(new InputOption('format', InputOption::VALUE_REQUIRED, 'Output format'));

// The option can be omitted (--role=editor). The default value is used if it is
$definition->addOption(new InputOption('role', InputOption::VALUE_OPTIONAL, 'User role', 'subscriber'));
```

The value of a flag (`VALUE_NONE`) is `true` if it is given and `false` if it is not. A default value on a flag throws an `InvalidArgumentException`.

## Exit codes

The return value of `execute()` is the exit code.

```php
return self::SUCCESS; // 0 — success
return self::FAILURE; // 1 — general error
return self::INVALID; // 2 — invalid input
```

If the command returns a value other than 0, the process ends with that exit code through `WP_CLI::halt()`.

## Output

Write output with the methods of the `OutputStyle` passed to `execute()`. Under WP-CLI, they call `WP_CLI::success()` and so on. For any other output (such as `BufferedOutput` for tests), they write in the format shown in the comments.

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

### Progress

```php
$progress = $output->progress(count($items), 'Importing');

foreach ($items as $item) {
    $this->process($item);
    $progress->advance();
}

$progress->finish();
```

### Asking for input

```php
$confirmed = $output->confirm('Continue?', true);
$name = $output->ask('Enter name:', 'default');
```
