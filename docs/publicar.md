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

Feito em 26/12/2026.

Os sites instalados buscam as versões na página de publicações do GitHub, sem entrar em conta nenhuma. Enquanto o repositório for privado, eles recebem "não encontrado" e ficam sem atualização. Abra o repositório antes da primeira versão, ou mude `system.update_url` para outro endereço antes de gerar o pacote.

## A cada versão

1. Mude `Version::CURRENT` em `core/src/Kernel/Version.php`, escreva a parte da versão em `CHANGELOG.md`, em português e inglês, e crie `docs/versoes/<versão>.json`, com uma frase por idioma: é o que aparece no painel de quem vai atualizar.
2. Se a versão corrige uma falha de segurança, ponha o número dela em `secure_since`, em `core/release.json`. Os sites abaixo dela vão instalá-la sozinhos. Só use para isso.
3. Junte as mudanças à `main` e crie a etiqueta `v` seguida da versão, como `v0.9.1`.
4. Espere o fluxo **Publicar**. Ele roda todos os testes, gera o pacote, o põe à prova nos três servidores, atualiza até ele cada versão já publicada e deixa um rascunho com o ZIP, o SHA-256, a sonda e a medição. Enquanto a versão for 0.x, também ensaia a passagem para a 1.0.
5. Gere o pacote na sua máquina, a partir da mesma etiqueta, em uma pasta nova. Precisa do Git, do Node e do Docker aberto. No Windows, use o PowerShell:

```text
git clone --branch v0.9.1 https://github.com/victorafarias/agentpress.git agentpress-0.9.1
cd agentpress-0.9.1
& "C:\Program Files\Git\bin\bash.exe" tools/empacotar.sh
```

No Linux e no macOS, a última linha é só `tools/empacotar.sh`. No fim ela mostra o SHA-256, que precisa ser igual ao do rascunho.

6. Conecte o pendrive da chave principal, sem agente de IA aberto, e assine no mesmo terminal, trocando a letra da unidade se for outra. O programa pede a senha da chave e recusa se o pacote feito aqui não for igual ao de lá:

```text
node tools/assinar.mjs assinar build/agentpress-0.9.1.zip --chave D:/cofre/principal.json --confere <sha256 do rascunho> --notas docs/versoes/0.9.1.json
```

No Windows, a senha só é aceita no PowerShell ou no Prompt de Comando, e não na janela do Git Bash.

7. Retire o pendrive. Envie `build/agentpress-atualizacao.json` para o rascunho, ao lado do ZIP, e publique. Esse arquivo é público e não contém a chave. Os sites procuram o arquivo da publicação mais recente uma vez por dia.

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
