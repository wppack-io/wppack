# WPPack ドキュメント

[English](../README.md) | 日本語

WPPack のコンポーネントとプラグインの使用方法、設計、開発手順を説明します。プロジェクトの概要と採用理由は、[introduction.md](introduction.md) を参照してください。

## 目的別の案内

| 目的 | ページ |
|---|---|
| 機能ごとの使用方法を調べる | [コンポーネント](components/README.md) |
| すぐに使用できる WordPress プラグインを導入する | [プラグイン](plugins/README.md) |
| WPPack でプラグインやテーマを開発する | [ガイド](guides/README.md) |
| WPPack の構造、対応するクラウド、テスト方法を確認する | [アーキテクチャ](architecture/README.md) |
| WordPress の内部実装を調べる | [WordPress コア仕様](wordpress/README.md) |
| WPPack の開発に参加する | [CONTRIBUTING.md](../../CONTRIBUTING.md)、[coding-standards.md](../../coding-standards.md) |

## 動作条件

- PHP 8.2 以上
- WordPress 7.2 以上
- Composer 2.x

## インストール

必要なパッケージだけをインストールします。

```bash
# 既存のプラグインに 1 つの機能を追加する
composer require wppack/option

# プラグインの基盤として使用する
composer require wppack/kernel wppack/dependency-injection wppack/event-dispatcher

# WordPress プラグインを導入する
composer require wppack/saml-login-plugin
```

## 開発環境の準備

```bash
git clone https://github.com/wppack-io/wppack.git
cd wppack
composer install
docker compose up -d --wait   # Apple container を使用する場合は bin/test-services up
```

変更を確認するコマンドは次のとおりです。テストの詳細は[テスト](architecture/testing.md)を参照してください。

```bash
vendor/bin/phpstan analyse                      # 静的解析（level 8）
vendor/bin/php-cs-fixer fix --dry-run --diff    # コードスタイル（PER Coding Style）
vendor/bin/phpunit                              # テスト
```
