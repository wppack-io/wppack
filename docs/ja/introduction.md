# WPPack — モダンな WordPress コンポーネントライブラリ

[English](../../README.md) | 日本語

WPPack は、Symfony の考え方を取り入れたコンポーネントライブラリです。WordPress を**置き換えずに**、モダンな PHP の開発手法を持ち込みます。コンポーネントは1つだけでも、組み合わせても使えます。どのパッケージも単独でテストでき、型安全で、PSR に準拠し、WordPress のプラグインやテーマとそのまま共存します。

## WPPack を使う理由

### プラグイン・テーマの開発者向け

- **WordPress と互換で、書き直しではない。** WPPack は WordPress の API を包むだけで、置き換えません。`$wpdb`、`WP_Query`、フック、REST コントローラー、WP-CLI コマンド、`wp_mail()`、オブジェクトキャッシュは、ほかのプラグインやテーマが期待するとおりに動き続けます。EventDispatcher は `$wp_filter` を通じて配信し、Cache は `wp_cache_*` を包み、Mailer は `wp_mail()` を呼びます。
- **必要なものだけ導入できる。** 各コンポーネントは、1つの関心事に絞った独立した Composer パッケージです。型安全なオプションなら `composer require wppack/option`、`$wpdb` の移植性のある置き換えなら `wppack/database`、呼び出し側を変えずに SES / SendGrid / Azure Communication へ切り替えるなら `wppack/mailer` を入れます。頼んでいない DI コンテナやメーラーが付いてくることはありません。多くのプラグインで必要になるのは、58個のうち2〜3個です。
- **PHP アトリビュートで型安全に書ける。** イベントリスナー（`#[AsEventListener]`）、オプションの注入（`#[Option]`）、ルーティングを宣言的に書けます。土台は、オートワイヤリングとサービスの自動検出を備えた DI コンテナです。`$wpdb`、`WP_Query`、Options API、Transients、オブジェクトキャッシュの型安全なラッパーは PSR-3 / PSR-6 / PSR-11 / PSR-14 / PSR-16 / PSR-18 に沿うので、モックも差し替えも簡単です。
- **品質を確かめている。** 約12万行のソースに **PHPStan レベル 8** を適用し、コードスタイルは PER Coding Style です。テストは約18万6千行あります。CI のテストは17ジョブで、PHP 8.2 / 8.3 / 8.4 / 8.5 × mysql / sqlite / postgresql / 従来の wpdb に、マルチサイトを加えた構成です。すべてのファイルで `declare(strict_types=1)` を使っています。
- **デバッグツールバーとプロファイラーがすぐ使える。** `composer require wppack/debug-plugin` で、27種類のデータコレクター（データベース / キャッシュ / DI / イベント / HTTP / メール / REST / Ajax / ショートコード / ルーティング / メモリ / リクエストなど）を持つツールバーが動きます。リダイレクトのたびに中間ページを挟むので、リダイレクト前のプロファイル情報も残ります。ドロップインは、DI コンテナの起動*前*に起きた致命的エラーや捕捉されない例外も捕まえます。

### サイトの運用者向け

