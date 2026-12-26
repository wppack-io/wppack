# Setting リファレンス

[English](../../../components/setting/reference.md) | 日本語

アトリビュート、メソッド、クラスの一覧です。使い方は [Setting](README.md) を参照してください。

## AsSettingsPage の引数

| 引数 | 型 | デフォルト | 説明 |
|---|---|---|---|
| `slug` | `string` | （必須） | ページのスラッグ |
| `label` | `string` | （必須） | ページのタイトル |
| `menuLabel` | `string` | `label` の値 | メニューに表示する名前 |
| `optionName` | `string` | `slug` の `-` を `_` に置き換えた値 | 値を保存するオプションの名前 |
| `optionGroup` | `string` | `optionName` の値 | Settings API のオプショングループ |
| `parent` | `?string` | `'options-general.php'` | 親メニューのスラッグ。`null` の場合は、トップレベルのメニューに登録する |
| `icon` | `?string` | `null` | トップレベルのメニューのアイコン |
| `position` | `?int` | `null` | メニュー内の位置 |
| `scope` | `AdminScope` | `AdminScope::Site` | [登録先の管理画面](../admin/network-admin.md) |

`#[AsSettingsPage]` がないクラスのインスタンスを作成すると、`\LogicException` がスローされます。

## AbstractSettingsPage

コンストラクタを定義する場合は、`parent::__construct()` を呼び出してください。`#[AsSettingsPage]` の値は、親クラスのコンストラクタで読み取られます。

### 定義するメソッド

| メソッド | 必須 | 説明 |
|---|---|---|
| `configure(SettingsConfigurator $settings): void` | はい | セクションとフィールドを定義する |
| `sanitize(array $input): array` | いいえ | 値の型や形式を整える |
| `validate(array $input, ValidationContext $context): array` | いいえ | 値を検証する |
| `createRenderer(): SettingsRenderer` | いいえ | [レンダラー](customization.md#ページと入力欄の-html-を変更する)を作成する |
| `__invoke(): string` | いいえ | [ページ全体の HTML](customization.md#テンプレートを使用する) を返す |

`sanitize()` と `validate()` のどちらも定義しない場合は、Settings API に `sanitize_callback` を登録しません。

### 呼び出せるメソッド

| メソッド | 説明 |
|---|---|
| `getOption(string $key, mixed $default = null): mixed` | 保存済みの値を返す |
| `getRenderer(): SettingsRenderer` | レンダラーを返す。最初の呼び出しで作成する |
| `render(string $template, array $context = []): string` | テンプレートから HTML を生成する |

## 使用する WordPress フック

| フック | 処理 |
|---|---|
| `admin_menu`（ネットワーク管理画面では `network_admin_menu`） | メニューにページを追加する |
| `admin_init` | 設定、セクション、フィールドを登録する |
| `option_page_capability_{optionGroup}` | `#[IsGranted]` の権限を、保存時の権限として使用する |

## 組み込みフィールドの HTML

各フィールドの HTML は、`SettingsRenderer` の同名のメソッドが出力します。

| メソッド | `class` のデフォルト | 見出しと入力欄の関連付け（`label_for`） |
|---|---|---|
| `text()`、`password()`、`email()` | `regular-text` | あり |
| `url()` | `regular-text code` | あり |
| `number()` | `small-text` | あり |
| `textarea()` | `large-text` | あり |
| `select()` | なし | あり |
| `checkbox()`、`radio()` | なし | なし |

ページは、`renderPage()` が `renderHeader()`、`renderForm()`、`renderFooter()` の順に呼び出して出力します。

## クラス

| クラス | 説明 |
|---|---|
| `Attribute\AsSettingsPage` | 設定ページを定義するアトリビュート |
| `AbstractSettingsPage` | 設定ページの基底クラス |
| `SettingsRegistry` | 設定ページの登録 |
| `SettingsConfigurator` | セクションの追加 |
| `SectionDefinition` | セクションの定義と、フィールドの追加 |
| `FieldDefinition` | フィールドの定義 |
| `SettingsRenderer` | ページと入力欄の HTML の出力。コンストラクタに [`Escaper`](../escaper/README.md) を渡すと、エスケープに使用する |
| `ValidationContext` | 検証の結果の通知と、保存済みの値の取得 |
