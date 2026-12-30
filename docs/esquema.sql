-- AgentPress: esquema do banco na versão 1.0
-- Compatível com MySQL 8.0+ e MariaDB 10.6+.
--
-- Convenções
--   * Prefixo "ap_" é o padrão; o instalador troca pelo prefixo escolhido.
--   * id BIGINT é interno. public_id (ULID, 26 caracteres) é o único que sai via MCP, API ou URL.
--   * Datas em UTC. O fuso do site só é aplicado na exibição.
--   * Colunas JSON são lidas pela aplicação, nunca filtradas em SQL: no MariaDB, JSON é um
--     apelido de LONGTEXT e não aceita os mesmos índices do MySQL. O que precisa de filtro
--     vai para ap_entry_index.
--   * actor_type + actor_id identificam quem fez: usuário, agente, plugin ou o próprio sistema.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Sistema
-- ---------------------------------------------------------------------------

CREATE TABLE ap_migrations (
  scope        VARCHAR(64)  NOT NULL COMMENT 'core ou slug do plugin',
  name         VARCHAR(120) NOT NULL,
  applied_at   DATETIME     NOT NULL,
  PRIMARY KEY (scope, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- ---------------------------------------------------------------------------
-- Pessoas: equipe do painel e membros do site ficam em tabelas separadas
-- ---------------------------------------------------------------------------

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

CREATE TABLE ap_members (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id         CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  email             VARCHAR(190)    NOT NULL,
  name              VARCHAR(120)    NOT NULL,
  password_hash     VARCHAR(255)    NOT NULL,
  profile           JSON            NULL COMMENT 'campos extras definidos no site',
  status            ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
  email_verified_at DATETIME        NULL,
  last_login_at     DATETIME        NULL,
  created_at        DATETIME        NOT NULL,
  updated_at        DATETIME        NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_members_public (public_id),
  UNIQUE KEY uq_members_email (email),
  KEY ix_members_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_member_groups (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id  CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  slug       VARCHAR(80)     NOT NULL,
  name       VARCHAR(120)    NOT NULL,
  is_default TINYINT(1)      NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_groups_public (public_id),
  UNIQUE KEY uq_groups_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_member_group_members (
  group_id   BIGINT UNSIGNED NOT NULL,
  member_id  BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME        NULL,
  PRIMARY KEY (group_id, member_id),
  KEY ix_mgm_member (member_id),
  CONSTRAINT fk_mgm_group  FOREIGN KEY (group_id)  REFERENCES ap_member_groups (id) ON DELETE CASCADE,
  CONSTRAINT fk_mgm_member FOREIGN KEY (member_id) REFERENCES ap_members (id) ON DELETE CASCADE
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

-- ---------------------------------------------------------------------------
-- Agentes e autorização (tokens pessoais e OAuth 2.1)
-- ---------------------------------------------------------------------------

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

CREATE TABLE ap_oauth_codes (
  code_hash      BINARY(32)      NOT NULL,
  client_id      BIGINT UNSIGNED NOT NULL,
  agent_id       BIGINT UNSIGNED NOT NULL,
  user_id        BIGINT UNSIGNED NOT NULL,
  scopes         JSON            NOT NULL,
  resource       VARCHAR(512)    NOT NULL,
  redirect_uri   VARCHAR(2048)   NOT NULL,
  code_challenge CHAR(43) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'PKCE S256',
  expires_at     DATETIME        NOT NULL,
  used_at        DATETIME        NULL,
  PRIMARY KEY (code_hash),
  KEY ix_codes_expiry (expires_at),
  CONSTRAINT fk_codes_client FOREIGN KEY (client_id) REFERENCES ap_oauth_clients (id) ON DELETE CASCADE,
  CONSTRAINT fk_codes_agent  FOREIGN KEY (agent_id)  REFERENCES ap_agents (id) ON DELETE CASCADE,
  CONSTRAINT fk_codes_user   FOREIGN KEY (user_id)   REFERENCES ap_users (id) ON DELETE CASCADE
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

-- ---------------------------------------------------------------------------
-- Pacotes de mudança, versões e auditoria
-- ---------------------------------------------------------------------------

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

-- Tudo que tem versão é um "objeto". A versão no ar é apenas um ponteiro.
CREATE TABLE ap_objects (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id             CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  kind                  ENUM('entry','content_type','taxonomy','component','template','theme','menu','form','goal','icon') NOT NULL,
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

-- ---------------------------------------------------------------------------
-- Conteúdo publicado (projeções refeitas na publicação de cada pacote)
-- ---------------------------------------------------------------------------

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

CREATE TABLE ap_entry_groups (
  object_id BIGINT UNSIGNED NOT NULL,
  group_id  BIGINT UNSIGNED NOT NULL COMMENT 'grupo de membros com acesso',
  PRIMARY KEY (object_id, group_id),
  CONSTRAINT fk_eg_entry FOREIGN KEY (object_id) REFERENCES ap_entries (object_id) ON DELETE CASCADE,
  CONSTRAINT fk_eg_group FOREIGN KEY (group_id)  REFERENCES ap_member_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Campos personalizados marcados como filtráveis, em colunas tipadas.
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
  preserve_query TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'repassa utm_source e os outros parâmetros ao destino',
  param_map   JSON            NULL COMMENT 'parâmetro do destino => texto com {nome} dos parâmetros da visita',
  rules       JSON            NULL COMMENT 'lista de {match: {device}, to, status}; com regra, target vazio mostra a página do endereço',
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
  source_sha256 BINARY(32)    NULL COMMENT 'resumo do arquivo como foi enviado, antes de ser limpo',
  is_original TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'guardado sem recompressão e sem tamanhos menores',
  alt         VARCHAR(500)    NULL,
  caption     TEXT            NULL,
  focal_point JSON            NULL,
  variants    JSON            NULL COMMENT 'tamanhos e formatos gerados',
  visibility  ENUM('public','members') NOT NULL DEFAULT 'public',
  member_groups JSON          NULL COMMENT 'grupos que podem abrir; nulo = qualquer membro',
  actor_type  ENUM('user','agent','plugin','system') NOT NULL,
  actor_id    BIGINT UNSIGNED NULL,
  created_at  DATETIME        NOT NULL,
  trashed_at  DATETIME        NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_media_public (public_id),
  KEY ix_media_hash (sha256),
  KEY ix_media_recent (trashed_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ap_form_submissions (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id    CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  form_id      BIGINT UNSIGNED NOT NULL,
  data         JSON            NOT NULL,
  status       ENUM('new','read','spam','archived') NOT NULL DEFAULT 'new',
  consent_text TEXT            NULL COMMENT 'texto aceito no envio, como prova',
  submitted_at DATETIME        NOT NULL,
  purge_at     DATETIME        NULL COMMENT 'fim do prazo de guarda',
  PRIMARY KEY (id),
  UNIQUE KEY uq_submissions_public (public_id),
  KEY ix_submissions_inbox (form_id, status, submitted_at),
  KEY ix_submissions_purge (purge_at),
  CONSTRAINT fk_submissions_form FOREIGN KEY (form_id) REFERENCES ap_objects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Plugins PHP: o código fica em disco, por versão imutável; o banco guarda o ponteiro
-- ---------------------------------------------------------------------------

CREATE TABLE ap_plugins (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  public_id           CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  slug                VARCHAR(64)     NOT NULL,
  name                VARCHAR(120)    NOT NULL,
  status              ENUM('inactive','probation','active','quarantined') NOT NULL DEFAULT 'inactive',
  active_version_id   BIGINT UNSIGNED NULL,
  previous_version_id BIGINT UNSIGNED NULL COMMENT 'última versão estável, destino da reversão automática',
  probation_until     DATETIME        NULL,
  strict              TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'sem ensaio: na observação, até aviso do PHP reverte',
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
  rehearsal    JSON            NULL COMMENT 'resultado do último ensaio e o que o plugin registra',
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
  point       VARCHAR(160)    NULL COMMENT 'rota, evento, bloco, tarefa ou ferramenta em execução',
  times       INT UNSIGNED    NOT NULL DEFAULT 1 COMMENT 'repetições seguidas do mesmo erro',
  request_path VARCHAR(500)   NULL,
  action_taken ENUM('logged','reverted','quarantined') NOT NULL,
  occurred_at DATETIME        NOT NULL,
  PRIMARY KEY (id),
  KEY ix_incidents_plugin (plugin_id, occurred_at),
  CONSTRAINT fk_incidents_plugin  FOREIGN KEY (plugin_id)  REFERENCES ap_plugins (id) ON DELETE CASCADE,
  CONSTRAINT fk_incidents_version FOREIGN KEY (version_id) REFERENCES ap_plugin_versions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O que um pacote de mudanças faz com plugins, para publicar e desfazer código junto com conteúdo.
CREATE TABLE ap_plugin_changes (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  changeset_id      BIGINT UNSIGNED NOT NULL,
  plugin_id         BIGINT UNSIGNED NOT NULL,
  operation         ENUM('activate','deactivate') NOT NULL,
  version_id        BIGINT UNSIGNED NULL COMMENT 'versão que entra no ar',
  before_version_id BIGINT UNSIGNED NULL COMMENT 'versão que estava no ar na publicação, destino de desfazer',
  restores          TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'volta a algo que já funcionou: entra sem ensaio',
  PRIMARY KEY (id),
  UNIQUE KEY uq_plugin_changes (changeset_id, plugin_id),
  KEY ix_plugin_changes_plugin (plugin_id),
  CONSTRAINT fk_pc_changeset FOREIGN KEY (changeset_id)      REFERENCES ap_changesets (id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_plugin    FOREIGN KEY (plugin_id)         REFERENCES ap_plugins (id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_version   FOREIGN KEY (version_id)        REFERENCES ap_plugin_versions (id) ON DELETE SET NULL,
  CONSTRAINT fk_pc_before    FOREIGN KEY (before_version_id) REFERENCES ap_plugin_versions (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações, redirecionamentos, termos e dados de mídia que esperam a publicação de um pacote, com o valor de antes para conferir e desfazer.
CREATE TABLE ap_staged_writes (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  changeset_id BIGINT UNSIGNED NOT NULL,
  kind         ENUM('setting','redirect','term','media') NOT NULL,
  handle       VARCHAR(500)    NOT NULL COMMENT 'nome da configuração, endereço de origem ou public_id',
  handle_hash  BINARY(32)      NOT NULL,
  before_value JSON            NULL COMMENT 'o que valia quando a mudança foi preparada; nulo: não existia',
  after_value  JSON            NULL COMMENT 'o que passa a valer; nulo: deixa de existir',
  PRIMARY KEY (id),
  UNIQUE KEY uq_staged_writes (changeset_id, kind, handle_hash),
  CONSTRAINT fk_sw_changeset FOREIGN KEY (changeset_id) REFERENCES ap_changesets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Consentimento e medição de audiência
-- ---------------------------------------------------------------------------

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

-- Só existe linha aqui para quem aceitou a categoria "estatísticas".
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

-- Resumo diário permanente. dimension = 'total', 'path', 'source', 'device', 'campaign', 'goal'...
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

-- Total de páginas vistas, com ou sem consentimento. Sem cookie, sem sessão, sem identificador.
CREATE TABLE ap_an_anonymous_daily (
  day     DATE            NOT NULL,
  path_id BIGINT UNSIGNED NOT NULL,
  views   INT UNSIGNED    NOT NULL DEFAULT 0,
  PRIMARY KEY (day, path_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Histograma: permite calcular o percentil 75 sem guardar medições individuais.
CREATE TABLE ap_an_vitals_daily (
  day     DATE            NOT NULL,
  path_id BIGINT UNSIGNED NOT NULL,
  device  ENUM('desktop','mobile') NOT NULL,
  metric  ENUM('lcp','inp','cls','ttfb') NOT NULL,
  bucket  SMALLINT UNSIGNED NOT NULL,
  samples INT UNSIGNED    NOT NULL DEFAULT 0,
  PRIMARY KEY (day, path_id, device, metric, bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