- **商用レベルのインフラ系プラグインを MIT ライセンスで。** Redis Object Cache、S3 メディアストレージ、Amazon SES メーラー、EventBridge スケジューラー、CloudWatch モニタリングに加え、SAML 2.0・OAuth 2.0 / OIDC・WebAuthn / パスキーのログインプラグインと、ディレクトリ同期のための SCIM 2.0 プロビジョニングがあります。どれも本番での利用を想定して作り、コアのコンポーネントと同じ CI でテストしています。必要なものだけ導入できます。
- **クラウド対応、マルチクラウド。** AWS / GCP / Azure などに対応する25個のブリッジが、ストレージ（S3 / GCS / Azure Blob）、メール（SES / SendGrid / Azure Communication）、キャッシュ（Redis / Valkey / DynamoDB / Memcached / APCu と ElastiCache IAM）、キュー（SQS）、スケジューラー（EventBridge）、モニタリング（CloudWatch / Cloudflare）をカバーします。標準でステートレスで、切断時の再接続、OCC の再試行、代替動作（SQS → 同期実行、EventBridge → WP-Cron）を備えるので、Lambda / Cloud Functions / Fargate でも動きます。
- **データベースエンジンを環境ごとに選べる。** MySQL の方言で書いた SQL が、AST ベースのクエリ変換によって MySQL、SQLite、PostgreSQL、Aurora DSQL でそのまま動きます。ローカルや CI では速い SQLite、本番では PostgreSQL や Aurora DSQL、という使い分けにコードの変更は要りません。どのエンジンでもネイティブのプリペアドステートメントを使い、書き込み直後の読み取りは書き込み側へ送り、`server has gone away` では自動で再接続します。
- **観測の仕組みを内蔵。** Monolog ブリッジ付きの PSR-3 ロガー、APM と連携できる WordPress フック上の PSR-14 イベントディスパッチャー、パラメータを伏せて記録するクエリ単位のスロークエリログがあります。

## インストール

各コンポーネントは独立した Composer パッケージです。必要なものだけを入れてください。

```bash
# 既存のプラグインに、ユーティリティを1つだけ
composer require wppack/option

# 組み合わせて使う
composer require wppack/kernel wppack/dependency-injection wppack/event-dispatcher

# すぐに使える WordPress プラグイン
composer require wppack/saml-login-plugin
```

**プラグインも Composer でのインストールをお勧めします。** 共通のコンポーネントが `vendor/` に1つだけ入り、`web/wp-content/plugins/` のプラグインごとに同じものを抱えずに済みます。公開ディレクトリが小さくなり、プラグイン間でバージョンがずれることも防げます。

コンポーネントとパッケージ名の一覧は [`docs/ja/components/`](./components/)、配布しているプラグインは [`docs/ja/plugins/`](./plugins/) にあります。

## ドキュメント

- [アーキテクチャ](./architecture/) — インフラ、マルチクラウド、サーバーレスの設計
- [コンポーネント一覧](./components/) — 各パッケージの目的と詳細
- [プラグイン](./plugins/) — コンポーネントの上に作った、すぐに使える WordPress プラグイン
- [ガイド](./guides/) — プラグイン開発、テーマ開発、セキュリティ

## 動作要件

- **PHP 8.2 以上**
- **WordPress 7.2 以上** — CI では、対応するすべてのデータベースエンジンで WP 7.2 をテストしています。

## 開発

```bash
# 依存パッケージのインストール
composer install

# テスト用サービスの起動（MySQL、PostgreSQL、Redis など）
docker compose up -d --wait   # Apple container を使う場合は bin/test-services up

# 静的解析（PHPStan レベル 8）
vendor/bin/phpstan analyse

# コードスタイル（PER Coding Style）
vendor/bin/php-cs-fixer fix --dry-run --diff

# テスト（標準では WPPack のドライバー経由の MySQL）
vendor/bin/phpunit

# エンジンを指定したテスト
DATABASE_DSN='sqlite:///tmp/wppack-test.db' vendor/bin/phpunit
DATABASE_DSN='pgsql://wppack:wppack@127.0.0.1:5433/wppack_test' vendor/bin/phpunit
```

## コントリビュート

このリポジトリは `1.x` ブランチで設計を進めている段階です。安定版のタグを付けるまで、後方互換性は保ちません。API の変更、引数の並べ替え、名前の変更がいつでも起こり得ます。

バグ報告、プルリクエスト、レビューの進め方は [CONTRIBUTING.md](../../CONTRIBUTING.md)、コードスタイル、コミットの決まり、テスト、コンポーネントやプラグインを追加するときの確認項目は [coding-standards.md](../../coding-standards.md) にあります（どちらも英語）。

## ライセンス

MIT License です。詳細は [LICENSE](../../LICENSE) を参照してください。
