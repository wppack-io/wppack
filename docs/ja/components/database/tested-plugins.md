# 動作を確認したプラグイン

[English](../../../components/database/tested-plugins.md) | 日本語

2026 年 12 月に、次の環境で 187 個のプラグインの動作を確認しました。

| 項目 | バージョン |
|---|---|
| WordPress | 7.2（シングルサイト） |
| PHP | 8.4 |
| MySQL | 8.4 |
| SQLite | 3.55 |
| PostgreSQL | 17 |
| Aurora DSQL | 2026 年 12 月時点 |

## 確認の方法

- **画面**: プラグインを有効にし、登録される管理画面、REST API の `GET`、cron の処理をすべて実行した。投稿、コメント、ユーザー、メディアの作成と削除も行った。
- **操作**: 上記に加えて、プラグインの主な機能を実行した。フォームの送信、注文の作成、設定の保存と読み出しなど。
- ✅ は、MySQL では出ないエラーが出なかったことを示します。△ は一部の機能が使えないこと、✕ は使えないことを示します。△ と ✕ の内容は、表の下にも記載します。

外部サービスへの接続が必要な機能と、有償版の機能は対象外です。

## 使えないプラグイン

| プラグイン | エンジン | 理由 |
|---|---|---|
| Independent Analytics | SQLite、PostgreSQL、Aurora DSQL | 使えない。`$wpdb` を使わず、自分で MySQL に接続するため |

## 一部の機能が使えないプラグイン

| プラグイン | エンジン | 内容 |
|---|---|---|
| MailPoet | Aurora DSQL | ヘルプ画面が使えない。一時テーブルを使用しているため |
| Booking Package | Aurora DSQL | カレンダーの複製が使えない。一時テーブルを使用しているため |

## 一覧

### SEO

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Yoast SEO | 29.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| All in One SEO | 5.0.7 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Rank Math SEO | 1.0.285 | 操作 | ✅ | ✅ | ✅ | ✅ |
| ACF Content Analysis for Yoast SEO | 3.2 | 操作 | ✅ | ✅ | ✅ | ✅ |
| SEO SIMPLE PACK | 3.7.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| XML Sitemap Generator for Google | 4.1.26 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Sitemap Page | 1.9.6 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Breadcrumb NavXT | 7.5.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Custom Permalinks | 3.4.1 | 操作 | ✅ | ✅ | ✅ | ✅ |

### カスタムフィールドと投稿タイプ

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Advanced Custom Fields | 6.8.13.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Secure Custom Fields | 6.9.14 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Advanced Custom Fields: Extended | 0.9.3 | 操作 | ✅ | ✅ | ✅ | ✅ |
| ACF: Better Search | 4.5.2 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Advanced Custom Fields: Font Awesome | 6.2.4 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Meta Box | 5.15.7 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Pods | 3.3.9.5 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Custom Post Type UI | 1.19.3 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Admin Columns | 7.1.9 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Smart Custom Fields | 5.0.8 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Custom Field Template | 2.8.1 | 画面 | ✅ | ✅ | ✅ | ✅ |

ACF PRO 本体は確認していません。Secure Custom Fields では、同じ種類の機能（リピーター、柔軟コンテンツ、ギャラリー、オプションページ）も確認しました。

### フォームとアンケート

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Contact Form 7 | 6.2.6 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Contact Form CFDB7 | 1.4.5 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Flamingo | 2.7.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Advanced CF7 DB | 2.1.8 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Contact Form Entries | 1.6.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| WPForms Lite | 2.0.6 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Ninja Forms | 3.16.4 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Forminator | 1.59.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Fluent Forms | 7.0.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Formidable Forms | 7.3 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Everest Forms | 3.7.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| SureForms | 2.14.7 | 画面 | ✅ | ✅ | ✅ | ✅ |
| MetForm | 4.4.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Happyforms | 1.26.17 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Quiz And Survey Master | 11.3.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP-Polls | 3.0.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP-PostRatings | 2.0.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| MW WP Form | 5.2.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Snow Monkey Forms | 13.0.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Contact Form 7 add confirm | 5.1 | 画面 | ✅ | ✅ | ✅ | ✅ |

