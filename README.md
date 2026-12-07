# KemoGuard（ケモガード）

クマ・イノシシ・シカなどの害獣出没情報を地域住民・農家・自治体で共有する **地域連携型 害獣対策Webサービス** です。
PHP 8.2 + MySQL 8.0 + Leaflet（OpenStreetMap）+ Chart.js で構築しています。

- 目撃情報を地図クリックから投稿 → 危険度 HIGH または監視エリア（ハバーサイン距離判定）内なら自動でアラート発信
- 自治体・猟友会による対応ステータス管理（未確認 → 確認中 → 対応済）と対応履歴タイムライン
- 獣種別・時間帯別の出没傾向グラフと、通学路・農地・住宅地の監視エリア管理

設計資料（ER図・フローチャート・シーケンス図・DDL）は [`docs/design.md`](docs/design.md) を参照してください。

---

## 1. 起動方法（Docker・推奨）

前提：Docker Desktop（または Docker Engine + Docker Compose v2）

```bash
git clone https://github.com/Take1945/PHP.git kemoguard
cd kemoguard
docker compose up -d --build
```

- 初回は MySQL の初期化（`database/init.sql` の自動投入）に 20〜40 秒ほどかかります。
- ブラウザで **http://localhost:8080** を開きます。
- MySQL にはホストから `127.0.0.1:3307`（DB/ユーザー/パスワード：`kemoguard` / `kemoguard` / `kemoguard`、root：`rootpass`）で接続できます。

### サンプルデータの再投入（デモ撮影前のリセット）

```bash
docker compose exec -T db mysql -uroot -prootpass < database/init.sql
```

`init.sql` は既存テーブルを DROP して作り直し、目撃日時を `NOW()` 基準で投入するため、いつ実行しても「直近1時間以内〜数日前」のデモデータになります。

### 停止・完全削除

```bash
docker compose down        # 停止（DBデータは保持）
docker compose down -v     # DBボリュームも削除（次回起動時に init.sql が再投入されます）
```

## 2. 起動方法（XAMPP / MAMP / PHPビルトインサーバー）

前提：PHP 8.2 以上（`pdo_mysql` 有効）、MySQL 8.0

1. DB を作成してサンプルデータを投入します（`init.sql` 内で `kemoguard` DB を作成します）。
   ```bash
   mysql -uroot -p < database/init.sql
   ```
   phpMyAdmin の場合は「インポート」で `database/init.sql` を選択してください。
2. 接続設定を確認します。`config/database.php` は環境変数 `DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USER` / `DB_PASS` を優先し、未設定時は `127.0.0.1:3306` / `kemoguard` / `root` / （空パスワード）を使用します。必要に応じて同ファイルの既定値を書き換えてください。
3. 起動します。
   - **XAMPP**：リポジトリを `htdocs/kemoguard` に配置し、http://localhost/kemoguard/ を開く
   - **PHPビルトインサーバー**：
     ```bash
     php -S localhost:8080
     ```
     → http://localhost:8080 を開く

> 地図タイル（OpenStreetMap）・Tailwind CSS・Leaflet・Chart.js・Webフォントは CDN から読み込むため、インターネット接続が必要です（APIキーは不要）。

## 3. 画面と機能

| 画面 | URL | 主な機能 |
|---|---|---|
| ダッシュボード＆目撃マップ | `index.php` | サマリーカード4枚、緊急アラートバナー、獣種別カラーピン、監視エリア円、地図クリック→投稿、フィルター付き一覧（クリックでピンへフォーカス） |
| 新規投稿モーダル | 全画面共通（ヘッダー「目撃情報を投稿」/ 地図クリック） | 獣種・危険度（クマ選択で自動「高：警戒」）、地図クリック/プリセット地点、日時（既定=現在）、頭数1〜10、メモ、画像URL・サンプル画像ボタン、監視エリア内判定プレビュー |
| 目撃詳細＆対応ステータス | `sighting_detail.php?id={id}` | 詳細・ミニ地図、ステータス更新（未確認→確認中→対応済）＋対応メモ、対応履歴タイムライン |
| 出没傾向分析＆監視エリア管理 | `analytics.php` | 獣種別 棒/円グラフ、ステータス別、時間帯別（早朝・日中・夕方・夜間）、直近14日推移、監視エリア一覧・追加・アラートON/OFF・削除 |
| 通知ドロワー | 全画面共通（ヘッダーのベル） | 未読件数バッジ、アラート一覧、個別/一括既読 |

### ユーザー切り替え（デモ用簡易ログイン）

ヘッダー右上のセレクトで操作ユーザーを切り替えます（Cookie `kg_user_id`）。初期状態は管理者です。

| ユーザー | 役割 | できること |
|---|---|---|
| 佐藤 健太 | 地域住民（RESIDENT） | 閲覧・目撃投稿・通知既読 |
| 鈴木 美咲 | 農家（FARMER） | 閲覧・目撃投稿・通知既読 |
| 高橋 誠 | 自治体・鳥獣対策担当（ADMIN） | 上記＋対応ステータス更新・監視エリア追加/ON/OFF/削除 |

※ 本番運用時はパスワード認証等の正式なログイン機構に置き換えてください。

