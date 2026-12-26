-- Parâmetros montados a partir dos da visita, como referrer=oppref%3DXYZ. Os redirecionamentos que já existem não montam nenhum.
ALTER TABLE ap_redirects
  ADD COLUMN param_map JSON NULL COMMENT 'parâmetro do destino => texto com {nome} dos parâmetros da visita' AFTER preserve_query;
