# モノレポの構造

[English](../../architecture/monorepo.md) | 日本語

WPPack のすべてのパッケージは、1 つのリポジトリ（[wppack-io/wppack](https://github.com/wppack-io/wppack)）で開発します。各パッケージは、splitsh-lite で読み取り専用のリポジトリに分割して公開し、ユーザーは Composer で個別にインストールします。

## ディレクトリ構成

```
wppack/
├── src/
│   ├── Component/
│   │   ├── Messenger/
│   │   │   ├── composer.json
│   │   │   ├── src/
│   │   │   ├── tests/
│   │   │   └── Bridge/            # 外部サービス・ライブラリ別の実装
│   │   │       └── Sqs/           # 独立したパッケージ（wppack/sqs-messenger）
│   │   │           ├── composer.json
│   │   │           ├── src/
│   │   │           └── tests/
│   │   └── ...
│   ├── Plugin/                    # WordPress プラグイン
│   │   ├── AmazonMailerPlugin/
│   │   │   ├── composer.json
│   │   │   ├── wppack-amazon-mailer.php   # プラグインのメインファイル
│   │   │   ├── src/
│   │   │   └── tests/
│   │   └── ...
│   └── MuPlugin/                  # must-use プラグイン
├── tests/                         # 共通のブートストラップとテスト支援（テスト本体は各パッケージの tests/）
├── docs/                          # 英語のドキュメント
│   ├── architecture/
│   ├── components/
│   ├── guides/
│   ├── plugins/
│   └── ja/                        # 日本語のドキュメント（wordpress/ などは日本語のみ）
├── bin/                           # テスト用サービス、テストの並列実行、翻訳更新のスクリプト
├── docker/                        # テスト用サービスの Dockerfile と設定
├── web/                           # ローカル開発用の WordPress
├── composer.json                  # ルートの composer.json
├── package.json                   # 管理画面のスクリプトのビルド（npm workspaces）
├── .github/
│   ├── dependabot.yml             # 依存関係の更新
│   └── workflows/
│       ├── ci.yml                 # PHPStan、コードスタイル、テスト
│       └── verify-lockfile.yml    # actions.lock の検証
└── ...
```

英語と日本語のドキュメントは、`docs/plugins/x.md` と `docs/ja/plugins/x.md` のように、同じ相対パスに配置します。

## Composer の設定

### ルートの composer.json

全パッケージの autoload と、開発用の依存を定義します（抜粋）。

```json
{
    "name": "wppack/wppack",
    "type": "library",
    "require": {
        "php": "^8.2"
    },
    "autoload": {
        "psr-4": {
            "WPPack\\Component\\Messenger\\": "src/Component/Messenger/src/",
            "WPPack\\Component\\Scheduler\\": "src/Component/Scheduler/src/",
            "WPPack\\Plugin\\S3StoragePlugin\\": "src/Plugin/S3StoragePlugin/src/"
        }
    },
    "replace": {
        "wppack/messenger": "self.version",
        "wppack/scheduler": "self.version",
        "wppack/s3-storage-plugin": "self.version"
    }
}
```

`replace` は、これらのパッケージをルートが提供することを Composer に伝えます。そのため、リポジトリ内のパッケージを個別にインストールする必要がなく、`wppack/scheduler` から `wppack/messenger` のようなパッケージ間の依存も、リポジトリ内のソースで解決されます。

### パッケージの composer.json

分割して公開したパッケージを、ユーザーがインストールするときに使用する設定です（抜粋）。

```json
{
    "name": "wppack/messenger",
    "type": "library",
    "require": {
        "php": "^8.2",
        "psr/log": "^3.0",
        "wppack/serializer": "^1.0",
        "wppack/site": "^1.0"
    },
    "autoload": {
        "psr-4": {
            "WPPack\\Component\\Messenger\\": "src/"
        }
    }
}
```

パッケージ間の依存は、[依存関係のルール](overview.md#依存関係のルール)に従います。

## 開発の流れ

長期ブランチは `1.x` だけです。Pull Request は、分割先のリポジトリではなく、このリポジトリに送信します。

1. `1.x` から作業ブランチを作成する
2. 変更を実装し、テストする
3. `1.x` への Pull Request を作成する。CI が静的解析、コードスタイルの確認、テストを実行する
4. `1.x` にマージする

```bash
vendor/bin/phpunit                              # 全パッケージのテスト
vendor/bin/phpstan analyse                      # 静的解析（level 8）
vendor/bin/php-cs-fixer fix --dry-run --diff    # コードスタイル
```

テストの詳細は[テスト](testing.md)を参照してください。

## 分割公開とリリース

splitsh-lite は、モノレポのディレクトリを独立した Git リポジトリとして分割します。

| ディレクトリ | パッケージ |
|---|---|
| `src/Component/Messenger/` | `wppack/messenger` |
| `src/Component/Messenger/Bridge/Sqs/` | `wppack/sqs-messenger` |
| `src/Plugin/S3StoragePlugin/` | `wppack/s3-storage-plugin` |

分割公開を自動的に実行するワークフローは、まだありません。また、安定版はまだリリースしていません。リリースの手順は次のとおりです。

1. `1.x` ブランチに、`v1.0.0` のような `vX.Y.Z` 形式の署名付きタグを作成する。機能の追加ではマイナーバージョン、修正だけの場合はパッチバージョンを上げる
2. 各パッケージのリポジトリに、同じタグを作成する
3. Packagist が新しいバージョンを自動的に検出する

公開したタグは、変更、削除しません。誤りがある場合は、新しいバージョンをリリースします。