### EC と寄付

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| WooCommerce | 11.4.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| WooPayments | 11.3.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| WooCommerce Stripe Gateway | 11.3.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| PDF Invoices & Packing Slips for WooCommerce | 6.0.3 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Variation Swatches for WooCommerce | 2.7.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| YITH WooCommerce Wishlist | 4.22.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| YITH WooCommerce Ajax Search | 2.31.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Easy Digital Downloads | 3.7.3.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| GiveWP | 4.21.1.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Charitable | 1.8.16 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Download Monitor | 5.4.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Welcart e-Commerce | 2.12.12 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Japanized for WooCommerce | 3.6.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Pochipp | 1.21.0 | 画面 | ✅ | ✅ | ✅ | ✅ |

### 会員、学習、予約、イベント

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Ultimate Member | 2.14.4 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Members | 3.3.7 | 画面 | ✅ | ✅ | ✅ | ✅ |
| User Registration & Membership | 5.3.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| ProfilePress | 4.18.3 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Restrict Content | 4.0.8 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Simple Membership | 4.9.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP-Members | 3.5.8.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| User Role Editor | 4.68 | 画面 | ✅ | ✅ | ✅ | ✅ |
| LearnPress | 4.5.2 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Tutor LMS | 4.2.5 | 操作 | ✅ | ✅ | ✅ | ✅ |
| MasterStudy LMS | 3.7.61 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Amelia | 2.4.17 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Bookly | 29.3 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Booking Calendar | 12.1.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| The Events Calendar | 6.18.7.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Event Tickets | 5.31.4.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Job Manager | 2.4.13 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Booking Package | 1.7.58 | 操作 | ✅ | ✅ | ✅ | △ |
| My Calendar | 3.8.18 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Simple Calendar | 4.3.5 | 画面 | ✅ | ✅ | ✅ | ✅ |

- **Booking Package**（Aurora DSQL）: カレンダーの複製が使えない。一時テーブルを使用しているため

### コミュニティとコメント

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| BuddyPress | 14.5.7 | 操作 | ✅ | ✅ | ✅ | ✅ |
| bbPress | 2.6.25 | 操作 | ✅ | ✅ | ✅ | ✅ |
| wpDiscuz | 7.8.1 | 操作 | ✅ | ✅ | ✅ | ✅ |

### メールとマーケティング

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| MailPoet | 5.48.0 | 操作 | ✅ | ✅ | ✅ | △ |
| Newsletter | 9.6.2 | 操作 | ✅ | ✅ | ✅ | ✅ |
| FluentCRM | 3.3.7 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Icegram Express | 5.9.48 | 操作 | ✅ | ✅ | ✅ | ✅ |
| MC4WP | 4.15.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Mail SMTP | 4.11.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| FluentSMTP | 2.6.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Post SMTP | 4.0.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Popup Maker | 1.25.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Hustle | 7.8.14.7 | 画面 | ✅ | ✅ | ✅ | ✅ |
| OptinMonster | 2.18.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| SeedProd | 6.20.14 | 画面 | ✅ | ✅ | ✅ | ✅ |

- **MailPoet**（Aurora DSQL）: ヘルプ画面が使えない。一時テーブルを使用しているため

### ページの作成と表示

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Elementor | 4.4.4 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Essential Addons for Elementor | 6.8.14 | 操作 | ✅ | ✅ | ✅ | ✅ |
| SiteOrigin Page Builder | 2.39.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Spectra | 2.20.10 | 画面 | ✅ | ✅ | ✅ | ✅ |
| TablePress | 3.5.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Ninja Tables | 5.5.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Smart Slider 3 | 3.5.1.43 | 画面 | ✅ | ✅ | ✅ | ✅ |
| MetaSlider | 3.116.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| NextGEN Gallery | 4.8.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| FooGallery | 3.3.48 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Modula | 3.0.27 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Envira Gallery Lite | 1.18.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Go Maps | 10.2.08 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Strong Testimonials | 3.3.23 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Ultimate FAQ | 2.8.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP RSS Aggregator | 5.8.1 | 画面 | ✅ | ✅ | ✅ | ✅ |

### エディターと記事の表示

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Classic Editor | 1.7.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Advanced Editor Tools | 5.10.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| AddQuicktag | 2.6.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Highlighting Code Block | 2.2.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Snow Monkey Blocks | 26.0.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Snow Monkey Editor | 13.0.3 | 画面 | ✅ | ✅ | ✅ | ✅ |
| VK Blocks | 1.133.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| VK Block Patterns | 1.39.3 | 画面 | ✅ | ✅ | ✅ | ✅ |
| VK All in One Expansion Unit | 9.126.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| VK Post Author Display | 1.28.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Useful Blocks | 1.9.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Table of Contents Plus | 202609.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Easy Table of Contents | 2.0.91 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Rich Table of Contents | 1.4.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP-PageNavi | 3.0.1 | 画面 | ✅ | ✅ | ✅ | ✅ |

