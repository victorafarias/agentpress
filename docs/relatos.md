# O que fazer com cada relato

Para quem cuida do projeto. Vale do beta em diante. Os prazos de segurança são os da [política de versões](politica-de-versoes.md).

## Por onde chegam

| Relato | Caminho | Quem vê |
| --- | --- | --- |
| Algo não funcionou | Issue "Algo não funcionou" | Todos |
| Resultado em uma hospedagem | Issue "Testei em uma hospedagem" | Todos |
| Falha de segurança | Aba Security, "Report a vulnerability" | Só quem relatou e quem cuida do projeto |

Uma falha de segurança aberta como issue comum: não discuta ali. Copie o relato para um aviso particular, apague o texto da issue, inclusive do histórico de edições, e agradeça em particular.

## O que fazer primeiro

| O que a pessoa marcou | Ordem | Depois |
| --- | --- | --- |
| O site saiu do ar ou perdeu dados | Antes de tudo, com o contorno, se houver: modo de segurança, volta à versão anterior ou cópia | É **falha grave**. Trava a 1.0 até sair a versão que corrige |
| Não consigo usar uma parte | Em seguida | Entra na versão seguinte |
| Incomoda, mas dá para seguir | Por último | Entra na lista |

1. **Repita o problema** em um site de teste com a mesma versão. Sem conseguir, peça o código do erro e o trecho do registro.
2. **Escreva o teste que falha** antes do conserto. Ele entra no mesmo pull request.
3. **Feche a issue só quando a versão com o conserto estiver publicada**, e diga o número dela.

## Falha de segurança

1. Responda no aviso particular, dentro do prazo da política.
2. Conserte no repositório particular que o GitHub cria a partir do aviso. Uma mudança no repositório aberto mostra a falha antes de os sites estarem protegidos.
3. Ponha o número da versão nova em `secure_since`, em `core/release.json`, e publique seguindo [publicar](publicar.md). Os sites abaixo dela se atualizam sozinhos, em até um dia.
4. Publique o aviso depois disso, com a versão afetada, o efeito e o crédito a quem relatou, se a pessoa quiser.

## Versão publicada com defeito

Uma versão publicada não muda nem é apagada: quem já a instalou ficaria sem saída. Publique outra, com número maior. Se o defeito derruba sites, desmarque a com defeito como a mais recente enquanto a nova não sai. Os sites que ainda não atualizaram param de recebê-la.

## Quando o beta termina

- Nenhum relato de falha grave está aberto.
- A passagem da 0.9 para a 1.0 passou no ensaio automático e em sites de verdade.
- A [lista de hospedagens](hospedagens/README.md) tem mais de um provedor.
