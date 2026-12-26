-- Ícones do site têm versão, como o tema: entram em pacote de mudanças e podem ser desfeitos.
ALTER TABLE ap_objects
  MODIFY COLUMN kind ENUM('entry','content_type','taxonomy','component','template','theme','menu','form','goal','icon') NOT NULL;
-- Dois arquivos diferentes podem ficar iguais depois de limpos. Sem o resumo do que foi enviado, o segundo receberia o primeiro no lugar.
ALTER TABLE ap_media
  ADD COLUMN source_sha256 BINARY(32) NULL COMMENT 'resumo do arquivo como foi enviado, antes de ser limpo' AFTER sha256,
  ADD COLUMN is_original TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'guardado sem recompressão e sem tamanhos menores' AFTER source_sha256;
