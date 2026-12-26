# Console

[English](../../../components/console/README.md) | 日本語

WP-CLI のコマンドをクラスとして作成するコンポーネントです。引数とオプションを `configure()` で定義し、処理を `execute()` に実装します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| コマンドを作成する | このページの[コマンドを作成する](#コマンドを作成する) |
| コマンドを WP-CLI に登録する | このページの[コマンドを登録する](#コマンドを登録する) |
| 引数、オプション、終了コードを定義する | [入力と出力](input-output.md) |
| メッセージ、表、進捗を表示する、入力を求める | [入力と出力](input-output.md#出力) |
| コマンドをテストする | このページの[テストする](#テストする) |

## インストール

```bash
composer require wppack/console
```

WP-CLI（`wp-cli/wp-cli` ^2.11）も依存パッケージとしてインストールされます。DI コンテナに登録する場合は、`wppack/dependency-injection` も追加します。

## コマンドを作成する

`AbstractCommand` を継承し、`#[AsCommand]` アトリビュートを付けます。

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

[登録](#コマンドを登録する)したコマンドは、`wp` に続けて名前を指定して実行します。

```bash
wp myapp generate-report content --format=table --include-drafts
```

### `#[AsCommand]` のパラメータ

| パラメータ | 型 | デフォルト | 説明 |
|-----------|-----|-----------|------|
| `name` | `string` | *(必須)* | コマンド名（`wp` に続く部分） |
| `description` | `string` | `''` | `wp help` の短い説明 |
| `usage` | `string` | `''` | `wp help` の詳しい説明 |

`wp help` に表示される引数とオプションの説明は、`configure()` の定義から生成されます。

## コマンドを登録する

### DI コンテナで登録する

`#[AsCommand]` を付けたサービスを `RegisterCommandsPass` が検出し、`CommandRegistry` に追加します。

```php
use WPPack\Component\Console\DependencyInjection\CommandServiceProvider;
use WPPack\Component\Console\DependencyInjection\RegisterCommandsPass;

// CommandRegistry を登録
$builder->addServiceProvider(new CommandServiceProvider());

// コマンドを DI コンテナに登録
$builder->register(GenerateReportCommand::class)->autowire();

// CompilerPass を追加
$builder->addCompilerPass(new RegisterCommandsPass());
```

コマンドは、コンテナが `CommandRegistry` を生成するときに WP-CLI へ登録されます。プラグインの `boot()` で取得してください。

```php
use WPPack\Component\Console\CommandRegistry;
use WPPack\Component\DependencyInjection\Container;

public function boot(Container $container): void
{
    $container->get(CommandRegistry::class);
}
```

複数のプラグインが `RegisterCommandsPass` を追加しても、コマンドは一度だけ登録されます。

`console.command` タグ（`RegisterCommandsPass::TAG`）を付けたサービスも登録の対象になります。コマンド名は `#[AsCommand]` から読み取るため、タグを使用する場合もアトリビュートは必要です。アトリビュートがない場合は、登録時に `LogicException` がスローされます。

```php
$builder->register(GenerateReportCommand::class)
    ->autowire()
    ->addTag('console.command');
```

### DI コンテナを使用しない場合

`CommandRegistry` に追加し、`register()` を呼び出します。

```php
use WPPack\Component\Console\CommandRegistry;

$registry = new CommandRegistry();
$registry->add(new GenerateReportCommand());
$registry->register(); // 追加したすべてのコマンドを WP_CLI::add_command() で登録する
```

`register()` の後に `add()` を呼び出すと、`LogicException` がスローされます。WP-CLI 以外の環境では、`register()` は何も行いません。

### 登録から実行までの流れ

```mermaid
flowchart TB
    pass["RegisterCommandsPass<br/>#[AsCommand] を付けたサービスを検出する"] --> registry["CommandRegistry::register()"]
    registry --> add["WP_CLI::add_command()"]
    add --> runner["CommandRunner<br/>WpCliInput と OutputStyle を生成する"]
    runner --> execute["AbstractCommand::execute()"]
```

`WP_CLI::add_command()` で直接登録した既存のコマンドも、これまでどおり使用できます。

## テストする

`ArrayInput` と `BufferedOutput` を使用すると、WP-CLI なしでコマンドをテストできます。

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

`ArrayInput` は `configure()` の定義を参照しません。デフォルト値は補われず、渡していない引数やオプションを取得すると `InvalidArgumentException` がスローされます。`execute()` で取得する値は、すべて `arguments` と `options` で渡してください。

`BufferedOutput` の `getBuffer()` は内容を返します。`fetch()` は内容を返した後、バッファを空にします。
