# 0013. A atualização troca a pasta inteira, e a versão anterior vigia a nova

**Contexto.** O site se atualiza sozinho em servidores onde ninguém está olhando. O processo pode morrer em qualquer linha: limite de tempo, falta de memória, queda da máquina. Copiar arquivo por arquivo deixaria, no meio, um sistema com metade de cada versão.

**Decisão.**

1. A versão nova é extraída ao lado, em `agentpress-nova`. A troca são duas renomeações: `agentpress` vira `agentpress-anterior` e a nova toma o lugar. O `index.php` da pasta pública sabe o que fazer se encontrar só a anterior.
2. Por até 15 minutos a versão nova fica em prova, e quem decide é o código da anterior, em `core/guard.php`. Um erro fatal ou cinco respostas 500 trazem a anterior de volta, na mesma visita sempre que possível. O código novo não julga a si mesmo: ele pode ser justamente o que está quebrado.
3. **Migrações só acrescentam.** O que uma versão deixa de usar sai do banco na seguinte. Assim a anterior funciona com o banco novo, e voltar não exige restaurar dados nem perde o que os visitantes enviaram nesse meio-tempo.
4. Uma migração interrompida continua do comando em que parou, porque MySQL e MariaDB não desfazem alteração de tabela.
5. O pacote é assinado com Ed25519. A chave principal assina versões. A de reserva só serve para autorizar a troca da principal, e as trocas acompanham todas as versões seguintes. Cada uso tem um texto próprio antes do conteúdo, para a assinatura de um não valer no outro.
6. Correção de segurança é marcada no código, em `secure_since` de `core/release.json`: "quem está abaixo desta versão tem uma falha conhecida". Quem pulou a versão da correção também a recebe.
7. Se a hospedagem não deixa o site chamar a si mesmo, a prova é feita pelas primeiras visitas.

**Custo.** Duas cópias do sistema em disco, 27 MB cada, até a próxima atualização. Renomear ou apagar uma coluna leva duas versões. E quem perder as duas chaves perde a atualização automática de todos os sites instalados: a saída seria cada pessoa enviar o ZIP à mão.

O ensaio está em `tools/pacote/atualizacao.mjs`: interrompe em cada etapa, com cinco tipos de versão defeituosa, nos três servidores, enquanto alguém visita o site sem parar.
