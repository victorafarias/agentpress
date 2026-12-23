CREATE TABLE ap_settings (
  name         VARCHAR(120) NOT NULL,
  value        JSON         NOT NULL,
  is_secret    TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'valor cifrado; nunca devolvido via MCP',
  autoload     TINYINT(1)   NOT NULL DEFAULT 1,
  updated_at   DATETIME     NOT NULL,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_jobs (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id     CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  type          VARCHAR(80)     NOT NULL,
  payload       JSON            NOT NULL,
  status        ENUM('queued','running','done','failed','cancelled') NOT NULL DEFAULT 'queued',
  attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 3,
  progress      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  result        JSON            NULL,
  error         TEXT            NULL,
  run_at        DATETIME        NOT NULL,
  reserved_until DATETIME       NULL COMMENT 'expirou: outro processo pode retomar',
  created_at    DATETIME        NOT NULL,
  finished_at   DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_jobs_public (public_id),
  KEY ix_jobs_next (status, run_at),
  KEY ix_jobs_reserved (status, reserved_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_rate_limits (
  bucket       VARBINARY(32) NOT NULL COMMENT 'hash de rota + origem; o IP não é guardado em claro',
  window_start DATETIME      NOT NULL,
  hits         INT UNSIGNED  NOT NULL DEFAULT 1,
  PRIMARY KEY (bucket, window_start),
  KEY ix_rate_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_users (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id       CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  email           VARCHAR(190)    NOT NULL,
  name            VARCHAR(120)    NOT NULL,
  password_hash   VARCHAR(255)    NOT NULL,
  role            ENUM('owner','admin','viewer') NOT NULL DEFAULT 'viewer',
  locale          VARCHAR(10)     NOT NULL DEFAULT 'pt-BR',
  totp_secret     VARBINARY(255)  NULL COMMENT 'cifrado com a chave da instalação',
  totp_enabled_at DATETIME        NULL,
  status          ENUM('active','suspended') NOT NULL DEFAULT 'active',
  last_login_at   DATETIME        NULL,
  created_at      DATETIME        NOT NULL,
  updated_at      DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_public (public_id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_user_recovery_codes (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    BIGINT UNSIGNED NOT NULL,
  code_hash  BINARY(32)      NOT NULL,
  used_at    DATETIME        NULL,
  PRIMARY KEY (id),
  KEY ix_recovery_user (user_id),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES ap_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_sessions (
  id_hash      BINARY(32)      NOT NULL COMMENT 'SHA-256 do valor do cookie',
  realm        ENUM('panel','member') NOT NULL,
  subject_id   BIGINT UNSIGNED NOT NULL COMMENT 'ap_users.id ou ap_members.id, conforme realm',
  data         JSON            NOT NULL,
  reauth_at    DATETIME        NULL COMMENT 'última confirmação de senha/2FA para ações sensíveis',
  created_at   DATETIME        NOT NULL,
  last_seen_at DATETIME        NOT NULL,
  expires_at   DATETIME        NOT NULL,
  PRIMARY KEY (id_hash),
  KEY ix_sessions_subject (realm, subject_id),
  KEY ix_sessions_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_one_time_tokens (
  token_hash  BINARY(32)      NOT NULL,
  purpose     ENUM('password_reset','email_verify','invite','preview','upload') NOT NULL,
  realm       ENUM('panel','member') NOT NULL,
  subject_id  BIGINT UNSIGNED NULL,
  payload     JSON            NULL,
  expires_at  DATETIME        NOT NULL,
  used_at     DATETIME        NULL,
  PRIMARY KEY (token_hash),
  KEY ix_ott_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_audit_log (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  occurred_at  DATETIME(3)     NOT NULL,
  actor_type   ENUM('user','agent','plugin','system','anonymous') NOT NULL,
  actor_id     BIGINT UNSIGNED NULL,
  token_id     BIGINT UNSIGNED NULL,
  action       VARCHAR(80)     NOT NULL COMMENT 'ex.: tool.content_update, auth.login_failed',
  target_kind  VARCHAR(40)     NULL,
  target_id    CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL,
  changeset_id BIGINT UNSIGNED NULL,
  outcome      ENUM('ok','denied','error') NOT NULL,
  duration_ms  INT UNSIGNED    NULL,
  detail       JSON            NULL COMMENT 'argumentos resumidos, sem segredos nem dados pessoais',
  previous_hash BINARY(32)     NULL,
  row_hash     BINARY(32)      NOT NULL COMMENT 'encadeamento: revela remoção ou edição de linhas',
  PRIMARY KEY (id),
  KEY ix_audit_time (occurred_at),
  KEY ix_audit_actor (actor_type, actor_id, occurred_at),
  KEY ix_audit_changeset (changeset_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
