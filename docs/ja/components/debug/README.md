# Debug

[English](../../../components/debug/README.md) | 日本語

WordPress の開発環境に、デバッグツールバーとエラーページを追加するコンポーネントです。クエリ、メモリ、実行時間、キャッシュ、メールなどの情報をリクエストごとに収集し、ページの下部に表示します。

> [!WARNING]
> **このコンポーネントは開発環境専用です。**
>
> - **本番環境では使用しないでください。** `wp_get_environment_type() === 'production'` の場合は自動的に無効になります。
> - 収集データにはリクエストヘッダー、POST パラメータ、データベースクエリ等の**機密情報が含まれる可能性**があります。パスワードやトークン等の既知のキーは自動的にマスクされますが、すべての機密情報が対象になるわけではありません。
> - `ipWhitelist` と `roleWhitelist` で、使用できる利用者を制限してください。
> - ステージング環境では `enabled: false` をデフォルトとし、必要な場合だけ有効にすることを推奨します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| WordPress プラグインとして使用する | [DebugPlugin](../../plugins/debug-plugin.md) |
| DI コンテナに登録し、ツールバーを表示する | このページの[ツールバーを表示する](#ツールバーを表示する) |
| 表示できる IP アドレスとロールを制限する | このページの[設定する](#設定する) |
| クロージャの実行時間を計測する | このページの[クロージャの実行時間を計測する](#クロージャの実行時間を計測する) |
| 例外、`wp_die()`、リダイレクトの表示を調べる | [エラーページ](error-pages.md) |
| 収集されるデータを調べる、独自のデータを収集する | [データコレクター](collectors.md) |
| 独自のパネルを追加する、Debug Bar の拡張を表示する | [ツールバー](toolbar.md) |
| ログと PHP エラーをツールバーに表示する | [Logger との連携](logger.md) |
| コンパイラーパスとクラスを調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/debug
```

PHP 8.2 以降と WordPress 7.2 以降が必要です。次のパッケージは、対応する機能を使用する場合に追加します。

| パッケージ | 機能 |
|---|---|
| `wppack/dependency-injection` | DI コンテナへの登録と、`#[AsDataCollector]`、`#[AsPanelRenderer]` の検出 |
| `wppack/logger` | [ログと PHP エラーの表示](logger.md) |
| `wppack/database` | データベースクエリの収集 |
| `wppack/cache` | キャッシュ操作の収集 |
| `wppack/http-foundation` | `HttpException` のステータスコードを、エラーページの HTTP ステータスに使用する |
| `psr/log` | `ExceptionHandler` と `WpDieHandler` の内部エラーをログに出力する |

## ツールバーを表示する

[DebugPlugin](../../plugins/debug-plugin.md) を有効にすると、次の登録はすべて自動で行われます。独自に組み込む場合は、DI コンテナに登録します。

```php
use WPPack\Component\Debug\DebugConfig;
use WPPack\Component\Debug\DependencyInjection\DebugServiceProvider;
use WPPack\Component\Debug\DependencyInjection\InjectContainerSnapshotPass;
use WPPack\Component\Debug\DependencyInjection\RegisterDataCollectorsPass;
use WPPack\Component\Debug\DependencyInjection\RegisterPanelRenderersPass;
use WPPack\Component\Debug\ErrorHandler\ExceptionHandler;
use WPPack\Component\Debug\Toolbar\ToolbarSubscriber;
use WPPack\Component\DependencyInjection\ContainerBuilder;

$builder = new ContainerBuilder();
$builder->addServiceProvider(new DebugServiceProvider());

// DebugServiceProvider が登録する DebugConfig はデフォルト値（無効）なので上書きする
$builder->register(DebugConfig::class)
    ->setArgument('$enabled', true)
    ->setArgument('$showToolbar', true);

$builder->addCompilerPass(new RegisterDataCollectorsPass());
$builder->addCompilerPass(new RegisterPanelRenderersPass());
$builder->addCompilerPass(new InjectContainerSnapshotPass());
$container = $builder->compile();

// フックとハンドラーの登録は明示的に行う
$container->get(ToolbarSubscriber::class)->register();
$container->get(ExceptionHandler::class)->register();
```

ツールバーは `wp_footer` と `admin_footer` の優先度 9999 で出力されます。CSS と JavaScript はインラインで出力するため、アセットの配置は不要です。

## 設定する

`DebugConfig` の引数で設定します。

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `enabled` | `bool` | `false` | デバッグ機能を有効にする |
| `showToolbar` | `bool` | `false` | ツールバーを表示する |
| `ipWhitelist` | `list<string>` | `['127.0.0.1', '::1']` | 使用を許可する IP アドレス |
| `roleWhitelist` | `list<string>` | `['administrator']` | 使用を許可するロール。空の配列を指定すると、ロールを確認しない |

各機能は、次のメソッドが `true` を返す場合に有効になります。

| メソッド | `true` を返す条件 | 対象 |
|---|---|---|
| `isEnabled()` | `enabled` が `true` で、`WP_DEBUG` が `false` に定義されておらず、`wp_get_environment_type()` が `production` ではない | 下の 2 つの前提条件 |
| `isAccessAllowed()` | `isEnabled()` に加えて、IP アドレスとロールが許可されている | エラーページ |
| `shouldShowToolbar()` | `isAccessAllowed()` に加えて、`showToolbar` が `true` で、Ajax、cron、REST API のリクエストではない | ツールバーとリダイレクトの中間ページ |

`isAllowedIp($ip)` と `isAllowedRole()` で、IP アドレスとロールの条件を個別に確認できます。

## クロージャの実行時間を計測する

`Profiler` の `profile()` は、クロージャを実行して時間を計測し、クロージャの戻り値を返します。第3引数でカテゴリを指定できます（デフォルト: `default`）。

```php
use WPPack\Component\Debug\Profiler\Profiler;
use WPPack\Component\Stopwatch\Stopwatch;

$profiler = new Profiler(new Stopwatch());

$result = $profiler->profile('order.create', function () use ($profiler, $data) {
    // 入れ子にできる
    $user = $profiler->profile('order.user_lookup', fn () => findUser($data['user_id']));

    return $profiler->profile('order.save', fn () => saveOrder($user, $data));
});

// 計測結果を取得する
$events = $profiler->getStopwatch()->getEvents();
```

開始と停止を個別に指定する場合は、[Stopwatch](../stopwatch/README.md) を使用します。
