CREATE TABLE ap_consents (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  consent_id     CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'identificador aleatório guardado no cookie de consentimento',
  policy_version VARCHAR(20)     NOT NULL,
  categories     JSON            NOT NULL COMMENT '{"estatisticas":true,"marketing":false}',
  action         ENUM('accept_all','reject_all','custom','withdraw') NOT NULL,
  decided_at     DATETIME        NOT NULL,
  PRIMARY KEY (id),
  KEY ix_consents_id (consent_id, decided_at),
  KEY ix_consents_time (decided_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_an_paths (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  path_hash BINARY(32)      NOT NULL,
  path      VARCHAR(500)    NOT NULL COMMENT 'sem query string',
  object_id BIGINT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_an_paths (path_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_an_sessions (
  id            BINARY(16)      NOT NULL,
  visitor_id    BINARY(16)      NOT NULL COMMENT 'valor aleatório do cookie; não deriva de IP nem de navegador',
  is_new        TINYINT(1)      NOT NULL DEFAULT 1,
  started_at    DATETIME        NOT NULL,
  last_seen_at  DATETIME        NOT NULL,
  entry_path_id BIGINT UNSIGNED NOT NULL,
  exit_path_id  BIGINT UNSIGNED NOT NULL,
  source        VARCHAR(80)     NOT NULL DEFAULT 'direto',
  medium        VARCHAR(40)     NOT NULL DEFAULT 'nenhum',
  campaign      VARCHAR(120)    NULL,
  referrer_host VARCHAR(190)    NULL,
  device        ENUM('desktop','mobile','tablet','other') NOT NULL DEFAULT 'other',
  browser       VARCHAR(40)     NULL,
  os            VARCHAR(40)     NULL,
  language      VARCHAR(10)     NULL,
  pageviews     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  engaged_ms    INT UNSIGNED    NOT NULL DEFAULT 0,
  goals         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_an_sessions_time (started_at),
  KEY ix_an_sessions_visitor (visitor_id, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_an_events (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_id  BINARY(16)      NOT NULL,
  occurred_at DATETIME        NOT NULL,
  kind        ENUM('pageview','goal','click','not_found') NOT NULL,
  path_id     BIGINT UNSIGNED NOT NULL,
  name        VARCHAR(80)     NULL,
  value       DECIMAL(14,2)   NULL,
  engaged_ms  INT UNSIGNED    NULL,
  PRIMARY KEY (id),
  KEY ix_an_events_time (occurred_at),
  KEY ix_an_events_session (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_an_daily (
  day             DATE         NOT NULL,
  dimension       VARCHAR(20)  NOT NULL,
  dimension_hash  BINARY(16)   NOT NULL,
  dimension_value VARCHAR(500) NOT NULL,
  visitors        INT UNSIGNED NOT NULL DEFAULT 0,
  new_visitors    INT UNSIGNED NOT NULL DEFAULT 0,
  sessions        INT UNSIGNED NOT NULL DEFAULT 0,
  engaged_sessions INT UNSIGNED NOT NULL DEFAULT 0,
  pageviews       INT UNSIGNED NOT NULL DEFAULT 0,
  engaged_ms      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  goals           INT UNSIGNED NOT NULL DEFAULT 0,
  goal_value      DECIMAL(16,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (day, dimension, dimension_hash),
  KEY ix_an_daily_dim (dimension, dimension_hash, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_an_anonymous_daily (
  day     DATE            NOT NULL,
  path_id BIGINT UNSIGNED NOT NULL,
  views   INT UNSIGNED    NOT NULL DEFAULT 0,
  PRIMARY KEY (day, path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_an_vitals_daily (
  day     DATE            NOT NULL,
  path_id BIGINT UNSIGNED NOT NULL,
  device  ENUM('desktop','mobile') NOT NULL,
  metric  ENUM('lcp','inp','cls','ttfb') NOT NULL,
  bucket  SMALLINT UNSIGNED NOT NULL,
  samples INT UNSIGNED    NOT NULL DEFAULT 0,
  PRIMARY KEY (day, path_id, device, metric, bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
