# Plugins de referência

Dois plugins **escritos por um agente, só com a documentação** que o próprio site oferece em `guide_read`. Estão aqui como saíram: ninguém ajeitou o código depois.

| Pasta | O que faz | O pedido que o agente recebeu |
| --- | --- | --- |
| [reservas](reservas) | Calendário por quarto, pedido de reserva sem datas cruzadas, e-mail ao responsável | "Crie um calendário de reservas no site da pousada: o hóspede escolhe o quarto e as datas de chegada e saída, o site não pode aceitar duas reservas do mesmo quarto em dias que se cruzam, e eu preciso receber um e-mail a cada pedido; coloque numa página de reservas no menu." |
| [atendimento](atendimento) | Manda cada mensagem do formulário para outro sistema, em JSON assinado | "Sempre que chegar uma mensagem pelo formulário do site, avise o nosso sistema de atendimento mandando os dados em JSON para https://atendimento.example.com/entrada, com uma assinatura HMAC SHA-256 no cabeçalho X-Assinatura, usando uma chave que eu mesma vou preencher no painel." |

O agente foi o Claude Sonnet, em 24/12/2026. O Haiku passou nos mesmos dois cenários. Os números estão em [docs/avaliacoes/0.7.json](../../docs/avaliacoes/0.7.json), e a conversa se repete com:

```
node tools/avaliacao/executar.mjs --modelos sonnet --cenarios reservas,aviso-externo
```

`tests/Integration/ReferencePluginsTest.php` instala os dois a cada mudança do sistema. Se um deles parar de funcionar, a API de plugins quebrou uma promessa.

## Usar em um site

O `reservas` foi feito para a Casa Aroeira: espera um tipo de conteúdo `quarto`, com os campos `hospedes` e `diaria`, e os itens de `rehearse` citam um quarto de lá. Troque o identificador pelo de um quarto do seu site antes de enviar. Peça a um agente, ou compacte a pasta em um .zip e use `plugin_write` com `upload`.
