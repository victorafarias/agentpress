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

ALTER TABLE ap_plugins
  ADD COLUMN strict TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'sem ensaio: na observação, até aviso do PHP reverte' AFTER probation_until;

ALTER TABLE ap_plugin_versions
  ADD COLUMN rehearsal JSON NULL COMMENT 'resultado do último ensaio e o que o plugin registra' AFTER check_report;

ALTER TABLE ap_plugin_incidents
  ADD COLUMN point VARCHAR(160) NULL COMMENT 'rota, evento, bloco, tarefa ou ferramenta em execução' AFTER line,
  ADD COLUMN times INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'repetições seguidas do mesmo erro' AFTER point;
