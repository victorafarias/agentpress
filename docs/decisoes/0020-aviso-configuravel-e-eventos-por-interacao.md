# 0020. O formato do aviso é do dono, com aviso nas cores desiguais, e os eventos por interação saem de uma lista fechada

**Contexto.** Ao trazer para o AgentPress um site com páginas de campanha, o dono do projeto encontrou dois limites da 0.9.4. O aviso de cookies não reproduzia formatos comuns em outras plataformas de consentimento, e os eventos só saíam quando a página abria. Sem outro caminho, um plugin precisava ler o cookie do aviso e chamar as empresas por conta própria.

**Decisão sobre o aviso.** Isto revisa o item 6 da [decisão 0018](0018-servicos-de-fora-por-configuracao.md).

1. Largura, distância da borda, formato no celular, título escondido, ordem e cores dos botões, botão de fechar e página parada são do dono, no painel e em `settings_update`. Sem mexer em nada, o aviso é o mesmo da 0.9.4.
2. Continuam fixos: aceitar e recusar têm o mesmo tamanho e aparecem os dois na primeira camada, as categorias opcionais começam desmarcadas, e nenhum botão fica com contraste menor que 4,5.
3. Aceitar e recusar podem ter cores diferentes, porque o dono pediu. O sistema não recusa, mas avisa no painel e em `settings_update`: destacar só o aceite é uma prática que autoridades de proteção de dados criticam. A comparação usa a cor que aparece na tela, e não a que foi escrita.
4. Fechar nunca concede. Sem escolha anterior, grava uma recusa, para o aviso não voltar a cada página. Com escolha anterior, só fecha. O rótulo do botão diz qual das duas coisas vai acontecer.
5. A categoria de preferências nasce desligada. Ligar pergunta de novo a todos. O cookie `ap_consent` ganha um quinto campo só quando ela está ligada, e um cookie de quatro campos vale como "não aceitou preferências". Desligada, o que é dela não carrega, e o sistema diz o que ficou esperando.

**Decisão sobre os eventos.**

6. Cada evento diz em `on` quando sai: `pageview`, `click`, `scroll`, `form_start`, `form_submit`, `form_error` ou `custom`. Um código só, em `site.js`, escuta a página por todos os serviços. Cada serviço diz apenas como quer receber.
7. Os parâmetros aceitam marcadores de uma lista fechada: caminho, porcentagem, id do formulário, atributo `data-*` do elemento clicado e parâmetro de campanha. Nenhum alcança um campo de formulário ou uma mensagem de erro. `{query:...}` só lê nomes de campanha, porque um endereço pode trazer e-mail ou código de acesso. Se um nome sai de `links.campaign_params`, o parâmetro que o lia deixa de ir.
8. O que acontece antes do aceite se perde. Guardar para enviar depois seria medir quem ainda não deixou. Depois do aceite, e enquanto o arquivo do serviço não chega, até 50 eventos esperam em uma fila. Se a pessoa retira o aceite, a fila é apagada.
9. Um plugin usa `window.agentpress.consent()` e `window.agentpress.track()`. `track()` só alcança eventos `custom` já declarados e só troca valores de chaves que eles já têm. Quem decide o destino é o sistema: um plugin não escolhe empresa, domínio nem página.
10. Quando um formulário leva a outra página, a saída espera a fila por até um segundo. Os serviços que já começaram recebem na hora. A [decisão 0021](0021-aceite-registrado-e-limites-da-medicao.md) passou a esperar também o script da empresa que já recebeu um evento e ainda está a caminho.
11. `linker_domains` é por item, mas o Google tem uma lista só por página: valem os domínios de todos os itens aceitos, declarados antes do primeiro `config`.

**O que isso não garante.** `track()` confere a forma do valor, e não o sentido: um plugin pode mandar um e-mail como texto. O mesmo vale para um atributo `data-*` que um componente escreve na página. O plugin já roda na página e o dono o ativou. O guia pede que não faça isso.

**Custo.** `site.js` cresce em todas as páginas, também nas que não têm serviço. A interface de plugins sobe para 1.1, porque um script pode pedir a categoria `preferences`. Quem desliga o JavaScript não é medido, como antes.
