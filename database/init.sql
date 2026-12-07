-- =============================================================
-- KemoGuard（ケモガード）データベース初期化スクリプト
-- MySQL 8.0 / utf8mb4
--  * テーブル作成（users / sightings / sighting_updates / zones / alerts）
--  * デモ用サンプルデータ投入（相模原市緑区 津久井・相模湖周辺）
-- 目撃日時は NOW() からの相対時刻で投入するため、いつ実行しても
-- 「直近1時間以内〜過去数日間」のデータが揃います。
-- =============================================================

SET NAMES utf8mb4;
SET time_zone = '+09:00';

CREATE DATABASE IF NOT EXISTS kemoguard
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;
USE kemoguard;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS alerts;
DROP TABLE IF EXISTS sighting_updates;
DROP TABLE IF EXISTS sightings;
DROP TABLE IF EXISTS zones;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- -------------------------------------------------------------
-- users : 利用者（地域住民・農家・自治体管理者）
-- -------------------------------------------------------------
CREATE TABLE users (
  id         INT          NOT NULL AUTO_INCREMENT,
  name       VARCHAR(100) NOT NULL,
  email      VARCHAR(255) NOT NULL,
  role       ENUM('RESIDENT','FARMER','ADMIN') NOT NULL DEFAULT 'RESIDENT',
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------
-- sightings : 目撃情報
-- -------------------------------------------------------------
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

-- -------------------------------------------------------------
-- sighting_updates : 対応ステータス更新履歴
-- -------------------------------------------------------------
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

-- -------------------------------------------------------------
-- zones : 監視エリア（通学路・農地・住宅地）
-- -------------------------------------------------------------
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

-- -------------------------------------------------------------
-- alerts : 自動生成アラート
-- -------------------------------------------------------------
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

-- =============================================================
-- サンプルデータ
-- =============================================================

INSERT INTO users (id, name, email, role, created_at) VALUES
  (1, '佐藤 健太', 'kenta.sato@example.jp',     'RESIDENT', NOW() - INTERVAL 60 DAY),
  (2, '鈴木 美咲', 'misaki.suzuki@example.jp',  'FARMER',   NOW() - INTERVAL 45 DAY),
  (3, '高橋 誠',   'makoto.takahashi@example.jp','ADMIN',    NOW() - INTERVAL 90 DAY);

INSERT INTO zones (id, name, zone_type, center_lat, center_lng, radius_meters, alert_enabled) VALUES
  (1, '津久井中央小学校 通学路エリア',   'SCHOOL_ROUTE', 35.59650, 139.23850, 500, 1),
  (2, '根小屋地区 観光農園・畑エリア',   'FARMLAND',     35.58800, 139.25600, 700, 1),
  (3, '相模湖駅前 住宅周辺エリア',       'RESIDENTIAL',  35.61460, 139.19080, 600, 1);

INSERT INTO sightings
  (id, user_id, animal_type, risk_level, status, latitude, longitude, location_label, head_count, description, image_url, sighted_at, created_at)
VALUES
  (1, 2, 'BEAR', 'HIGH', 'UNVERIFIED', 35.58720, 139.25480, '根小屋 城山登山口付近', 1,
   '農園の見回り中、登山口の手前の林縁でツキノワグマ1頭を目撃。体長は1m程度で、こちらに気づくと山側へ移動した。付近に観光客がいるため注意喚起をお願いしたい。',
   'assets/img/samples/bear.svg', NOW() - INTERVAL 25 MINUTE, NOW() - INTERVAL 20 MINUTE),

  (2, 1, 'BOAR', 'MEDIUM', 'VERIFYING', 35.59580, 139.23920, '三ケ木 津久井中央小学校 通学路脇の竹林', 3,
   '朝の見守り活動中に、通学路脇の竹林でイノシシの親子（成獣1・幼獣2）を確認。地面を掘り返した跡が多数ある。',
   'assets/img/samples/boar.svg', NOW() - INTERVAL 3 HOUR, NOW() - INTERVAL 170 MINUTE),

  (3, 1, 'DEER', 'LOW', 'RESOLVED', 35.60500, 139.24500, '青山 県道64号沿い 道志川橋付近', 2,
   '夕方、県道を横断するニホンジカ2頭を目撃。車との接触はなし。',
   'assets/img/samples/deer.svg', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '17:20:00'), TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '17:45:00')),

  (4, 1, 'BEAR', 'HIGH', 'VERIFYING', 35.61600, 139.19200, '相模湖駅北側 住宅地裏山', 1,
   '早朝の散歩中、住宅地裏の斜面でクマらしき黒い動物を目撃。柿の木の周辺に爪痕あり。',
   NULL, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '05:40:00'), TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '05:55:00')),

  (5, 2, 'BOAR', 'HIGH', 'RESOLVED', 35.58900, 139.25750, '根小屋 観光農園 サツマイモ畑', 5,
   '夜間にイノシシの群れ（5頭）が畑に侵入し、サツマイモ畑の約2割が掘り返される被害。電気柵の一部が倒れていた。',
   'assets/img/samples/boar.svg', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '21:30:00'), TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '22:10:00')),

  (6, 1, 'DEER', 'MEDIUM', 'UNVERIFIED', 35.59350, 139.26800, '津久井湖 花の苑地 周辺', 4,
   '花の苑地の駐車場付近でシカ4頭の群れを目撃。花壇の植栽が食べられている。',
   'assets/img/samples/deer.svg', NOW() - INTERVAL 6 HOUR, NOW() - INTERVAL 5 HOUR),

  (7, 1, 'OTHER', 'LOW', 'UNVERIFIED', 35.59800, 139.25600, '中野 住宅街 ゴミ集積所', 1,
   'ゴミ集積所を荒らすハクビシンを目撃。ネットの掛け方を工夫する必要がありそう。',
   'assets/img/samples/other.svg', NOW() - INTERVAL 10 HOUR, NOW() - INTERVAL 9 HOUR),

  (8, 3, 'BEAR', 'MEDIUM', 'RESOLVED', 35.58000, 139.22500, '長竹 林道入口', 1,
   '林道入口の看板付近でクマの糞と樹皮剥ぎの痕跡を確認（個体は未確認）。',
   NULL, TIMESTAMP(CURDATE() - INTERVAL 4 DAY, '13:10:00'), TIMESTAMP(CURDATE() - INTERVAL 4 DAY, '13:30:00')),

  (9, 2, 'BOAR', 'MEDIUM', 'UNVERIFIED', 35.60800, 139.21500, '寸沢嵐 農道 栗畑横', 2,
   '農道を横切るイノシシ2頭を目撃。栗畑の落ち栗を狙っている様子。',
   NULL, NOW() - INTERVAL 90 MINUTE, NOW() - INTERVAL 80 MINUTE),

  (10, 1, 'DEER', 'LOW', 'VERIFYING', 35.61000, 139.20000, '相模湖 嵐山 ハイキングコース', 1,
   'ハイキングコースの中腹でオスジカ1頭を目撃。角が立派で、近づくと逃げていった。',
   NULL, TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '06:15:00'), TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '06:40:00'));

