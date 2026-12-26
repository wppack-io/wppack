# Handler リファレンス

[English](../../../components/handler/reference.md) | 日本語

`run()` の処理の流れと、プロセッサの一覧です。使い方は [Handler](README.md) を参照してください。

## 処理の流れ

```mermaid
flowchart TB
    setup["環境を準備する<br/>（Lambda のディレクトリの作成など）"]
    request["Request を用意する<br/>（渡されない場合は createFromGlobals()）"]
    chain["プロセッサを順に実行する"]
    send["レスポンスを送信する"]
    server["$_SERVER を設定する"]
    kernel["Kernel::create($request)<br/>（wppack/kernel がある場合）"]
    path["ファイルパスを返す"]
    none["null を返す"]
    setup --> request --> chain
    chain -->|"Response"| send --> none
    chain -->|"false"| none
    chain -->|"PHP ファイル"| server --> kernel --> path
```

`run()` は WordPress を読み込む前に実行されます。

## プロセッサ

リクエストは、次の順序で処理されます。

| 順序 | プロセッサ | 役割 |
|---|---|---|
| 1 | `SecurityProcessor` | パスを検証し、不正なリクエストを拒否する |
| 2 | `MultisiteProcessor` | マルチサイトの URL を書き換える |
| 3 | `TrailingSlashProcessor` | ディレクトリへのリクエストを、末尾にスラッシュを付けた URL にリダイレクトする |
| 4 | `DirectoryProcessor` | ディレクトリをインデックスファイルに解決する |
| 5 | `StaticFileProcessor` | 静的ファイルを配信する |
| 6 | `PhpFileProcessor` | PHP ファイルへの直接のリクエストを処理する |
| 7 | `WordPressProcessor` | どれにも該当しない場合に、WordPress の `index.php` を使用する |

`StaticFileProcessor` は MIME タイプを拡張子から判定し、未知の拡張子の場合だけ、`finfo` で内容から判定します。

### 戻り値

プロセッサは `ProcessorInterface` を実装し、次のいずれかを返します。

| 戻り値 | 動作 |
|---|---|
| `Response` | レスポンスを送信し、処理を終了する |
| `Request` | 変更したリクエストを、次のプロセッサに渡す |
| `false` | レスポンスを送信せずに処理を終了し、サーバーに委譲する（PHP 内蔵サーバーによる静的ファイルの配信など） |
| `null` | 現在のリクエストのまま、次のプロセッサに進む |

### プロセッサを追加する

```php
use WPPack\Component\Handler\Configuration;
use WPPack\Component\Handler\Handler;
use WPPack\Component\Handler\Processor\ProcessorInterface;
use WPPack\Component\HttpFoundation\Request;
use WPPack\Component\HttpFoundation\Response;

class MaintenanceProcessor implements ProcessorInterface
{
    public function process(Request $request, Configuration $config): Request|Response|false|null
    {
        if (file_exists($config->get('web_root') . '/.maintenance')) {
            return new Response('メンテナンス中です', 503);
        }

        return null;
    }
}

$handler = new Handler($config);
$handler->addProcessor(new MaintenanceProcessor(), priority: 1);
```

`priority` は、0 から始まる挿入位置です。`0` は先頭、`1` は `SecurityProcessor` の直後です。デフォルトの `100` では、末尾（`WordPressProcessor` の後）に追加されます。

## パスの検証

`SecurityProcessor` は、次のリクエストに 403 を返します。

- ディレクトリトラバーサル（`../` と、そのエンコード済みの表記）を含むパス
- ヌルバイトまたは制御文字を含むパス
- Web ルートの外にあるファイル。Web ルート内に配置したシンボリックリンクは、リンク先が Web ルートの外でも許可される
- [`security.blocked_patterns`](README.md#設定) に一致するパス

## 依存パッケージ

| パッケージ | 用途 |
|---|---|
| `wppack/http-foundation` | `Request` と `Response` |
| `wppack/mime` | MIME タイプの判定 |
| `psr/log` | エラーの記録 |
| `wppack/kernel`（任意） | [Kernel との連携](README.md#kernel-との連携) |

## 関連ドキュメント

- [API リファレンス](../../../../src/Component/Handler/docs/API.md)
- [名前空間実行モデル](../../../../src/Component/Handler/docs/NAMESPACE_EXECUTION.md)
- [テスト](../../../../src/Component/Handler/docs/TESTING.md)
