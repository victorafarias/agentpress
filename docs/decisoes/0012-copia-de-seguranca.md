# 0012. A cópia é um arquivo só, com a chave dentro

**Contexto.** Hospedagem compartilhada não oferece `mysqldump`, tem limite de tempo por processo e pode ter outro banco no destino. Os segredos do site são cifrados com a chave que está em `config.php`: sem ela, uma cópia volta sem senha de e-mail, sem as chaves dos plugins e sem a verificação em duas etapas das pessoas.

**Decisão.**

1. Um `.tar` com o banco em linhas JSON comprimidas, a mídia, os plugins, uma lista de conferência e um arquivo de identificação. As linhas não têm SQL: o destino pode ser MySQL ou MariaDB, com outro prefixo.
2. A chave vai dentro. O arquivo passa a valer tanto quanto o site, e o painel e o manual dizem isso. Por isso só o proprietário baixa, com a senha confirmada, e nenhuma ferramenta de agente devolve o conteúdo nem um endereço para baixar.
3. A cópia e a restauração avançam aos poucos e continuam de onde pararam. Cada passo sempre anda pelo menos um item, senão um servidor lento ficaria parado no mesmo lugar.
4. A restauração mora no instalador, não no painel. Quem mais precisa dela está sem site.
5. Os acessos dos agentes voltam, mas o token está preso ao endereço que o emitiu. Em outro domínio eles não funcionam, e isso é desejado: uma cópia restaurada em um endereço de teste não pode dar acesso a quem tinha acesso ao original.

**Custo.** Quem perde o arquivo perde os segredos. Uma senha por cópia resolveria e criaria outro problema, a senha esquecida no dia do desastre. Fica para quando houver envio automático para fora da hospedagem.
