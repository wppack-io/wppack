# Stopwatch

[English](../../../components/stopwatch/README.md) | 日本語

コードの実行時間とメモリ使用量を計測するコンポーネントです。名前を付けたタイマーを開始・停止し、結果をイベントとして取得します。

## インストール

```bash
composer require wppack/stopwatch
```

PHP 8.2 以降が必要です。

## 処理を計測する

```php
use WPPack\Component\Stopwatch\Stopwatch;

$stopwatch = new Stopwatch();

// タイマーを開始
$stopwatch->start('my_operation', 'app');

// ... 重い処理 ...

// タイマーを停止してイベントを取得
$event = $stopwatch->stop('my_operation');

echo $event->duration; // ミリ秒
echo $event->memory;   // バイト（停止時の memory_get_usage）
echo $event->category; // 'app'
```

## 複数の処理を計測する

複数のタイマーを同時に実行できます。

```php
$stopwatch->start('db_query', 'database');
$stopwatch->start('template', 'rendering');

$stopwatch->stop('db_query');
$stopwatch->stop('template');

// 完了したすべてのイベントを取得
$events = $stopwatch->getEvents();
```

## デバッグツールバーに表示する

`wppack/debug` の `StopwatchDataCollector` は、注入された `Stopwatch` の完了済みイベントを収集し、デバッグツールバーの Stopwatch パネルと Performance パネルに表示します。DI コンテナを使用する場合は、コンテナの `Stopwatch` サービスを注入して計測してください。`new` で生成した別の `Stopwatch` のイベントは表示されません。

同じパッケージの `Profiler` を使用すると、クロージャの実行時間を計測できます。使い方は [Debug](../debug/README.md#クロージャの実行時間を計測する) を参照してください。

## リファレンス

### Stopwatch

| メソッド | 説明 |
|---|---|
| `start(string $name, string $category = 'default'): void` | タイマーを開始する。同じ名前のタイマーが実行中の場合は、最初から計測し直す |
| `stop(string $name): StopwatchEvent` | タイマーを停止し、イベントを返す。開始していない場合は `\LogicException` がスローされる |
| `isStarted(string $name): bool` | タイマーが実行中かどうかを返す |
| `getEvent(string $name): StopwatchEvent` | 完了したイベントを返す。存在しない場合は `\LogicException` がスローされる |
| `getEvents(): array<string, StopwatchEvent>` | 完了したすべてのイベントを、タイマー名をキーとする配列で返す。同じ名前で複数回計測した場合は、最後の結果だけが含まれる |
| `reset(): void` | すべてのタイマーとイベントを削除する |

### StopwatchEvent

プロパティはすべて `readonly` です。

| プロパティ | 型 | 説明 |
|---|---|---|
| `name` | `string` | タイマー名 |
| `category` | `string` | カテゴリ |
| `duration` | `float` | 実行時間（ミリ秒） |
| `memory` | `int` | 停止時のメモリ使用量（バイト） |
| `startTime` | `float` | 開始時刻（ミリ秒、`hrtime()` の値） |
| `endTime` | `float` | 終了時刻（ミリ秒、`hrtime()` の値） |
