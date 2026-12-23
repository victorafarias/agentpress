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
