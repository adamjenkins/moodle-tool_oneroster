# tool_oneroster — OneRoster Japan Profile roster import for Moodle

`tool_oneroster` imports the class roster (名簿) that a Japanese school administration
system (校務支援システム) exports as a **OneRoster 1.2 CSV package, Japan Profile**
(`RO_YYYYMMDD_<code>.zip`). It is part of the 学習eポータル plugin suite for Moodle, which
follows 相互運用標準モデル Ver. 6.00. It also works on its own.

- One course category per school; school and board of education codes are recorded.
- One Moodle course per OneRoster class (homeroom and subject classes), with name templates.
- Users are matched on `userMasterIdentifier` (the national user identifier, a UUID), never
  on `sourcedId` or username. Kana readings are normalised to full-width katakana.
- Manual enrolments with role mapping (student, homeroom/main teacher, other teacher, aide).
- Annual rollover (年次更新): leavers are suspended, unenrolled or left alone; earlier
  years' courses can be hidden or moved; departed users are purged after N days.
- Every upload is checked first (dry run). Nothing changes until it is confirmed.
- Upload page, CLI and a nightly import from a directory.

Requires **Moodle 5.3** (`$plugin->requires = 2026100500`) and PHP 8.3 or later.
Install path: `public/admin/tool/oneroster`.

## Working with ltisource_eportal

When `ltisource_eportal` (the suite's identity layer) is installed, the importer also
registers each user's UUID there, with `oneroster` as the source. It writes the 学習eポータル
profile values (account type, role, school code, grade code, main class, attendance number,
academic year, display name) and the codes of each school's category. When it is not
installed, the UUID is kept only in this plugin's table for matching, and the import summary
says so. An import never overwrites a UUID: a conflict is reported as a row error.

## Using it

- **Upload:** Site administration > Users > OneRoster roster import > Import roster (OneRoster).
  Upload the ZIP and select *Check the package*. Review the counts and the issues, then select
  *Import now*.
- **CLI:** `php admin/tool/oneroster/cli/import.php --file=/path/RO_20260401_B113210000014.zip`
  checks the package. Add `--commit` to import it. `--departaction=suspend|unenrol|none`
  overrides the setting. `--verbose` lists warnings too.
- **Directory:** set *Import directory*. The scheduled task *Import roster files from the
  import directory* then runs nightly. It imports every `*.zip` in name order and moves each
  file to `processed/` or `failed/`. A package that was already imported is not imported
  again. Fetching the files (for example by SFTP) is done by the operating system.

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
   leavers and their personal data after that period.

## Privacy

Pupils are children, so privacy is the default:

- `demographics.csv` is never read.
- Passwords in `userProfiles.csv` or `users.csv` are never stored.
- Issue reports name the file and row, never a pupil.
- Uploaded packages are deleted once committed, or after a day if never confirmed.

The privacy provider exports and deletes the UUID link, the importer's enrolment records
(including the attendance number) and the import history (anonymised on deletion).

## Limitations (0.1.0)

- Delta packages are rejected: V6 requires bulk exports.
- No REST profile, no cohort sync, no dedicated mid-year transfer screen. A transfer is two
  bulk imports.
- The course mapping is site data, not course content: course backup and restore do not
  carry it, and a restored copy is not managed by the importer.
- When the plugin is uninstalled, its course role assignments become ordinary manual role
  assignments, so pupils keep their access.
- A username that already belongs to an account the importer does not manage is reported as a
  row error. The importer never matches on username.

## 日本語

`tool_oneroster` は、校務支援システムが出力する **OneRoster 1.2 CSV（Japan Profile）**
の名簿ファイル（`RO_YYYYMMDD_<コード>.zip`）を Moodle に取り込むプラグインです。
相互運用標準モデル Ver. 6.00 に沿った学習eポータル用プラグイン群の一つですが、単体でも
使えます。

- 学校ごとにコースカテゴリを1つ作成し、学校コード・教育委員会コードを記録します。
- OneRoster のクラス（学級・授業）ごとに Moodle のコースを作成します。コース名の書式は
  設定で変えられます。
- 利用者は利用者識別子（UUID、`userMasterIdentifier`）で照合します。`sourcedId` や
  ユーザ名では照合しません。フリガナは全角カタカナにそろえます。
- 手動登録でコースに登録し、児童生徒・担任・その他の教職員・支援員の役割を割り当てます。
- 年次更新：名簿から外れた利用者は停止・登録解除・そのままのいずれかにします。前年度の
  コースは非表示またはアーカイブ用カテゴリへ移動できます。転出・卒業者は設定した日数の
  後に削除できます。
- アップロードしたファイルは、まず検査のみ行います。確定するまでサイトは変わりません。
- 画面からのアップロード、CLI、ディレクトリからの定時取り込みに対応しています。

`ltisource_eportal` がインストールされている場合は、利用者識別子（UUID）と学習eポータル用の
プロフィール値（学年コード、主所属クラス、出席番号、表示氏名など）、学校カテゴリの各コードも
登録します。インストールされていない場合、UUID は照合用にこのプラグイン内にだけ保存します。
取り込みで UUID を書き換えることはありません。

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
   期間を過ぎた転出・卒業者を個人データごと削除します。

### 個人情報の扱い

- `demographics.csv` は読み込みません。
- パスワードは保存しません。
- 指摘事項にはファイル名と行番号だけを表示し、児童生徒の氏名は表示しません。
- アップロードしたファイルは、取り込み後に削除します。確定しなかった場合は1日後に
  削除します。

## Licence

GNU GPL v3 or later. Copyright 2026 Adam Jenkins <adam@wisecat.net>.
