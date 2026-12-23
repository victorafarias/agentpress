# 0001. Roteador próprio no lugar do symfony/routing

**Contexto.** O núcleo tem menos de cem rotas, quase todas fixas. O `symfony/routing` pediria um compilador de rotas, cache próprio e o componente de configuração.

**Decisão.** Rotas são atributos `#[Route]` nos controladores, lidos por uma classe de 60 linhas. O contêiner compilado guarda a lista de controladores. Endereço fixo vence endereço com parâmetro.

**Custo.** Sem expressões, domínios nem geração de URL por nome. Se um dia forem necessários, o atributo continua igual e só o `Router` muda.
