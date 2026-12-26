# Console の入力と出力

[English](../../../components/console/input-output.md) | 日本語

コマンドの引数とオプションの定義方法、出力方法を説明します。コマンドの作成と登録は [Console](README.md) を参照してください。

## 引数

位置引数は `InputArgument` で定義し、`$input->getArgument()` で取得します。

```php
// 必須引数
$definition->addArgument(new InputArgument('file', InputArgument::REQUIRED, 'CSV file path'));

// オプション引数（デフォルト値付き）
$definition->addArgument(new InputArgument('format', InputArgument::OPTIONAL, 'Output format', 'json'));

// 配列引数（残りの引数をすべて受け取る）
$definition->addArgument(new InputArgument('files', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Files'));
```

- `REQUIRED` の引数にデフォルト値を設定すると、`InvalidArgumentException` がスローされます。
- 任意の引数の後に必須の引数を追加するか、配列の引数の後に引数を追加すると、`LogicException` がスローされます。

## オプション

名前付きのオプションは `InputOption` で定義し、`$input->getOption()` で取得します。

```php
// フラグ（--verbose）
$definition->addOption(new InputOption('verbose', InputOption::VALUE_NONE, 'Verbose output'));

// オプション自体が必須（--format=csv）
$definition->addOption(new InputOption('format', InputOption::VALUE_REQUIRED, 'Output format'));

// 省略可能（--role=editor）。省略時はデフォルト値
$definition->addOption(new InputOption('role', InputOption::VALUE_OPTIONAL, 'User role', 'subscriber'));
```

フラグ（`VALUE_NONE`）の値は、指定すると `true`、省略すると `false` です。フラグにデフォルト値を設定すると、`InvalidArgumentException` がスローされます。

## 終了コード

`execute()` の戻り値が終了コードになります。

```php
return self::SUCCESS; // 0 — 正常終了
return self::FAILURE; // 1 — 一般的なエラー
return self::INVALID; // 2 — 無効な入力
```

0 以外を返すと、`WP_CLI::halt()` によって、その終了コードでプロセスが終了します。

## 出力

`execute()` に渡される `OutputStyle` のメソッドで出力します。WP-CLI では `WP_CLI::success()` などを呼び出します。それ以外の出力先（テスト用の `BufferedOutput` など）には、コメントに示す形式で書き込みます。

```php
$output->info('Informational message');     // [INFO] テキスト（WP-CLI時は接頭辞なし）
$output->success('Success message');         // [SUCCESS] テキスト
$output->warning('Warning message');         // [WARNING] テキスト
$output->error('Error message');             // [ERROR] テキスト（WP-CLI時はプロセス終了）
$output->line('Plain text');                 // フォーマットなし
$output->newLine();                          // 空行
```

### 表

```php
$output->table(
    ['ID', 'Name', 'Email'],
    [
        ['1', 'Alice', 'alice@example.com'],
        ['2', 'Bob', 'bob@example.com'],
    ],
);
```

### 進捗

```php
$progress = $output->progress(count($items), 'Importing');

foreach ($items as $item) {
    $this->process($item);
    $progress->advance();
}

$progress->finish();
```

### 入力を求める

```php
$confirmed = $output->confirm('Continue?', true);
$name = $output->ask('Enter name:', 'default');
```
