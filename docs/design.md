# KemoGuard（ケモガード）設計資料

## 1. システム概要

KemoGuard は、クマ・イノシシ・シカ等の出没情報を **地域住民・農家・自治体（鳥獣対策担当）・猟友会** がリアルタイムに共有し、
危険な出没や監視エリア（通学路・農地・住宅地）付近での出没を即座に周知するための地域連携型Webサービスである。

| 区分 | 採用技術 |
|---|---|
| バックエンド | PHP 8.2（Apache）／ PDO プリペアドステートメント／ RESTful JSON API ＋ PHP 画面レンダリング |
| データベース | MySQL 8.0（InnoDB, `utf8mb4_unicode_ci`, タイムゾーン `+09:00`） |
| フロントエンド | HTML5 ＋ Tailwind CSS（CDN）＋ Vanilla JavaScript（Fetch API） |
| 地図 | Leaflet 1.9 ＋ OpenStreetMap タイル（APIキー不要） |
| グラフ | Chart.js 4（CDN） |
| 実行環境 | Docker Compose（`php:8.2-apache` ＋ `mysql:8.0`）／ XAMPP 等 |

### 1.1 アーキテクチャ

```mermaid
flowchart LR
  subgraph Browser["ブラウザ"]
    UI["PHPレンダリング画面<br/>index / sighting_detail / analytics"]
    JS["Vanilla JS（Fetch API）<br/>Leaflet / Chart.js"]
  end
  subgraph App["app コンテナ（PHP 8.2 + Apache）"]
    Pages["画面 PHP"]
    API["JSON API<br/>api/*.php"]
    Svc["共通処理 includes/<br/>bootstrap・sighting_service<br/>（ハバーサイン距離・アラート判定）"]
  end
  DB[("db コンテナ<br/>MySQL 8.0<br/>kemoguard")]
  OSM["OpenStreetMap タイル / CDN"]

  UI --> Pages
  JS -- "JSON" --> API
  Pages --> Svc
  API --> Svc
  Svc -- "PDO（プリペアドステートメント）" --> DB
  JS -. "地図タイル・ライブラリ" .-> OSM
```

### 1.2 画面・API 一覧

| 種別 | パス | 概要 |
|---|---|---|
| 画面 | `index.php` | ダッシュボード（サマリーカード4枚・緊急アラートバナー・目撃マップ・フィルター付き一覧） |
| 画面 | `sighting_detail.php?id=` | 目撃詳細・ミニ地図・対応ステータス更新フォーム・対応履歴タイムライン |
| 画面 | `analytics.php` | 出没統計グラフ（獣種別・ステータス別・時間帯別・日別）・監視エリア管理 |
| 共通 | ヘッダー／投稿モーダル／通知ドロワー | 全画面に配置（`includes/layout.php`, `includes/post_modal.php`） |
| API | `GET/POST api/sightings.php` | 目撃一覧・詳細取得／新規登録＋自動アラート判定 |
| API | `POST api/update_status.php` | 対応ステータス更新＋履歴保存（ADMIN のみ） |
| API | `GET/POST/PATCH/DELETE api/zones.php` | 監視エリア 一覧／追加／アラートON・OFF／削除（更新系は ADMIN のみ） |
| API | `GET/POST api/alerts.php` | アラート一覧・未読件数・バナー情報／既読化 |
| API | `GET api/stats.php` | 集計（サマリー・獣種別・ステータス別・時間帯別・直近14日） |

## 2. ER図

