CREATE TABLE ap_plugins (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id           CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  slug                VARCHAR(64)     NOT NULL,
  name                VARCHAR(120)    NOT NULL,
  status              ENUM('inactive','probation','active','quarantined') NOT NULL DEFAULT 'inactive',
  active_version_id   BIGINT UNSIGNED NULL,
  previous_version_id BIGINT UNSIGNED NULL COMMENT 'última versão estável, destino da reversão automática',
  probation_until     DATETIME        NULL,
  settings            JSON            NULL,
  created_at          DATETIME        NOT NULL,
  updated_at          DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plugins_public (public_id),
  UNIQUE KEY uq_plugins_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_plugin_versions (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id    CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  plugin_id    BIGINT UNSIGNED NOT NULL,
  version      VARCHAR(40)     NOT NULL,
  changeset_id BIGINT UNSIGNED NULL,
  manifest     JSON            NOT NULL,
  files        JSON            NOT NULL COMMENT 'caminho e SHA-256 de cada arquivo',
  tree_hash    BINARY(32)      NOT NULL COMMENT 'conferido no carregamento: detecta alteração em disco',
  check_status ENUM('pending','passed','failed') NOT NULL DEFAULT 'pending',
  check_report JSON            NULL,
  created_at   DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pv_public (public_id),
  UNIQUE KEY uq_pv_version (plugin_id, version),
  CONSTRAINT fk_pv_plugin    FOREIGN KEY (plugin_id)    REFERENCES ap_plugins (id) ON DELETE CASCADE,
  CONSTRAINT fk_pv_changeset FOREIGN KEY (changeset_id) REFERENCES ap_changesets (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ap_plugins
  ADD CONSTRAINT fk_plugins_active   FOREIGN KEY (active_version_id)   REFERENCES ap_plugin_versions (id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_plugins_previous FOREIGN KEY (previous_version_id) REFERENCES ap_plugin_versions (id) ON DELETE SET NULL;

CREATE TABLE ap_plugin_incidents (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  plugin_id   BIGINT UNSIGNED NOT NULL,
  version_id  BIGINT UNSIGNED NULL,
  kind        ENUM('fatal','timeout','memory','exit','integrity') NOT NULL,
  message     TEXT            NOT NULL,
  file        VARCHAR(255)    NULL,
  line        INT UNSIGNED    NULL,
  request_path VARCHAR(500)   NULL,
  action_taken ENUM('logged','reverted','quarantined') NOT NULL,
  occurred_at DATETIME        NOT NULL,
  PRIMARY KEY (id),
  KEY ix_incidents_plugin (plugin_id, occurred_at),
  CONSTRAINT fk_incidents_plugin  FOREIGN KEY (plugin_id)  REFERENCES ap_plugins (id) ON DELETE CASCADE,
  CONSTRAINT fk_incidents_version FOREIGN KEY (version_id) REFERENCES ap_plugin_versions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
