-- Arquivo restrito a grupos: sem isto, qualquer membro conectado abriria o anexo de uma página só de um grupo.
ALTER TABLE ap_media
  ADD COLUMN member_groups JSON NULL COMMENT 'grupos que podem abrir; nulo = qualquer membro' AFTER visibility;
