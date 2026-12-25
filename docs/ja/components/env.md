# Env コンポーネント

[English](../../components/env.md) | 日本語

**パッケージ:** `wppack/env`
**名前空間:** `WPPack\Component\Env\`
**カテゴリ:** Data

設定を、定数または同じ名前の環境変数から読み取るコンポーネントです。

## インストール

```bash
composer require wppack/env
```

## 基本的な使い方

```php
use WPPack\Component\Env\Env;

$dsn = Env::string('CACHE_DSN');                        // ?string
$ttl = Env::int('WPPACK_CACHE_MAX_TTL');                // ?int
$enabled = Env::bool('WPPACK_CACHE_ENABLED') ?? true;
$options = Env::json('WPPACK_CACHE_OPTIONS') ?? [];
```

設定がない場合と、値が指定の型でない場合は `null` を返します。デフォルト値は `??` で指定します。

## 読み取りの規則

次の順に探し、最初に見つかった値を使用します。

1. 定数（`wp-config.php` の `define()`）
2. `$_ENV`
3. `getenv()`

空文字列は、設定がないものとして扱います。

## リファレンス

| メソッド | 戻り値 | 動作 |
|---|---|---|
| `Env::string($name)` | `?string` | 文字列で返す。`false` の定数は、設定がないものとして扱う |
| `Env::int($name)` | `?int` | 数値でない値は `null` になる |
| `Env::bool($name)` | `?bool` | `1`、`true`、`yes`、`on` は `true`、それ以外の文字列は `false` になる。大文字と小文字は区別しない |
| `Env::json($name)` | `?array` | 定数では配列または JSON、環境変数では JSON で指定する。配列にならない値は警告を出して `null` になる |
| `Env::source($name)` | `?string` | 設定されている場所を返す。定数は `Env::CONSTANT`、環境変数は `Env::VARIABLE` |