### SNS のフィード

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Smash Balloon Instagram Feed | 6.19.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon Facebook Feed | 4.19.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon YouTube Feeds | 2.14.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon Twitter Feeds | 2.14.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon Reviews Feed | 2.22.0 | 画面 | ✅ | ✅ | ✅ | ✅ |

### アクセス解析

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| WP Statistics | 14.17.3 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Matomo Analytics | 5.13.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Independent Analytics | 2.18.1 | 画面 | ✅ | ✕ | ✕ | ✕ |
| Burst Statistics | 3.7.8 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Site Kit by Google | 1.194.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| MonsterInsights | 11.3.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Popular Posts | 7.4.5 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Jetpack | 16.5.3 | 画面 | ✅ | ✅ | ✅ | ✅ |
| SlimStat Analytics | 6.1.5 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Aurora Heatmap | 1.7.3 | 画面 | ✅ | ✅ | ✅ | ✅ |

- **Independent Analytics**（SQLite、PostgreSQL、Aurora DSQL）: 使えない。`$wpdb` を使わず、自分で MySQL に接続するため

### セキュリティと記録

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Wordfence Security | 9.2.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Solid Security (Kadence Security Basic) | 10.0.10 | 画面 | ✅ | ✅ | ✅ | ✅ |
| All-In-One Security | 5.5.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Really Simple Security | 9.8.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Limit Login Attempts Reloaded | 3.4.14 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Activity Log | 5.7.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Simple History | 5.39.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Complianz | 7.5.10 | 画面 | ✅ | ✅ | ✅ | ✅ |
| CookieYes | 3.6.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| SiteGuard WP Plugin | 1.8.12 | 操作 | ✅ | ✅ | ✅ | ✅ |
| XO Security | 3.11.2 | 操作 | ✅ | ✅ | ✅ | ✅ |
| CloudSecure WP Security | 1.4.21 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Throws SPAM Away | 3.9 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Akismet Anti-spam: Spam Protection | 5.7.2 | 操作 | ✅ | ✅ | ✅ | ✅ |

### 多言語

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Polylang | 3.9.3 | 操作 | ✅ | ✅ | ✅ | ✅ |
| TranslatePress | 3.4.5 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Weglot | 6.5.3 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Loco Translate | 2.8.11 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Bogo | 4.0.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| WP Multibyte Patch | 2.9.4 | 画面 | ✅ | ✅ | ✅ | ✅ |

### 検索

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Relevanssi | 4.28.12 | 操作 | ✅ | ✅ | ✅ | ✅ |
| VK Filter Search | 2.22.4 | 画面 | ✅ | ✅ | ✅ | ✅ |

### キャッシュと画像

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| LiteSpeed Cache | 7.9.5 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Fastest Cache | 1.5.7 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Autoptimize | 3.1.18 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP-Optimize | 4.7.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Smush | 4.4.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| EWWW Image Optimizer | 8.9.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Imagify | 2.3.6 | 画面 | ✅ | ✅ | ✅ | ✅ |
| ShortPixel Image Optimizer | 6.6.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Regenerate Thumbnails | 3.1.6 | 画面 | ✅ | ✅ | ✅ | ✅ |
| XO Featured Image Tools | 1.15.3 | 画面 | ✅ | ✅ | ✅ | ✅ |

### バックアップ、移行、運用

| プラグイン | バージョン | 確認 | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| UpdraftPlus | 1.26.17 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Duplicator | 5.3.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| BackWPup | 5.7.10 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WPvivid Backup | 0.9.141 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Migrate Lite | 2.7.12 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP All Import | 4.2.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Advanced Database Cleaner | 4.3.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Redirection | 5.10.1 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Broken Link Checker | 2.4.15.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Yoast Duplicate Post | 4.7 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Code Snippets | 4.2.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
| PublishPress | 4.9.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| WP Crontrol | 2.0.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Query Monitor | 4.2.0 | 画面 | ✅ | ✅ | ✅ | ✅ |
| All-in-One WP Migration and Backup | 7.115 | 操作 | ✅ | ✅ | ✅ | ✅ |
| Really Simple CSV Importer | 1.3.1 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Public Post Preview | 3.1.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Show Current Template | 0.5.4 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Post Types Order | 2.6.2 | 画面 | ✅ | ✅ | ✅ | ✅ |
| Intuitive Custom Post Order | 3.2.0 | 操作 | ✅ | ✅ | ✅ | ✅ |
