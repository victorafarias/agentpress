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
