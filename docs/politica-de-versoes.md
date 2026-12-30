# Política de versões

Aprovada pela pessoa responsável em 26/12/2026. Durante o beta vale só a primeira parte.

## No beta (0.9)

Só a versão mais recente recebe correções. A atualização de qualquer 0.9 para a seguinte é testada a cada publicação.

## A partir da 1.0

| Número | Quando muda | O que esperar |
| --- | --- | --- |
| Terceiro (1.0.**1**) | Correções | Nada muda no uso |
| Segundo (1.**1**.0) | Novidades | O que existia continua funcionando |
| Primeiro (**2**.0.0) | Algo deixa de funcionar | Um plugin pode precisar de ajuste. O painel avisa antes de atualizar |

- A versão mais recente recebe todas as correções.
- Quando sair uma nova versão principal, a anterior recebe correções de segurança por mais 12 meses.
- Toda versão publicada se atualiza direto para a mais recente, sem passar pelas intermediárias.
- A API de plugins tem número próprio. Um plugin escrito para a 1.0 funciona até a API 2.0, e um teste reprova qualquer mudança que quebre isso.
- As classes, os atributos e as variáveis de CSS listados no guia [`theme`](manual/pt-BR/agentes/theme.md) seguem a mesma regra: um CSS do site escrito com eles funciona até a próxima versão principal. O resto do HTML do tema base pode mudar.
- PHP e banco: valem as versões que ainda recebem correção de segurança de quem as faz. O mínimo sobe para PHP 8.4 até 31/12/2027, fim das correções do 8.3.

## Onde pedir ajuda

| Assunto | Onde |
| --- | --- |
| Como fazer | [Manual](manual/pt-BR/README.md), e o próprio agente, que lê as mesmas páginas |
| Algo não funciona | [Issues](https://github.com/victorafarias/agentpress/issues/new/choose), em português ou inglês |
| Falha de segurança | Em particular, como em [SECURITY.md](../SECURITY.md) |

O atendimento é público. Só as falhas de segurança têm prazo.

## Prazo de resposta a uma falha de segurança

| Gravidade | Primeira resposta | Correção |
| --- | --- | --- |
| Alguém sem acesso entra, lê dados ou altera o site | 2 dias | 7 dias |
| Quem já tem algum acesso ganha mais do que devia | 5 dias | 30 dias |
| As demais | 10 dias | Na versão seguinte |
