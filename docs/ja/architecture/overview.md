# アーキテクチャの概要

[English](../../architecture/overview.md) | 日本語

WPPack の設計方針、コンポーネントの分類、名前空間と依存関係のルールを説明します。

## 設計方針

WPPack は、フレームワークではなくコンポーネントライブラリです。

- 必要なパッケージだけを `composer require` でインストールする
- 各コンポーネントは、最小限の依存で独立して使用できる
- Symfony の設計を参考にし、WordPress の仕組みに合わせる
- WordPress のフックやグローバル関数と併用できる

## コンポーネントの分類

コンポーネントは、WordPress 開発の関心ごとに 8 つのカテゴリに分類しています。カテゴリは意味による分類であり、層構造ではありません。

```mermaid
%%{init: {"flowchart": {"wrappingWidth": 700}}}%%
flowchart TB
    c7["<b>7. Admin（管理画面）</b><br/>Admin, Setting, DashboardWidget, SiteHealth"]
    c6["<b>6. Presentation（表示）</b><br/>Templating (+Twig), Asset, Theme, Widget, Translation, Escaper, Sanitizer, Mime"]
    c5["<b>5. HTTP（リクエスト・レスポンス）</b><br/>HttpFoundation, HttpClient, Routing, Rest, Ajax, Shortcode"]
    c4["<b>4. Identity & Security（認証・認可・セキュリティ）</b><br/>User, Role, Security (+SAML/OAuth/Passkey), Nonce, Scim, Site"]
    c3["<b>3. Content（コンテンツ）</b><br/>PostType, Taxonomy, Comment, Media, NavigationMenu, Block, Feed, OEmbed"]
    c2["<b>2. Data（データ）</b><br/>Database (+bridges), Option, Transient, Cache (+bridges), Storage (+bridges), Query, DatabaseExport, Dsn, Env"]
    subgraph c1["<b>1. Substrate（基盤）</b>"]
        direction TB
        c1a["<b>1a Runtime</b><br/>Kernel, Handler, DI, Events, Hook, Plugin, Console, Filesystem"]
        c1b["<b>1b Observability</b><br/>Logger (+Monolog), Debug, Stopwatch, Monitoring (+CloudWatch/Cloudflare)"]
        c1c["<b>1c Async & Delivery</b><br/>Messenger (+SQS), Scheduler (+EventBridge), Mailer (+SES/Azure/SendGrid)"]
    end
    c8["<b>8. Utility（汎用ユーティリティ）</b><br/>Serializer, OptionsResolver, Wpress"]
    c7 --- c6 --- c5 --- c4 --- c3 --- c2 --- c1
    c1 ~~~ c8
```

| カテゴリ | 対象 |
|---|---|
| 1. Substrate | WordPress の実行環境の基盤。起動、ログと監視、WP-Cron と `wp_mail()` の置き換え |
| 2. Data | WordPress が使用するデータストア。`$wpdb`、オプション、Transient API、オブジェクトキャッシュ、アップロードファイルの保存先 |
| 3. Content | WordPress のコンテンツ。投稿、タクソノミー、コメント、メディア、メニュー、ブロック、フィード、oEmbed |
| 4. Identity & Security | ユーザー、権限、認証、CSRF 対策、マルチサイトのサイト、プロビジョニング |
| 5. HTTP | HTTP の入出力と、URL、REST API、Ajax、ショートコードの処理 |
| 6. Presentation | フロントエンドのテンプレート、アセット、テーマ、ウィジェットと、入出力のテキスト処理 |
| 7. Admin | 管理画面のメニュー、設定ページ、ダッシュボードウィジェット、サイトヘルス |
| 8. Utility | WordPress に固有ではない汎用の機能 |

各コンポーネントの内容は、[コンポーネント](../components/README.md)を参照してください。

## プラグイン

複数のコンポーネントを組み合わせた WordPress プラグインです。詳細は[プラグイン](../plugins/README.md)を参照してください。

| プラグイン | 概要 |
|---|---|
| AmazonMailerPlugin | Amazon SES によるメール送信 |
| DebugPlugin | デバッグツールバー |
| EventBridgeSchedulerPlugin | EventBridge と Lambda による WP-Cron と Action Scheduler の実行 |
| MonitoringPlugin | インフラストラクチャのモニタリング画面 |
| OAuthLoginPlugin | OAuth 2.0 / OpenID Connect によるシングルサインオン |
| PasskeyLoginPlugin | WebAuthn（パスキー）によるパスワードレスログイン |
| RedisCachePlugin | Redis / Valkey によるオブジェクトキャッシュ |
| RoleProvisioningPlugin | ルールによるロールの割り当てとサイトへの所属の管理 |
| S3StoragePlugin | S3 へのメディアの保存 |
| SamlLoginPlugin | SAML 2.0 によるシングルサインオン |
| ScimPlugin | SCIM 2.0 によるプロビジョニング |

must-use プラグインは `src/MuPlugin/` にあります。

| MU プラグイン | パッケージ | 概要 |
|---|---|---|
| Lambda | `wppack/lambda-plugin` | Lambda 環境での URL リライトの有効化と、不要なサイトヘルスの検査の除外 |
| MultisiteUrlFixer | `wppack/multisite-url-fixer-plugin` | WordPress を `/wp` に配置した（Bedrock 形式の）マルチサイトでの、コアのアセットとコンテンツの URL の補正 |
| ThemeDirectory | `wppack/theme-directory-plugin` | `wp-content` を別の場所に配置した構成での、WordPress 本体の `wp-content/themes` のテーマディレクトリへの追加 |

## 名前空間

| 種類 | 名前空間 | 例 |
|---|---|---|
| コンポーネント | `WPPack\Component\{Name}\` | `WPPack\Component\Messenger\MessageBus` |
| プラグイン | `WPPack\Plugin\{Name}\` | `WPPack\Plugin\S3StoragePlugin\S3StoragePlugin` |

## 依存関係のルール

- Substrate と Utility には、どのカテゴリからでも依存できる
- そのほかのカテゴリの間では、意味的に妥当であれば相互に参照できる
- 循環依存は禁止する
- Bridge パッケージは、親のコンポーネントに依存する。実装に必要なコンポーネント（Dsn、Serializer、HttpClient など）や、共通の処理を持つ同じ親の Bridge に依存する場合もある
- 具体的なクラスよりも、インターフェースへの依存を優先する
- 依存先は必要最小限にし、パッケージの `composer.json` の `require` に記述する