## 4. REST API（JSON）

書き込み系は `Content-Type: application/json` 必須。DB操作はすべて PDO プリペアドステートメントです。

| メソッド | エンドポイント | 説明 |
|---|---|---|
| GET | `/api/sightings.php?animal_type=&risk_level=&status=` | 目撃一覧（フィルター可） |
| GET | `/api/sightings.php?id={id}` | 目撃詳細＋対応履歴＋関連アラート |
| POST | `/api/sightings.php` | 目撃登録。HIGH またはアラート有効な監視エリア半径内（ハバーサイン）なら `alerts` に自動INSERT |
| POST | `/api/update_status.php` | 対応ステータス更新（管理者のみ）。`sighting_updates` に履歴保存 |
| GET / POST / PATCH / DELETE | `/api/zones.php` | 監視エリア 一覧 / 追加 / アラートON・OFF / 削除（更新系は管理者のみ） |
| GET / POST | `/api/alerts.php` | アラート一覧・未読数・バナー / 既読化（`{"ids":[1,2]}` or `{"all":true}`） |
| GET | `/api/stats.php` | サマリー・獣種別・ステータス別・時間帯別・日別の集計 |

投稿例：

```bash
curl -X POST http://localhost:8080/api/sightings.php \
  -H 'Content-Type: application/json' \
  -d '{"animal_type":"BOAR","risk_level":"MEDIUM","latitude":35.5885,"longitude":139.2572,
       "location_label":"根小屋 観光農園 入口","head_count":2,"description":"畑を掘り返していた"}'
```

## 5. おすすめ操作シナリオ（デモ動画 約1分30秒）

撮影前に「サンプルデータの再投入」コマンドを実行しておくと、毎回同じ状態から撮影できます。ユーザーは **高橋 誠（管理者）** のまま開始します。

| 時間 | 操作 | 見せるポイント |
|---|---|---|
| 0:00–0:15 | `index.php` を開く | 赤い緊急アラートバナー、サマリーカード4枚、獣種別カラーピンと監視エリア円、ベルの未読バッジ |
| 0:15–0:25 | 右の一覧から「クマ」をクリック → ポップアップの内容を見せる → 獣種フィルターを「クマ」にして戻す | 一覧→地図フォーカス連携、ポップアップ（危険度バッジ・日時・場所・頭数・ステータス）、絞り込み |
| 0:25–0:50 | 地図上の「根小屋地区 観光農園・畑エリア」（緑の円）の中をクリック →「この地点の目撃情報を投稿する」→ 獣種で **クマ** を選択（危険度が自動で「高：警戒」に切り替わる）→ 場所の目安・メモを入力、「サンプル：クマ」画像ボタン →「投稿する」 | 緯度経度の自動入力、監視エリア内判定プレビュー、クマ選択時の自動HIGH |
| 0:50–1:00 | 投稿直後の画面 | 未読バッジ増加、バナーに「【エリア警報】…（中心から約◯m）」が即時表示、新しいピン追加 |
| 1:00–1:20 | ベル → 通知ドロワー → 今のアラートをクリックして詳細ページへ → ステータス「確認中」を選択、メモ候補「パトロール実施・電気柵点検完了」→「ステータスを更新」 | ミニ地図、ステップ表示、タイムラインに履歴が追加される |
| 1:20–1:40 | ナビ「出没傾向分析」→ グラフを見せる → 監視エリア表でアラートを OFF→ON、右フォームで地図クリックしてエリア追加 | Chart.js の獣種別・時間帯別グラフ、監視エリア管理 |
| （任意） | ユーザーを「佐藤 健太（地域住民）」に切り替え | 住民はステータス更新・エリア管理ができない権限制御 |

## 6. ディレクトリ構成

```
├── docker-compose.yml          # PHP 8.2 + Apache / MySQL 8.0
├── docker/php/Dockerfile
├── config/database.php         # DB接続設定（環境変数で上書き可）
├── database/init.sql           # CREATE TABLE + サンプルデータ INSERT
├── docs/design.md              # ER図・フローチャート・シーケンス図・DDL
├── index.php                   # ダッシュボード＆目撃マップ
├── sighting_detail.php         # 目撃詳細＆対応ステータス更新
├── analytics.php               # 出没傾向分析＆監視エリア管理
├── api/                        # JSON API（sightings / update_status / zones / alerts / stats）
├── includes/                   # 共通処理（DB接続・ハバーサイン・アラート判定・レイアウト・投稿モーダル）
└── assets/                     # CSS / JavaScript / サンプル画像
```

## 7. トラブルシューティング

- **画面に「データベースに接続できません」と表示される**：Docker 初回起動直後は MySQL の初期化中です。`docker compose ps` で `kemoguard-db` が `healthy` になるまで待ってから再読み込みしてください。
- **ポート競合**：`docker-compose.yml` の `8080:80` / `3307:3306` を空いているポートに変更してください。
- **地図が灰色のまま**：インターネット接続（OpenStreetMap タイル・CDN）を確認してください。
- **日本語が文字化けする（XAMPP）**：`init.sql` を `utf8mb4` でインポートしてください（ファイル先頭で `SET NAMES utf8mb4` を実行しています）。