```mermaid
erDiagram
  users ||--o{ sightings : "投稿する"
  users ||--o{ sighting_updates : "対応を記録する"
  sightings ||--o{ sighting_updates : "対応履歴を持つ"
  sightings ||--o{ alerts : "アラートを発生させる"
  zones ||--o{ alerts : "エリア警報の対象"

  users {
    INT id PK
    VARCHAR(100) name
    VARCHAR(255) email UK
    ENUM role "RESIDENT / FARMER / ADMIN"
    DATETIME created_at
  }
  sightings {
    INT id PK
    INT user_id FK "NULL可"
    ENUM animal_type "BEAR / BOAR / DEER / OTHER"
    ENUM risk_level "LOW / MEDIUM / HIGH"
    ENUM status "UNVERIFIED / VERIFYING / RESOLVED"
    DOUBLE latitude
    DOUBLE longitude
    VARCHAR(200) location_label
    INT head_count "DEFAULT 1"
    TEXT description
    TEXT image_url "NULL可"
    DATETIME sighted_at
    DATETIME created_at
  }
  sighting_updates {
    INT id PK
    INT sighting_id FK
    INT user_id FK "NULL可"
    VARCHAR(20) prev_status
    VARCHAR(20) next_status
    TEXT note
    DATETIME created_at
  }
  zones {
    INT id PK
    VARCHAR(120) name
    ENUM zone_type "RESIDENTIAL / FARMLAND / SCHOOL_ROUTE"
    DOUBLE center_lat
    DOUBLE center_lng
    DOUBLE radius_meters "DEFAULT 500"
    TINYINT(1) alert_enabled "DEFAULT 1"
  }
  alerts {
    INT id PK
    INT sighting_id FK
    INT zone_id FK "NULL可（高危険度アラート）"
    VARCHAR(255) message
    TINYINT(1) is_read "DEFAULT 0"
    DATETIME created_at
  }
```

| 外部キー | 参照先 | 削除時 |
|---|---|---|
| `sightings.user_id` | `users.id` | SET NULL（投稿者削除後も目撃情報は残す） |
| `sighting_updates.sighting_id` | `sightings.id` | CASCADE |
| `sighting_updates.user_id` | `users.id` | SET NULL |
| `alerts.sighting_id` | `sightings.id` | CASCADE |
| `alerts.zone_id` | `zones.id` | SET NULL（エリア削除後もアラート履歴は残す） |

## 3. フローチャート

### 3.1 目撃情報投稿〜自動アラート判定

```mermaid
flowchart TD
  A([利用者が地図をクリック<br/>または「目撃情報を投稿」]) --> B[投稿モーダル表示<br/>緯度・経度を自動入力／日時=現在時刻]
  B --> C{獣種 = クマ?}
  C -- はい --> D[JSで危険度を「高：警戒」に自動選択]
  C -- いいえ --> E[危険度を利用者が選択]
  D --> F[場所の目安・頭数・メモ・画像URLを入力<br/>監視エリア内ならプレビュー表示]
  E --> F
  F --> G[POST /api/sightings.php（JSON）]
  G --> H{サーバー側バリデーション<br/>獣種・危険度・座標範囲・頭数1〜10・日時}
  H -- NG --> I[422 エラー<br/>項目別エラーメッセージ表示] --> F
  H -- OK --> J[トランザクション開始<br/>sightings に INSERT（PDO）]
  J --> K{risk_level = HIGH?}
  K -- はい --> L[alerts に高危険度アラートを INSERT]
  K -- いいえ --> M
  L --> M[alert_enabled = 1 の zones を取得]
  M --> N[各エリア中心との距離を<br/>ハバーサイン公式で計算]
  N --> O{距離 ≤ radius_meters?}
  O -- はい --> P[alerts にエリア警報を INSERT<br/>（zone_id・中心からの距離を記録）]
  O -- いいえ --> Q
  P --> Q[コミット → 201 Created<br/>登録データ・生成アラート・未読件数を返却]
  Q --> R[画面へ即時反映<br/>未読バッジ・緊急バナー・ピン・サマリー・トースト]
```

### 3.2 対応ステータス更新

```mermaid
flowchart TD
  A([管理者が目撃詳細を開く]) --> B{ログインユーザーの role = ADMIN?}
  B -- いいえ --> C[更新フォームを無効化<br/>（API も 403 を返す）]
  B -- はい --> D[次のステータスと対応メモを入力<br/>未確認 → 確認中 → 対応済]
  D --> E[POST /api/update_status.php]
  E --> F{現在と同じステータス<br/>かつメモ無し?}
  F -- はい --> G[422 エラー]
  F -- いいえ --> H[トランザクション<br/>sightings.status を UPDATE<br/>sighting_updates に履歴 INSERT]
  H --> I{next_status = RESOLVED?}
  I -- はい --> J[関連アラートを既読化]
  I -- いいえ --> K
  J --> K[コミット → タイムラインに履歴を追加表示]
```

### 3.3 ハバーサイン公式

2地点（緯度 φ、経度 λ、ラジアン）間の大円距離 d（地球半径 R = 6,371,000 m）:

```
a = sin²(Δφ/2) + cos φ1 · cos φ2 · sin²(Δλ/2)
d = 2R · atan2(√a, √(1−a))
```

