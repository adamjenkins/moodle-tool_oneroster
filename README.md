# OneRoster roster import (tool_oneroster)

`tool_oneroster` imports the class roster (名簿) that a Japanese school administration system
(校務支援システム) exports as a **OneRoster 1.2 CSV package, Japan Profile**
(`RO_YYYYMMDD_<code>.zip`). Schools become course categories, classes become courses, and pupils
and teachers become Moodle accounts enrolled in their classes. Every package is checked first and
nothing changes until you confirm it. The annual rollover (年次更新) is handled too. It is part of
the 学習eポータル (learning e-portal) suite for Moodle, which follows 相互運用標準モデル Ver. 6.00
(ICT CONNECT 21, March 2026), and it also works on its own.

The suite:

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal): user identifiers (UUID) and LTI 1.3 launch data (the identity layer)
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster): this plugin, the OneRoster roster import
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt): MEXCBT activities
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi): xAPI study logs
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal): learning e-portal reports
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home): the pupils' home block
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures): generated test rosters and statements
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt): a mock MEXCBT for testing
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs): a mock LRS for testing

## What it does

- One course category per school; school and board of education codes are recorded.
- One Moodle course per OneRoster class (homeroom and subject classes), with name templates.
- Users are matched on `userMasterIdentifier` (the user identifier, a UUID), never on
  `sourcedId` or username. Kana readings are normalised to full-width katakana.
- Manual enrolments with role mapping (student, homeroom/main teacher, other teacher, aide).
- Annual rollover: leavers are suspended, removed from the roster's courses or left alone;
  earlier years' courses can be hidden or moved; departed users can be deleted after N days.
- Every package is checked first (dry run). Nothing changes until it is confirmed.
- Upload page, command line, and a nightly import from a server directory.
- Values too long for Moodle's columns are reported as row errors (username, email, sourcedId)
  or shortened with a warning (names), never a failed import.

## Status

**Alpha.** It has been built and tested only against the rosters this suite generates
(fictional data from `tests/classes/roster_builder.php` and eportal-fixtures), together with
the suite's mock MEXCBT and mock LRS. It has **not** been tried with a real 校務支援システム export,
with the real MEXCBT or with a real LRS, and it is **not** conformance-certified against
相互運用標準モデル. Test it on a copy of your site before you use it with real pupils.

## Requirements

- Moodle 5.3 (`$plugin->requires = 2026100500`), and no other version.
- PHP 8.3 or 8.4.
- Optional: [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal).
  When it is installed, the importer also registers each user's UUID there (with `oneroster` as
  the source) and writes the 学習eポータル profile values (account type, role, school code, grade
  code, main class, attendance number, academic year, display name) and the codes of each school's
  category. Without it, the UUID is kept only in this plugin's table for matching, and the import
  summary says so. An import never overwrites a UUID: a conflict is a row error.
- The manual enrolments plugin (enrol_manual), enabled.

## Installation

1. Put the code in `public/admin/tool/oneroster` (Moodle 5.3 keeps plugins under `public/`), for
   example `git clone https://github.com/adamjenkins/moodle-tool_oneroster.git public/admin/tool/oneroster`.
2. Visit Site administration > Notifications, or run `php admin/cli/upgrade.php`.

## Configuration

1. Go to Site administration > Users > OneRoster roster import > Settings.
2. *Authentication for new accounts*: choose the single sign-on method your pupils and teachers
   use (passwords are never imported).
3. *Parent category for schools*, *Course full name* and *Course short name*: where courses go
   and how they are named.
4. *Role for students*, *Role for homeroom and main subject teachers*, *Role for other teachers*,
   *Role for administrators, aides and proctors*.
5. Annual rollover: *Users missing from the roster*, *Delete departed users after (days)*,
   *Previous-year courses* and *Archive category*.
6. Optional, for the nightly import: *Import directory* and *Keep failed packages for (days)*.
7. Give `tool/oneroster:import` only to roles you trust with user management (see Capabilities).

## Using it

