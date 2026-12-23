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

CREATE TABLE ap_entry_groups (
  object_id BIGINT UNSIGNED NOT NULL,
  group_id  BIGINT UNSIGNED NOT NULL COMMENT 'grupo de membros com acesso',
  PRIMARY KEY (object_id, group_id),
  CONSTRAINT fk_eg_entry FOREIGN KEY (object_id) REFERENCES ap_entries (object_id) ON DELETE CASCADE,
  CONSTRAINT fk_eg_group FOREIGN KEY (group_id)  REFERENCES ap_member_groups (id) ON DELETE CASCADE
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
