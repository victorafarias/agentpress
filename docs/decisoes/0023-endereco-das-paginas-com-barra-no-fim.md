# 0023. O endereço público das páginas termina com barra

**Situação:** pedida pela pessoa responsável e aceita em 28/12/2026.

**Contexto.** Cada página já tinha um endereço só, sem barra no fim: `/contato/` levava a `/contato`. A maioria dos sites que vêm para o AgentPress usava a outra forma, com a barra. Neles, todo link antigo, anúncio e resultado de busca passava por um redirecionamento.

**Decisão.**

1. O endereço oficial de uma página termina com barra: `/contato/`. Vale para páginas, itens de qualquer tipo, listagens, páginas de uma listagem e a busca. É a regra de todo site, sem ajuste para escolher.
2. O caminho gravado continua sem a barra: `path` no MCP, no banco, nos redirecionamentos, nos indicadores e nas metas. Quem escreve com ela é entendido do mesmo jeito. A barra entra em um lugar só, `Text::address`, quando o caminho vira endereço. Assim nada precisou ser migrado.
3. Um caminho com cara de arquivo, como `/tabela.html`, fica sem a barra. O painel, o MCP, os arquivos e as rotas dos plugins também não mudam.
4. Tudo que o sistema escreve já sai na forma oficial: endereço canônico, redes sociais, dados estruturados, mapa do site, RSS, menus, listagens, prévias e respostas das ferramentas. Os links escritos à mão, no texto ou em um template, são acertados quando a página é montada.
5. Só muda o link que leva a uma página deste site. No mesmo domínio pode haver uma loja ou um aplicativo, com as regras deles, e um link para lá fica como foi escrito.
6. Quem abre a página de outra forma vai para a oficial com um 301, com os parâmetros na mesma ordem. Um redirecionamento gravado leva direto ao destino, sem parar no meio, e o que não existe responde 404 na hora.

**Quem visitou o site antes.** O navegador guarda um 301 para sempre. Quem abriu `/contato/` na versão antiga tem guardado que ela leva a `/contato`. Com a regra invertida, iria e voltaria até o navegador desistir, com `ERR_TOO_MANY_REDIRECTS`. Foi reproduzido no Chromium em 28/12/2026. Por isso:

- O 301 novo sai com `no-store`: o navegador sempre pergunta ao servidor.
- Quem volta em até 10 segundos ao endereço de onde acabou de sair recebe a página ali mesmo. O servidor reconhece a volta pela contagem que já usa nos limites, com a origem em resumo e sal diário. Não é um cookie, porque quem ainda não respondeu ao aviso não recebe nenhum.
- Nessa página, `site.ts` pede o endereço oficial sem usar o que está guardado. Isso troca a resposta antiga pela nova, e a visita seguinte já não passa por nada disso.

**Consequências.**

- Um serviço de medição de fora passa a receber `/contato/` onde recebia `/contato`. Os indicadores do AgentPress continuam juntos, porque usam o caminho.
- Os buscadores levam algum tempo para trocar o endereço. O 301 e o endereço canônico dizem o mesmo.
- Uma CDN que guarde redirecionamentos precisa ter o cache limpo na atualização.
- A prova é `AddressesTest` e, no navegador, `enderecos.spec.ts`, que repete a visita com o redirecionamento antigo guardado.

**Descartado.** Um ajuste para escolher a forma: seriam dois comportamentos para testar em cada tela, e trocar com o site no ar repetiria o problema dos navegadores a cada mudança. Gravar o caminho com a barra: obrigaria a migrar páginas, redirecionamentos, metas e indicadores, sem ganho para quem visita.