- **Upload:** Site administration > Users > OneRoster roster import > Import roster (OneRoster).
  Upload the ZIP and select *Check the package*. Review the counts and the issues, then select
  *Import now*. An import can be confirmed once only.
- **History:** Site administration > Users > OneRoster roster import > Import history. Every
  column can be sorted; *View* opens the report of one import.
- **CLI:** `php admin/tool/oneroster/cli/import.php --file=/path/RO_20260401_B113210000014.zip`
  checks the package. Add `--commit` to import it. `--departaction=suspend|unenrol|none`
  overrides the setting. `--verbose` lists warnings too.
- **Directory:** set *Import directory*. The scheduled task *Import roster files from the
  import directory* then runs nightly. It imports every `*.zip` (any letter case) in name order.
  A package that is imported is **deleted**. A package that fails is moved to `failed/` and
  deleted after *Keep failed packages for (days)* (7 by default) by the task *Delete departed
  users after the retention period*. A package that was already imported is deleted without
  being imported again. Files changed in the last 5 minutes are left for the next run, because
  they may still be arriving. The directory must be outside Moodle's code and data directories;
  you can lock the setting in `config.php` with `$CFG->forced_plugin_settings`. Fetching the
  files (for example by SFTP) is done by the operating system.

### Annual rollover in five steps

1. Before the new school year, set *Previous-year courses* to *Hide them* or *Move them to the
   archive category*. Set *Users missing from the roster* to *Suspend the account* (the default).
2. Export the new year's roster from the school administration system. Pupils must keep the same
   `userMasterIdentifier`.
3. Upload it and select *Check the package*. Check the number of departures and new users, and
   read the issues.
4. Select *Import now*. New classes get new courses. Pupils keep their accounts. Leavers are
   suspended. Last year's courses are hidden or moved.
5. Optionally set *Delete departed users after (days)*. The nightly purge task then deletes
   leavers and their personal data after that period. Only accounts that are still suspended,
   and that no import has changed since they departed, are deleted: an account you reactivated
   is kept. With *Remove them from the roster's courses* departed accounts stay active and are
   never deleted.

## Capabilities

| Capability | Default | Risks | What it allows |
|---|---|---|---|
| `tool/oneroster:import` | Manager | personal data, data loss, configuration | Check and import roster packages: create and update accounts, categories, courses and enrolments; suspend or remove leavers. |
| `tool/oneroster:viewhistory` | Manager | personal data | See the import history and each import's report. |

Site administrators always have both. `tool/oneroster:import` is **equivalent to user management**:
a package can change the username and email address of any account whose UUID it carries. Give it
only to roles you would also trust with `moodle/user:update`.

**Site administrators are never changed by an import.** A package row whose UUID belongs to a site
administrator is skipped with an error, and departures never suspend or remove an administrator.

## Known limitations

- Delta packages are rejected: 相互運用標準モデル requires bulk exports (V6 p.92-93).
- Terms (学期) are ignored; only the school year is used.
- No REST (OneRoster API) import, no cohort sync, no dedicated mid-year transfer screen. A transfer
  is two bulk imports.
- The course mapping is site data, not course content: course backup and restore do not carry it,
  and a restored copy is not managed by the importer.
- When the plugin is uninstalled, its course role assignments become ordinary manual role
  assignments, so pupils keep their access.
- A username that already belongs to an account the importer does not manage is a row error. The
  importer never matches on username.
- The command-line messages are in English only.

## Privacy

Pupils are children, so privacy is the default. `demographics.csv` is never read, passwords in
`userProfiles.csv` or `users.csv` are never stored, and issue reports name the file and row, never
a pupil. Uploaded packages are deleted once committed, or after a day if never confirmed; packages
from the import directory are deleted once committed, and failed ones after the retention period
(7 days by default). The privacy provider declares, exports and deletes the UUID link, the
importer's enrolment records (including the attendance number) and the import history (anonymised
on deletion), and declares the staged and failed packages.

## Support

Report bugs and ask questions at https://github.com/adamjenkins/moodle-tool_oneroster/issues.
Report security problems privately, as described in [SECURITY.md](SECURITY.md), not in a public
issue. Contributions are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md).

