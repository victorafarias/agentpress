-- Quem muda os ajustes põe scripts de fora na página, então não pode mais ler o que visitantes escrevem, como já valia para código.
-- Os acessos de antes que somam as duas coisas, sozinhos ou com outro acesso do mesmo agente, ficam só com a leitura.
UPDATE ap_access_tokens
  SET scopes = JSON_REMOVE(scopes, JSON_UNQUOTE(JSON_SEARCH(scopes, 'one', 'settings:write')))
  WHERE revoked_at IS NULL AND JSON_SEARCH(scopes, 'one', 'settings:write') IS NOT NULL
    AND agent_id IN (SELECT agent_id FROM (
      SELECT DISTINCT agent_id FROM ap_access_tokens
      WHERE revoked_at IS NULL AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())
        AND (JSON_SEARCH(scopes, 'one', 'inbox:read') IS NOT NULL OR JSON_SEARCH(scopes, 'one', 'people:manage') IS NOT NULL)
    ) AS leitores);