`includes/bootstrap.php` の `haversine_distance()` で実装し、`includes/sighting_service.php` の `generate_alerts_for_sighting()` から呼び出す。
投稿モーダルのエリア内プレビューは同じ式を JavaScript でも計算している（最終判定はサーバー側）。

## 4. シーケンス図

### 4.1 目撃投稿とアラート反映

```mermaid
sequenceDiagram
  autonumber
  actor U as 利用者（住民・農家）
  participant B as ブラウザ（JS / Leaflet）
  participant API as api/sightings.php
  participant S as sighting_service.php
  participant DB as MySQL 8.0

  U->>B: 地図をクリック
  B-->>U: 「この地点の目撃情報を投稿する」ポップアップ
  U->>B: 投稿モーダルで入力（クマ選択→危険度HIGH自動）
  B->>API: POST /api/sightings.php（JSON）
  API->>API: Content-Type・入力値バリデーション
  API->>DB: BEGIN / INSERT INTO sightings（プリペアド）
  API->>S: generate_alerts_for_sighting(id, data)
  alt risk_level = HIGH
    S->>DB: INSERT INTO alerts（zone_id = NULL）
  end
  S->>DB: SELECT * FROM zones WHERE alert_enabled = 1
  loop 有効な監視エリアごと
    S->>S: haversine_distance(目撃地点, エリア中心)
    opt 距離 ≤ radius_meters
      S->>DB: INSERT INTO alerts（zone_id = エリアID）
    end
  end
  API->>DB: COMMIT
  API-->>B: 201 {sighting, alerts, unread_count}
  B->>API: GET /api/alerts.php・/api/stats.php・/api/sightings.php
  API-->>B: 未読件数・バナー・最新一覧
  B-->>U: 未読バッジ更新・緊急バナー表示・新しいピン
```

### 4.2 対応ステータス更新

```mermaid
sequenceDiagram
  autonumber
  actor A as 自治体・猟友会（ADMIN）
  participant B as ブラウザ（sighting_detail.php）
  participant API as api/update_status.php
  participant DB as MySQL 8.0

  A->>B: ステータス「確認中」＋対応メモを入力
  B->>API: POST {sighting_id, status, note}
  API->>API: Cookie kg_user_id → role = ADMIN を確認
  alt ADMIN 以外
    API-->>B: 403 権限エラー
  else ADMIN
    API->>DB: BEGIN / SELECT ... FOR UPDATE
    API->>DB: UPDATE sightings SET status = ?
    API->>DB: INSERT INTO sighting_updates（prev → next, note）
    opt status = RESOLVED
      API->>DB: UPDATE alerts SET is_read = 1 WHERE sighting_id = ?
    end
    API->>DB: COMMIT
    API-->>B: 200 {sighting, updates}
    B-->>A: タイムラインに対応履歴を追加
  end
```

### 4.3 監視エリア管理

```mermaid
sequenceDiagram
  autonumber
  actor A as 管理者
  participant B as ブラウザ（analytics.php）
  participant API as api/zones.php
  participant DB as MySQL 8.0

  A->>B: 地図クリックで中心指定・名称・種別・半径を入力
  B->>API: POST {name, zone_type, center_lat, center_lng, radius_meters}
  API->>DB: INSERT INTO zones
  API-->>B: 201 {zone}
  A->>B: アラート ON/OFF トグル
  B->>API: PATCH {id, alert_enabled}
  API->>DB: UPDATE zones SET alert_enabled = ?
  API-->>B: 200 {zone}
  Note over API,DB: alert_enabled = 0 のエリアは<br/>以後の投稿でアラート判定対象外
```

## 5. DBスキーマ（MySQL 8.0 DDL）

`database/init.sql` に同梱している DDL（サンプルデータ INSERT は同ファイル参照）。

