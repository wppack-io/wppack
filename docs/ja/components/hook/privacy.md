# Privacy Named Hook アトリビュート

[English](../../../components/hook/privacy.md) | 日本語

個人データのエクスポートのフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Privacy\Action` です。使い方は [Hook](README.md) を参照してください。

## アクション

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[WpPrivacyPersonalDataExportFileAction]` | `wp_privacy_personal_data_export_file` | 個人データのエクスポートファイルを作成する |
| `#[WpPrivacyPersonalDataExportFileCreatedAction]` | `wp_privacy_personal_data_export_file_created` | 個人データのエクスポートファイルの作成後に処理を実行する |
