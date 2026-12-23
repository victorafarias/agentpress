# Indicadores: regras e definições

O painel e a ferramenta `analytics_query` leem o mesmo serviço (`AgentPress\Analytics\Reports`), então mostram o mesmo número.

## O que é registrado

| Situação do visitante | Registro |
| --- | --- |
| Aceitou estatísticas | Cookies `ap_vid` (180 dias) e `ap_sid` (30 minutos), os dois invisíveis para scripts. Sessão, páginas, atenção, metas e velocidade |
| Recusou ou não respondeu | Soma 1 à página vista no dia. Sem cookie, sem identificador |

Ficam de fora: robôs conhecidos, navegador automatizado, quem está conectado ao painel e pedidos que não partem de uma página do próprio site. IP e texto do navegador não são guardados.

## Origem da sessão

Vale a primeira regra que servir:

1. Etiquetas `utm_source`, `utm_medium` e `utm_campaign` do endereço.
2. Clique de anúncio sem etiqueta: `gclid`, `gbraid`, `wbraid`, `msclkid` ou `ttclid`.
3. Site de onde a pessoa veio: assistente de IA, e-mail, buscador, rede social ou outro site.
4. Nada disso: acesso direto.

| Veio de | Etiquetas | Origem | Meio |
| --- | --- | --- | --- |
| nada | | `direct` | `none` |
| o próprio site | | `direct` | `none` |
| google.com, google.com.br | | `google` | `organic` |
| l.instagram.com | | `instagram` | `social` |
| chatgpt.com | | `chatgpt` | `ai` |
| mail.google.com | | `gmail` | `email` |
| guiadaserra.example | | `guiadaserra.example` | `referral` |
| google.com | `gclid` | `google` | `paid` |
| l.instagram.com | source `Instagram`, medium `Bio`, campaign `Inverno 2026` | `instagram` | `bio` |
| nada | source `boletim`, medium `E-mail` | `boletim` | `email` |
| nada | source com uma frase | `other` | |

A tabela completa é executada em `tests/Unit/AnalyticsRulesTest.php`.

**Limpeza.** Origem, meio e campanha viram etiquetas curtas em minúsculas, só com letras simples, números e `. _ + -`, com limite de palavras. Uma frase escrita para enganar o agente que lê o relatório vira `other`. Endereços não encontrados perdem tudo o que não é sinal de endereço. O que veio do visitante sai em `untrusted_content`.

## Definições

- **Sessão:** termina depois de 30 minutos sem atividade ou quando a pessoa volta por outra campanha.
- **Sessão engajada:** 10 segundos de atenção, duas páginas vistas ou uma meta.
- **Atenção:** tempo com a página visível.
- **Taxa de aceite:** páginas vistas de quem aceitou, divididas por todas as páginas vistas.
- **Dia:** no fuso do site.
- **Visitantes únicos:** contados nos eventos brutos. Por isso só existem dentro do prazo de guarda (90 dias, ajustável). Somar dias contaria a mesma pessoa várias vezes.

## Resumos e descarte

Cada dia é refeito por inteiro a partir dos eventos brutos. O dia corrente é refeito na leitura, no máximo a cada cinco minutos, e os dois últimos dias completos, toda madrugada. Vencido o prazo, os brutos são apagados e o resumo fica. Registros de consentimento ficam 24 meses.

## Velocidade

LCP, INP, CLS e TTFB são guardados como contagem por faixa, por dia, página e aparelho. As faixas crescem 5% de uma para a outra, então o percentil 75 sai com erro de até 2,5%, sem guardar a medição de cada pessoa.

## Eventos de formulário e plugin

`Collector::serverEvent('form:contato')` é o ponto de entrada no servidor. Nomes com dois-pontos só o servidor registra; o navegador não consegue fingi-los. No navegador, um componente avisa assim:

```js
document.dispatchEvent(new CustomEvent('agentpress:evento', { detail: { nome: 'simulou', valor: 10 } }));
```

## Conferir

- `tests/Traffic.php` simula visitas com resultado conhecido. `tests/Integration/AnalyticsTest.php` compara número por número.
- `tools/trafego.php` põe tráfego de exemplo na demonstração.
- `tools/carga-indicadores.php` mede o painel com 100 mil páginas vistas no mês.

Medição local em 23/12/2026 (PHP 8.3, MySQL 8.4): Visão geral em 90 ms, Audiência em 77 ms e Velocidade em 90 ms, na mediana; 243 ms quando precisa refazer o dia. Falta confirmar em hospedagem compartilhada.
