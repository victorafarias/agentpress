# Publicar uma versão

Para a pessoa responsável pelo projeto. As chaves privadas nunca entram no repositório, na integração contínua nem no computador onde um agente de IA trabalha.

## Uma vez só: criar as chaves

Em um terminal seu, sem agente aberto, com a pasta de cada chave em um pendrive diferente:

```text
node tools/assinar.mjs gerar principal D:/cofre
node tools/assinar.mjs gerar reserva E:/cofre
node tools/assinar.mjs registrar D:/cofre/principal.json E:/cofre/reserva.json
```

Cada chave tem a própria senha, digitada na hora. Guarde os dois pendrives em lugares físicos diferentes e as senhas em um gerenciador.

O último comando grava só as partes públicas em `core/release.json`. Confira o arquivo e envie essa mudança como qualquer outra. **Faça isso antes da primeira versão publicada:** um site só confia nas chaves que vieram na versão que ele instalou.

`tools/assinar.mjs` não tem dependências. Se preferir, copie-o para um computador sem internet e assine lá.

## Uma vez só: abrir o repositório

Os sites instalados buscam as versões na página de publicações do GitHub, sem entrar em conta nenhuma. Enquanto o repositório for privado, eles recebem "não encontrado" e ficam sem atualização. Abra o repositório antes da primeira versão, ou mude `system.update_url` para outro endereço antes de gerar o pacote.

## A cada versão

1. Mude `Version::CURRENT` em `core/src/Kernel/Version.php` e escreva a parte da versão em `CHANGELOG.md`, em português e inglês.
2. Se a versão corrige uma falha de segurança, ponha o número dela em `secure_since`, em `core/release.json`. Os sites abaixo dela vão instalá-la sozinhos. Só use para isso.
3. Junte as mudanças à `main` e crie a etiqueta `v` seguida da versão, como `v0.9.1`.
4. Espere o fluxo **Publicar**. Ele roda todos os testes, gera o pacote, o põe à prova nos três servidores, atualiza até ele cada versão já publicada e deixa um rascunho com o ZIP e o SHA-256.
5. Gere o pacote na sua máquina, a partir da mesma etiqueta:

```text
git checkout v0.9.1
tools/empacotar.sh
```

6. Assine, informando o SHA-256 que está no rascunho. O programa recusa se o pacote feito aqui não for igual ao de lá:

```text
node tools/assinar.mjs assinar build/agentpress-0.9.1.zip --chave D:/cofre/principal.json --confere <sha256 do rascunho> --notas notas.json
```

`notas.json` tem uma frase por idioma, que aparece no painel: `{"pt-BR": "…", "en": "…"}`.

7. Envie `build/agentpress-atualizacao.json` para o rascunho, ao lado do ZIP, e publique. Os sites procuram o arquivo da publicação mais recente uma vez por dia.

Não marque como pré-lançamento, nem no beta: o endereço que os sites consultam ignora essas versões.

Uma versão publicada não muda. Para corrigir, publique outra.

## Se a chave principal vazar ou se perder

1. Crie outra: `node tools/assinar.mjs gerar principal D:/cofre --nome principal-2`
2. Autorize a troca com a reserva:

```text
node tools/assinar.mjs trocar --reserva E:/cofre/reserva.json --nova D:/cofre/principal-2.json --motivo "O que houve"
```

3. Envie as mudanças de `core/release.json` e `tools/pacote/trocas.json`, e publique uma versão nova, assinada com a chave nova. Os sites instalados aceitam a troca e recusam a chave antiga dali em diante.

Enquanto a versão nova não sai, quem tem a chave vazada só consegue enganar um site se também controlar a página de publicações. Troque a senha do GitHub primeiro.

Se a reserva vazar, faça o mesmo com `--nova-reserva`. Se as duas se perderem, não há atualização automática possível: cada site precisa receber o ZIP à mão.

## O que foi ensaiado

O caminho inteiro, com chaves descartáveis, em `tools/pacote/atualizacao.mjs`: pacote com um byte trocado, troca da principal pela reserva em um site instalado e recusa da chave antiga.
