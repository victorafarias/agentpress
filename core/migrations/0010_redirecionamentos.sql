-- Regras por aparelho e o que acontece com os parâmetros do endereço. Os que já existem continuam como eram: sem regra e sem repassar nada.
ALTER TABLE ap_redirects
  ADD COLUMN preserve_query TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'repassa utm_source e os outros parâmetros ao destino' AFTER status_code,
  ADD COLUMN rules JSON NULL COMMENT 'lista de {match: {device}, to, status}; com regra, target vazio mostra a página do endereço' AFTER preserve_query;