## Licence

GNU GPL v3 or later (see [LICENSE](LICENSE)). Copyright 2026 Adam Jenkins <adam@wisecat.net>.
There is no third-party code in this plugin. All test rosters are fictional.

---

## 日本語

# OneRoster 名簿取り込み（tool_oneroster）

`tool_oneroster` は、校務支援システムが出力する **OneRoster 1.2 CSV（Japan Profile）** の名簿
ファイル（`RO_YYYYMMDD_<コード>.zip`）を Moodle に取り込むプラグインです。学校はコースカテゴリに、
クラスはコースになり、児童生徒と教職員は Moodle のアカウントとして各クラスに登録されます。
ファイルはまず検査し、確定するまでサイトは変わりません。年次更新にも対応しています。
相互運用標準モデル Ver. 6.00（ICT CONNECT 21、2026年3月）に沿った Moodle 用の学習eポータル
プラグイン群の一つですが、単体でも使えます。

プラグイン群：

- [moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal)：利用者識別子（UUID）と LTI 1.3 起動データ（ID 層）
- [moodle-tool_oneroster](https://github.com/adamjenkins/moodle-tool_oneroster)：このプラグイン（OneRoster 名簿取り込み）
- [moodle-mod_mexcbt](https://github.com/adamjenkins/moodle-mod_mexcbt)：MEXCBT 活動
- [moodle-tool_eportal_xapi](https://github.com/adamjenkins/moodle-tool_eportal_xapi)：xAPI 学習ログ
- [moodle-report_eportal](https://github.com/adamjenkins/moodle-report_eportal)：学習eポータルのレポート
- [moodle-block_eportal_home](https://github.com/adamjenkins/moodle-block_eportal_home)：児童生徒用ホームブロック
- [eportal-fixtures](https://github.com/adamjenkins/eportal-fixtures)：テスト用の名簿と学習ログの生成ツール
- [eportal-mock-mexcbt](https://github.com/adamjenkins/eportal-mock-mexcbt)：テスト用の模擬 MEXCBT
- [eportal-mock-lrs](https://github.com/adamjenkins/eportal-mock-lrs)：テスト用の模擬 LRS

## できること

- 学校ごとにコースカテゴリを1つ作成し、学校コード・教育委員会コードを記録します。
- OneRoster のクラス（学級・授業）ごとに Moodle のコースを作成します。コース名の書式は設定で
  変えられます。
- 利用者は利用者識別子（UUID、`userMasterIdentifier`）で照合します。`sourcedId` やユーザ名では
  照合しません。フリガナは全角カタカナにそろえます。
- 手動登録でコースに登録し、児童生徒・担任・その他の教職員・支援員の役割を割り当てます。
- 年次更新：名簿から外れた利用者は停止・名簿のコースから外す・そのままのいずれかにします。
  前年度のコースは非表示またはアーカイブ用カテゴリへ移動できます。転出・卒業者は設定した日数の
  後に削除できます。
- ファイルはまず検査のみ行います。確定するまでサイトは変わりません。
- 画面からのアップロード、CLI、サーバー上のディレクトリからの毎晩の取り込みに対応しています。
- Moodle の項目に収まらない長い値は、行のエラー（ユーザ名、メールアドレス、sourcedId）にするか、
  警告を出して短くします（氏名）。取り込み全体が失敗することはありません。

## 開発状況

**アルファ版**です。このプラグイン群が生成する名簿（`tests/classes/roster_builder.php` と
eportal-fixtures の架空のデータ）と、模擬 MEXCBT・模擬 LRS でのみ作成・テストしています。実際の
校務支援システムの出力、実際の MEXCBT、実際の LRS では**試していません**。相互運用標準モデルへの
適合性評価も**受けていません**。実際の児童生徒のデータで使う前に、サイトの複製で試してください。

## 動作環境

- Moodle 5.3（`$plugin->requires = 2026100500`）。他のバージョンには対応していません。
- PHP 8.3 または 8.4。
- 任意：[moodle-ltisource_eportal](https://github.com/adamjenkins/moodle-ltisource_eportal)。
  インストールされている場合は、各利用者の UUID（取得元 `oneroster`）、学習eポータル用の
  プロフィール値（アカウント種別、役割、学校コード、学年コード、主所属クラス、出席番号、年度、
  表示氏名）、学校カテゴリの各コードも登録します。インストールされていない場合、UUID は照合用に
  このプラグイン内にだけ保存し、取り込み結果にその旨を表示します。取り込みで UUID を書き換える
  ことはなく、食い違いは行のエラーになります。
- 手動登録（enrol_manual）が有効であること。

## インストール

1. コードを `public/admin/tool/oneroster` に置きます（Moodle 5.3 ではプラグインは `public/` の下に
   あります）。例：`git clone https://github.com/adamjenkins/moodle-tool_oneroster.git public/admin/tool/oneroster`
2. 「サイト管理 > 通知」を開くか、`php admin/cli/upgrade.php` を実行します。

## 設定

1. 「サイト管理 > ユーザ > OneRoster 名簿取り込み > 設定」を開きます。
2. 「新規アカウントの認証方法」：児童生徒・教職員が使うシングルサインオンの方法を選びます
   （パスワードは取り込みません）。
3. 「学校カテゴリの親カテゴリ」「コース名」「コース略名」：コースの作成場所と名前。
4. 「児童生徒の役割」「担任・主たる教科担任の役割」「その他の教職員の役割」「管理職・支援員・試験監督の役割」。
5. 年次更新：「名簿に載っていない利用者」「転出・卒業した利用者の削除までの日数」「前年度の
   コース」「アーカイブ用カテゴリ」。
6. 毎晩の取り込みを使う場合：「取り込み用ディレクトリ」と「取り込めなかったファイルの保存日数」。
7. `tool/oneroster:import` は、ユーザ管理を任せられるロールにだけ与えてください（「ケイパビリティ」
   参照）。

## 使い方

- **アップロード：**「サイト管理 > ユーザ > OneRoster 名簿取り込み > 名簿の取り込み（OneRoster）」で
  ZIP をアップロードし、「ファイルを検査する」を押します。件数と指摘事項を確認してから「取り込みを
  実行」を押します。1つの取り込みは一度だけ確定できます。
- **履歴：**「サイト管理 > ユーザ > OneRoster 名簿取り込み > 取り込み履歴」。どの列でも並べ替え
  られます。「表示」で各取り込みの報告を開きます。
- **CLI：**`php admin/tool/oneroster/cli/import.php --file=/path/RO_20260401_B113210000014.zip`
  で検査します。`--commit` を付けると取り込みます。`--departaction=suspend|unenrol|none` で設定を
  上書きできます。`--verbose` で警告も表示します。
- **ディレクトリ：**「取り込み用ディレクトリ」を設定すると、スケジュールタスク「取り込み用
  ディレクトリから名簿を取り込む」が毎晩実行されます。`*.zip`（大文字・小文字を問いません）を
  ファイル名の順に取り込みます。取り込んだファイルは**削除**します。取り込めなかったファイルは
  `failed/` へ移動し、「取り込めなかったファイルの保存日数」（既定は7日）の後にタスク「保存期間を
  過ぎた転出・卒業者を削除する」が削除します。取り込み済みのファイルは、再度取り込まずに削除します。
  5分以内に変更されたファイルは、転送中の可能性があるため次回に回します。ディレクトリは Moodle の
  コードとデータのディレクトリの外に置いてください。この設定は `config.php` の
  `$CFG->forced_plugin_settings` で固定できます。ファイルの取得（SFTP など）は OS 側で行います。

### 年次更新の5つの手順

1. 新年度の前に、「前年度のコース」を「非表示にする」または「アーカイブ用カテゴリへ移動
   する」に設定します。「名簿に載っていない利用者」は「アカウントを停止する」（既定）にします。
2. 校務支援システムから新年度の名簿を出力します。児童生徒の利用者識別子（userMasterIdentifier）は
   前年度と同じであることを確認してください。
3. ファイルをアップロードし、「ファイルを検査する」を押します。転出・卒業者と新しい利用者の
   件数、指摘事項を確認します。
4. 「取り込みを実行」を押します。新しいクラスのコースが作成され、児童生徒のアカウントは
   そのまま引き継がれます。転出・卒業者は停止され、前年度のコースは非表示または移動されます。
5. 必要に応じて「転出・卒業した利用者の削除までの日数」を設定します。毎晩のタスクが、
   期間を過ぎた転出・卒業者を個人データごと削除します。削除するのは、アカウントが停止された
   ままで、転出・卒業扱いにした後に取り込みで変更されていないものだけです。管理者が再び有効に
   したアカウントは削除しません。「名簿のコースから外す」を選んだ場合、アカウントは有効なままな
   ので削除されません。

## ケイパビリティ

| ケイパビリティ | 既定 | リスク | できること |
|---|---|---|---|
| `tool/oneroster:import` | マネージャ | 個人情報、データ消失、設定 | 名簿ファイルの検査と取り込み：アカウント、カテゴリ、コース、登録の作成と更新、転出・卒業者の停止や登録解除。 |
| `tool/oneroster:viewhistory` | マネージャ | 個人情報 | 取り込み履歴と各取り込みの報告の閲覧。 |

サイト管理者は両方を持ちます。`tool/oneroster:import` は**ユーザ管理と同等**です。名簿ファイルは、
UUID が一致するアカウントのユーザ名とメールアドレスを変更できます。`moodle/user:update` を任せ
られるロールにだけ与えてください。

**取り込みでサイト管理者のアカウントが変わることはありません。** UUID がサイト管理者のものである
行はエラーとして飛ばし、転出・卒業の処理で管理者を停止・登録解除することもありません。

## 既知の制限

- 差分（delta）ファイルは受け付けません。相互運用標準モデルは一括（bulk）出力を求めています（V6 p.92-93）。
- 学期は無視し、年度だけを使います。
- REST（OneRoster API）での取り込み、コーホートとの同期、年度途中の転出入専用の画面はありません。
  転出入は2回の一括取り込みで扱います。
- コースとの対応はサイトのデータで、コースの内容ではありません。コースのバックアップ・リストアでは
  引き継がれず、リストアしたコピーは取り込みの管理対象になりません。
- プラグインをアンインストールすると、このプラグインが割り当てたコースの役割は通常の手動の役割
  割り当てになり、児童生徒はそのままコースを使えます。
- 取り込みの管理外のアカウントがすでに使っているユーザ名は、行のエラーになります。ユーザ名で
  照合することはありません。
- CLI のメッセージは英語のみです。

## 個人情報の扱い

児童生徒は子どもなので、個人情報の保護を既定としています。`demographics.csv` は読み込まず、
`userProfiles.csv` や `users.csv` のパスワードは保存しません。指摘事項にはファイル名と行番号だけを
表示し、児童生徒の氏名は表示しません。アップロードしたファイルは取り込み後に削除し、確定しなかった
場合は1日後に削除します。取り込み用ディレクトリのファイルは取り込み後に削除し、取り込めなかった
ファイルは保存日数（既定は7日）の後に削除します。プライバシープロバイダは、UUID との対応、登録の
記録（出席番号を含む）、取り込み履歴（削除時は匿名化）を申告・書き出し・削除し、一時保存中と
取り込めなかったファイルも申告します。

## サポート

不具合の報告や質問は https://github.com/adamjenkins/moodle-tool_oneroster/issues へどうぞ。
セキュリティ上の問題は、公開の issue ではなく [SECURITY.md](SECURITY.md) の方法で非公開で
報告してください。貢献の方法は [CONTRIBUTING.md](CONTRIBUTING.md) をご覧ください。

## ライセンス

GNU GPL v3 以降（[LICENSE](LICENSE) を参照）。Copyright 2026 Adam Jenkins <adam@wisecat.net>.
このプラグインに第三者のコードは含まれていません。テスト用の名簿はすべて架空のものです。
