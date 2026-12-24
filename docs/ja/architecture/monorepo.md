# モノレポ構造

[English](../../architecture/monorepo.md) | 日本語

## 概要

WPPack はモノレポで管理され、各パッケージは splitsh-lite で読み取り専用の個別リポジトリに分割して公開します。開発はモノレポで行い、ユーザーは Composer で個別パッケージをインストールします。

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
│   │   ├── Scheduler/
│   │   │   ├── composer.json
│   │   │   └── src/
│   │   ├── Hook/
│   │   │   ├── composer.json
│   │   │   └── src/
│   │   └── ...
│   ├── Plugin/                    # WordPress プラグイン
│   │   ├── AmazonMailerPlugin/
│   │   │   ├── composer.json
│   │   │   ├── wppack-amazon-mailer.php   # プラグインのメインファイル
│   │   │   ├── src/
│   │   │   └── tests/
│   │   ├── S3StoragePlugin/
│   │   └── ...
│   └── MuPlugin/                  # must-use プラグイン
│       ├── Lambda/
│       ├── MultisiteUrlFixer/
│       └── ThemeDirectory/
├── tests/                         # 共通のブートストラップとテスト支援
│                                  # （テスト本体は各パッケージの tests/）
├── docs/                          # 英語ドキュメント
│   ├── README.md
│   ├── architecture/
│   ├── components/README.md       # コンポーネントカタログ（個別ページは日本語のみ）
│   ├── guides/
│   ├── plugins/
│   └── ja/                        # 日本語ドキュメント
│       ├── README.md
│       ├── architecture/
│       ├── components/            # 全コンポーネントの詳細
│       ├── guides/
│       ├── plugins/
│       └── wordpress/             # WordPress コア仕様（日本語のみ）
├── bin/                           # テスト用サービス、翻訳更新のスクリプト
├── docker/                        # テスト用サービスの Dockerfile・設定
├── web/                           # ローカル開発用の WordPress
├── composer.json                  # ルート composer.json
├── package.json                   # 管理画面スクリプトのビルド（npm workspaces）
├── .github/
│   └── workflows/
│       ├── ci.yml                 # PHPStan・コードスタイル・テスト
│       └── verify-lockfile.yml    # actions.lock の検証
└── ...
```

英語と日本語のドキュメントは同じ相対パスに置きます（`docs/plugins/x.md` と `docs/ja/plugins/x.md`）。

## splitsh-lite による分割公開

### 仕組み

splitsh-lite はモノレポの特定ディレクトリを、独立した Git リポジトリとして分割公開するツールです。Git の `filter-branch` よりも高速に動作します。

```
モノレポ (wppack-io/wppack)
  ├── src/Component/Messenger/  →  wppack/messenger
  ├── src/Component/Scheduler/  →  wppack/scheduler
  ├── src/Component/Messenger/Bridge/Sqs/  →  wppack/sqs-messenger
  ├── src/Plugin/S3StoragePlugin/  →  wppack/s3-storage-plugin
  └── ...
```

分割先のリポジトリは読み取り専用です。Pull Request はモノレポ（[wppack-io/wppack](https://github.com/wppack-io/wppack)）に送ってください。

> [!NOTE]
> 分割公開を自動で行うワークフローは、このリポジトリにはまだありません（`.github/workflows/` にあるのは `ci.yml` と `verify-lockfile.yml` です）。

## Composer 設定

### ルート composer.json

ルートの `composer.json` は、全パッケージの autoload と開発用の依存をまとめたものです（以下は抜粋）。`replace` セクションにより、モノレポ内での開発時にパッケージの重複インストールを防ぎます。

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

### replace セクションの役割

`replace` は Composer に「このパッケージはルートが提供する」と伝えます。これにより:

- モノレポ内で `composer require wppack/messenger` が不要になる
- パッケージ間の依存（例: `scheduler` → `messenger`）がルートの autoload で解決される
- 開発時はモノレポ内のソースが直接使われる

### 各パッケージの composer.json

各パッケージの `composer.json` は、分割公開後にユーザーが使う設定です。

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

## パッケージ間の依存ルール

1. **循環禁止**: 相互依存・循環依存は禁止
2. **カテゴリは層ではない**: 意味的に妥当ならカテゴリをまたいで依存してよい（[依存関係ルール](./overview.md#依存関係ルール)）
3. **明示的依存**: `composer.json` の `require` に依存先を明記
4. **最小依存**: 必要最小限のパッケージにのみ依存する

```mermaid
flowchart TB
    n1["wppack/eventbridge-scheduler"]
    n2["wppack/scheduler"]
    n1 -->|"requires"| n2
    n3["wppack/messenger"]
    n2 -->|"requires"| n3
```

## 開発フロー

### ブランチ戦略

長期ブランチは `1.x` だけです。`1.x` から作業ブランチを作り、Pull Request も `1.x` に向けます。

### 開発の流れ

```
1. 1.x から作業ブランチを作成
2. モノレポ内で開発・テスト
3. PR を作成、CI でテスト・静的解析
4. 1.x にマージ
```

### テスト

```bash
# 全パッケージのテストを実行
vendor/bin/phpunit

# 静的解析（level 8）
vendor/bin/phpstan analyse

# コードスタイルチェック
vendor/bin/php-cs-fixer fix --dry-run --diff
```

### リリース

安定版はまだリリースしていません。リリースの手順は次のとおりです。

1. `1.x` ブランチで `vX.Y.Z` 形式の署名付きタグを作成（例: `v1.0.0`）。機能追加は minor、修正のみは patch を上げる
2. 各パッケージリポジトリに同じタグを反映
3. Packagist が自動的に新バージョンを検出

公開したタグは動かしたり消したりしません。誤りがあれば、より新しいバージョンを出します。
