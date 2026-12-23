CREATE TABLE ap_agents (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id    CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  name         VARCHAR(120)    NOT NULL,
  owner_id     BIGINT UNSIGNED NOT NULL COMMENT 'pessoa responsável pelo agente',
  status       ENUM('active','paused','revoked') NOT NULL DEFAULT 'active',
  last_seen_at DATETIME        NULL,
  created_at   DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_agents_public (public_id),
  CONSTRAINT fk_agents_owner FOREIGN KEY (owner_id) REFERENCES ap_users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_oauth_clients (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id      VARCHAR(512) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'URL (CIMD) ou identificador emitido por DCR',
  client_id_hash BINARY(32)      NOT NULL,
  registration   ENUM('metadata_document','dynamic','manual') NOT NULL,
  name           VARCHAR(190)    NOT NULL,
  redirect_uris  JSON            NOT NULL,
  secret_hash    BINARY(32)      NULL,
  metadata       JSON            NULL,
  fetched_at     DATETIME        NULL,
  last_used_at   DATETIME        NULL COMMENT 'cliente dinâmico sem uso é apagado',
  created_at     DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_oauth_client (client_id_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_access_tokens (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id    CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'parte visível do token; serve de chave de busca',
  secret_hash  BINARY(32)      NOT NULL COMMENT 'SHA-256 de segredo aleatório de 256 bits',
  kind         ENUM('personal','oauth_access','oauth_refresh') NOT NULL,
  agent_id     BIGINT UNSIGNED NOT NULL,
  client_id    BIGINT UNSIGNED NULL,
  family_id    CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL COMMENT 'reuso de refresh token revoga a família',
  scopes       JSON            NOT NULL,
  resource     VARCHAR(512)    NOT NULL COMMENT 'URL canônica do MCP para o qual o token vale',
  ip_allowlist JSON            NULL,
  expires_at   DATETIME        NULL,
  last_used_at DATETIME        NULL,
  revoked_at   DATETIME        NULL,
  created_at   DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tokens_public (public_id),
  KEY ix_tokens_agent (agent_id, revoked_at),
  KEY ix_tokens_family (family_id),
  KEY ix_tokens_expiry (expires_at),
  CONSTRAINT fk_tokens_agent  FOREIGN KEY (agent_id)  REFERENCES ap_agents (id) ON DELETE CASCADE,
  CONSTRAINT fk_tokens_client FOREIGN KEY (client_id) REFERENCES ap_oauth_clients (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_idempotency_keys (
  token_id     BIGINT UNSIGNED NOT NULL,
  key_hash     BINARY(32)      NOT NULL,
  request_hash BINARY(32)      NOT NULL COMMENT 'mesma chave com argumentos diferentes é erro',
  response     JSON            NULL COMMENT 'nulo enquanto a primeira chamada ainda executa',
  created_at   DATETIME        NOT NULL,
  expires_at   DATETIME        NOT NULL,
  PRIMARY KEY (token_id, key_hash),
  KEY ix_idem_expiry (expires_at),
  CONSTRAINT fk_idem_token FOREIGN KEY (token_id) REFERENCES ap_access_tokens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_changesets (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id     CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  title         VARCHAR(190)    NOT NULL,
  reason        TEXT            NULL COMMENT 'por que o agente fez a mudança, em linguagem comum',
  status        ENUM('open','published','reverted','discarded') NOT NULL DEFAULT 'open',
  reverts_id    BIGINT UNSIGNED NULL COMMENT 'preenchido quando este pacote desfaz outro',
  actor_type    ENUM('user','agent','plugin','system') NOT NULL,
  actor_id      BIGINT UNSIGNED NULL,
  publish_at    DATETIME        NULL COMMENT 'publicação agendada',
  published_at  DATETIME        NULL,
  created_at    DATETIME        NOT NULL,
  updated_at    DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_changesets_public (public_id),
  KEY ix_changesets_timeline (status, published_at),
  KEY ix_changesets_schedule (status, publish_at),
  KEY ix_changesets_actor (actor_type, actor_id, created_at),
  CONSTRAINT fk_changesets_reverts FOREIGN KEY (reverts_id) REFERENCES ap_changesets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_objects (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id             CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  kind                  ENUM('entry','content_type','taxonomy','component','template','theme','menu','form','goal') NOT NULL,
  handle                VARCHAR(120)    NULL COMMENT 'nome estável por tipo, ex.: component/hero; nulo em entry',
  published_revision_id BIGINT UNSIGNED NULL COMMENT 'nulo = nunca publicado ou despublicado',
  created_at            DATETIME        NOT NULL,
  trashed_at            DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_objects_public (public_id),
  UNIQUE KEY uq_objects_handle (kind, handle),
  KEY ix_objects_kind (kind, trashed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_revisions (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id        CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  object_id        BIGINT UNSIGNED NOT NULL,
  changeset_id     BIGINT UNSIGNED NOT NULL,
  base_revision_id BIGINT UNSIGNED NULL COMMENT 'versão que o autor tinha em mãos; detecta conflito ao publicar',
  number           INT UNSIGNED    NOT NULL,
  operation        ENUM('upsert','unpublish','trash') NOT NULL DEFAULT 'upsert',
  payload          JSON            NOT NULL,
  payload_hash     BINARY(32)      NOT NULL,
  created_at       DATETIME        NOT NULL,
  updated_at       DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_revisions_public (public_id),
  UNIQUE KEY uq_revisions_number (object_id, number),
  UNIQUE KEY uq_revisions_changeset (changeset_id, object_id),
  CONSTRAINT fk_revisions_object    FOREIGN KEY (object_id)    REFERENCES ap_objects (id) ON DELETE CASCADE,
  CONSTRAINT fk_revisions_changeset FOREIGN KEY (changeset_id) REFERENCES ap_changesets (id),
  CONSTRAINT fk_revisions_base      FOREIGN KEY (base_revision_id) REFERENCES ap_revisions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ap_objects
  ADD CONSTRAINT fk_objects_published FOREIGN KEY (published_revision_id) REFERENCES ap_revisions (id) ON DELETE SET NULL;

CREATE TABLE ap_entries (
  object_id         BIGINT UNSIGNED NOT NULL,
  type_handle       VARCHAR(120)    NOT NULL COMMENT 'page, post ou tipo criado pelo agente',
  locale            VARCHAR(10)     NOT NULL DEFAULT 'pt-BR',
  translation_group CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NULL COMMENT 'reservado para sites multilíngues',
  parent_id         BIGINT UNSIGNED NULL,
  author_id         BIGINT UNSIGNED NULL,
  title             VARCHAR(255)    NOT NULL,
  path              VARCHAR(500)    NOT NULL,
  path_hash         BINARY(32)      NOT NULL,
  status            ENUM('draft','scheduled','published','unpublished') NOT NULL DEFAULT 'draft',
  visibility        ENUM('public','members') NOT NULL DEFAULT 'public',
  published_at      DATETIME        NULL,
  updated_at        DATETIME        NOT NULL,
  PRIMARY KEY (object_id),
  UNIQUE KEY uq_entries_path (locale, path_hash),
  KEY ix_entries_listing (type_handle, locale, status, published_at),
  KEY ix_entries_parent (parent_id),
  KEY ix_entries_translation (translation_group),
  CONSTRAINT fk_entries_object FOREIGN KEY (object_id) REFERENCES ap_objects (id) ON DELETE CASCADE,
  CONSTRAINT fk_entries_parent FOREIGN KEY (parent_id) REFERENCES ap_objects (id) ON DELETE SET NULL,
  CONSTRAINT fk_entries_author FOREIGN KEY (author_id) REFERENCES ap_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_entry_index (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  object_id      BIGINT UNSIGNED NOT NULL,
  field          VARCHAR(64)     NOT NULL,
  value_string   VARCHAR(190)    NULL,
  value_number   DECIMAL(20,6)   NULL,
  value_datetime DATETIME        NULL,
  PRIMARY KEY (id),
  KEY ix_ei_object (object_id, field),
  KEY ix_ei_string (field, value_string),
  KEY ix_ei_number (field, value_number),
  KEY ix_ei_datetime (field, value_datetime),
  CONSTRAINT fk_ei_entry FOREIGN KEY (object_id) REFERENCES ap_entries (object_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_entry_search (
  object_id BIGINT UNSIGNED NOT NULL,
  title     VARCHAR(255)    NOT NULL,
  body      MEDIUMTEXT      NOT NULL COMMENT 'texto extraído dos blocos, sem HTML',
  PRIMARY KEY (object_id),
  FULLTEXT KEY ft_entry_search (title, body),
  CONSTRAINT fk_es_entry FOREIGN KEY (object_id) REFERENCES ap_entries (object_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_terms (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id       CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  taxonomy_handle VARCHAR(120)    NOT NULL,
  parent_id       BIGINT UNSIGNED NULL,
  locale          VARCHAR(10)     NOT NULL DEFAULT 'pt-BR',
  slug            VARCHAR(160)    NOT NULL,
  name            VARCHAR(160)    NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_terms_public (public_id),
  UNIQUE KEY uq_terms_slug (taxonomy_handle, locale, slug),
  CONSTRAINT fk_terms_parent FOREIGN KEY (parent_id) REFERENCES ap_terms (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_entry_terms (
  term_id   BIGINT UNSIGNED NOT NULL,
  object_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (term_id, object_id),
  KEY ix_et_object (object_id),
  CONSTRAINT fk_et_term  FOREIGN KEY (term_id)   REFERENCES ap_terms (id) ON DELETE CASCADE,
  CONSTRAINT fk_et_entry FOREIGN KEY (object_id) REFERENCES ap_entries (object_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_redirects (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_hash BINARY(32)      NOT NULL,
  source_path VARCHAR(500)    NOT NULL,
  target      VARCHAR(2048)   NOT NULL,
  status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
  is_auto     TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'criado pela troca de endereço de uma página',
  created_at  DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_redirects_source (source_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_media (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id   CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  storage_path VARCHAR(255)   NOT NULL,
  file_name   VARCHAR(190)    NOT NULL,
  mime        VARCHAR(100)    NOT NULL,
  bytes       BIGINT UNSIGNED NOT NULL,
  width       INT UNSIGNED    NULL,
  height      INT UNSIGNED    NULL,
  sha256      BINARY(32)      NOT NULL,
  alt         VARCHAR(500)    NULL,
  caption     TEXT            NULL,
  focal_point JSON            NULL,
  variants    JSON            NULL COMMENT 'tamanhos e formatos gerados',
  visibility  ENUM('public','members') NOT NULL DEFAULT 'public',
  actor_type  ENUM('user','agent','plugin','system') NOT NULL,
  actor_id    BIGINT UNSIGNED NULL,
  created_at  DATETIME        NOT NULL,
  trashed_at  DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_media_public (public_id),
  KEY ix_media_hash (sha256),
  KEY ix_media_recent (trashed_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
