# Contributing

Issues and pull requests are welcome at
https://github.com/adamjenkins/moodle-tool_oneroster.

- Report bugs and suggest features in the issue tracker. Please never attach a real roster:
  rosters hold children's personal data. Describe the problem, or build a fictional package
  with `tests/classes/roster_builder.php`.
- Report security problems privately, as described in [SECURITY.md](SECURITY.md).
- Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle).
  The plugin targets Moodle 5.3 and PHP 8.3 or 8.4.
- Add or update PHPUnit tests (and Behat scenarios for page changes) with every change. A bug fix
  comes with a test that fails without the fix.
- Run the checks with [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/), as the
  GitHub Actions workflow in `.github/workflows/ci.yml` does: `phplint`, `phpcs`, `phpdoc`,
  `validate`, `savepoints`, `mustache`, `grunt`, `phpunit` and `behat`. Some tests also need
  [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal)
  installed; without it they are skipped.
- The repository ships English strings only (`lang/en`). Japanese and other translations are
  maintained outside the repository and contributed through
  [AMOS](https://lang.moodle.org/), Moodle's translation tool.

## 日本語

issue とプルリクエストを歓迎します：
https://github.com/adamjenkins/moodle-tool_oneroster

- 不具合の報告や機能の提案は issue へどうぞ。実際の名簿ファイルは添付しないでください。名簿には
  子どもの個人情報が含まれます。問題を文章で説明するか、`tests/classes/roster_builder.php` で
  架空の名簿ファイルを作ってください。
- セキュリティ上の問題は、[SECURITY.md](SECURITY.md) の方法で非公開で報告してください。
- [Moodle のコーディングスタイル](https://moodledev.io/general/development/policies/codingstyle)
  に従ってください。対象は Moodle 5.3、PHP 8.3 または 8.4 です。
- 変更には PHPUnit のテスト（画面の変更には Behat のシナリオも）を追加・更新してください。
  不具合の修正には、修正前には失敗するテストを付けてください。
- チェックは、`.github/workflows/ci.yml` の GitHub Actions と同じく
  [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) で実行します：`phplint`、
  `phpcs`、`phpdoc`、`validate`、`savepoints`、`mustache`、`grunt`、`phpunit`、`behat`。一部の
  テストは [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal)
  がインストールされている必要があり、ない場合はスキップされます。
- リポジトリには英語の文字列（`lang/en`）だけを含めます。日本語などの翻訳はリポジトリの外で管理し、
  Moodle の翻訳ツール [AMOS](https://lang.moodle.org/) から提供します。