INSERT INTO sighting_updates (sighting_id, user_id, prev_status, next_status, note, created_at) VALUES
  (2,  3, 'UNVERIFIED', 'VERIFYING', '緑区役所 鳥獣対策担当が現地確認へ出動。小学校へ登校時の注意喚起を依頼済み。', NOW() - INTERVAL 2 HOUR),
  (3,  3, 'UNVERIFIED', 'VERIFYING', '道路管理者へ情報共有。動物注意の看板設置を検討。', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00')),
  (3,  3, 'VERIFYING',  'RESOLVED',  '注意看板を設置し対応完了。', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '15:30:00')),
  (4,  3, 'UNVERIFIED', 'VERIFYING', '猟友会と合同でパトロール実施中。住民へ防災無線で注意喚起済み。', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:30:00')),
  (5,  3, 'UNVERIFIED', 'VERIFYING', '被害状況を現地確認。農家の方へ聞き取り実施。', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '09:30:00')),
  (5,  3, 'VERIFYING',  'RESOLVED',  'パトロール実施・電気柵点検完了。倒れていた支柱を交換し通電を確認。', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '16:00:00')),
  (8,  3, 'UNVERIFIED', 'VERIFYING', '痕跡の写真を猟友会へ共有し、周辺を確認。', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '10:00:00')),
  (8,  3, 'VERIFYING',  'RESOLVED',  '林道入口にクマ出没注意の看板を設置。3日間の監視で新たな痕跡なし。', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '11:00:00')),
  (10, 3, 'UNVERIFIED', 'VERIFYING', 'ハイキングコース管理者へ情報共有。', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '10:15:00'));

INSERT INTO alerts (sighting_id, zone_id, message, is_read, created_at) VALUES
  (5, NULL, '【警戒】イノシシ 5頭の目撃（根小屋 観光農園 サツマイモ畑）', 1, TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '22:10:00')),
  (5, 2,    '【エリア警報】「根小屋地区 観光農園・畑エリア」内（中心から約180m）でイノシシを目撃', 1, TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '22:10:00')),
  (4, NULL, '【警戒】クマ 1頭の目撃（相模湖駅北側 住宅地裏山）', 0, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '05:55:00')),
  (4, 3,    '【エリア警報】「相模湖駅前 住宅周辺エリア」内（中心から約190m）でクマを目撃', 0, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '05:55:00')),
  (2, 1,    '【エリア警報】「津久井中央小学校 通学路エリア」内（中心から約100m）でイノシシを目撃', 0, NOW() - INTERVAL 170 MINUTE),
  (1, NULL, '【警戒】クマ 1頭の目撃（根小屋 城山登山口付近）', 0, NOW() - INTERVAL 20 MINUTE),
  (1, 2,    '【エリア警報】「根小屋地区 観光農園・畑エリア」内（中心から約140m）でクマを目撃', 0, NOW() - INTERVAL 20 MINUTE);