```sql
CREATE DATABASE IF NOT EXISTS kemoguard
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kemoguard;

CREATE TABLE users (
  id         INT          NOT NULL AUTO_INCREMENT,
  name       VARCHAR(100) NOT NULL,
  email      VARCHAR(255) NOT NULL,
  role       ENUM('RESIDENT','FARMER','ADMIN') NOT NULL DEFAULT 'RESIDENT',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sightings (
  id             INT          NOT NULL AUTO_INCREMENT,
  user_id        INT          NULL,
  animal_type    ENUM('BEAR','BOAR','DEER','OTHER') NOT NULL,
  risk_level     ENUM('LOW','MEDIUM','HIGH')        NOT NULL DEFAULT 'LOW',
  status         ENUM('UNVERIFIED','VERIFYING','RESOLVED') NOT NULL DEFAULT 'UNVERIFIED',
  latitude       DOUBLE       NOT NULL,
  longitude      DOUBLE       NOT NULL,
  location_label VARCHAR(200) NOT NULL DEFAULT '',
  head_count     INT          NOT NULL DEFAULT 1,
  description    TEXT         NULL,
  image_url      TEXT         NULL,
  sighted_at     DATETIME     NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sightings_sighted_at (sighted_at),
  KEY idx_sightings_filters (animal_type, risk_level, status),
  CONSTRAINT fk_sightings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sighting_updates (
  id          INT         NOT NULL AUTO_INCREMENT,
  sighting_id INT         NOT NULL,
  user_id     INT         NULL,
  prev_status VARCHAR(20) NOT NULL,
  next_status VARCHAR(20) NOT NULL,
  note        TEXT        NULL,
  created_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_updates_sighting (sighting_id, created_at),
  CONSTRAINT fk_updates_sighting FOREIGN KEY (sighting_id) REFERENCES sightings (id) ON DELETE CASCADE,
  CONSTRAINT fk_updates_user     FOREIGN KEY (user_id)     REFERENCES users (id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE zones (
  id            INT          NOT NULL AUTO_INCREMENT,
  name          VARCHAR(120) NOT NULL,
  zone_type     ENUM('RESIDENTIAL','FARMLAND','SCHOOL_ROUTE') NOT NULL,
  center_lat    DOUBLE       NOT NULL,
  center_lng    DOUBLE       NOT NULL,
  radius_meters DOUBLE       NOT NULL DEFAULT 500,
  alert_enabled TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE alerts (
  id          INT          NOT NULL AUTO_INCREMENT,
  sighting_id INT          NOT NULL,
  zone_id     INT          NULL,
  message     VARCHAR(255) NOT NULL,
  is_read     TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_alerts_unread (is_read, created_at),
  CONSTRAINT fk_alerts_sighting FOREIGN KEY (sighting_id) REFERENCES sightings (id) ON DELETE CASCADE,
  CONSTRAINT fk_alerts_zone     FOREIGN KEY (zone_id)     REFERENCES zones (id)     ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

```

## 6. 権限・セキュリティ設計

| 項目 | 方針 |
|---|---|
| SQLインジェクション | すべての DB 操作を PDO プリペアドステートメントで実行（`PDO::ATTR_EMULATE_PREPARES = false`） |
| XSS | PHP 出力は `htmlspecialchars`（`h()`）、JS 描画は `escapeHtml()` でエスケープ |
| CSRF 緩和 | 書き込み系 API は `Content-Type: application/json` を必須とし、HTML フォームからの直接送信を拒否 |
| 入力検証 | 獣種・危険度・ステータス・エリア種別は ENUM ホワイトリスト、座標範囲、頭数 1〜10、未来日時禁止、画像URLは http(s)/相対パスのみ |
| 権限 | ステータス更新・監視エリア更新は `role = ADMIN` のみ（画面で無効化＋API で 403） |
| 認証 | デモ用の簡易ユーザー切り替え（Cookie `kg_user_id`）。本番ではパスワード認証・セッション管理に置き換える |

## 7. 初期サンプルデータ

中心座標：神奈川県相模原市緑区（津久井・相模湖周辺、緯度 35.605 / 経度 139.245 付近）。

| テーブル | 件数 | 内容 |
|---|---|---|
| users | 3 | 佐藤 健太（地域住民）、鈴木 美咲（農家）、高橋 誠（緑区役所・鳥獣対策担当／ADMIN） |
| zones | 3 | 津久井中央小学校 通学路エリア（500m）、根小屋地区 観光農園・畑エリア（700m）、相模湖駅前 住宅周辺エリア（600m） |
| sightings | 10 | クマ3・イノシシ3・シカ3・その他1。未確認/確認中/対応済が混在、`NOW()` 基準で直近1時間以内〜数日前 |
| sighting_updates | 9 | 確認中・対応済への対応履歴 |
| alerts | 7 | 高危険度・エリア警報（うち未読5件） |
