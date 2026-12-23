# 0006. A prévia de componente fica fora do painel

**Contexto.** A tela Aparência mostra cada componente em um quadro. O painel recusa abrir em quadro, e essa regra não deve ter exceção.

**Decisão.** A prévia é um endereço público, `/_ap/componente`, com assinatura que vale por um dia e a política de conteúdo do site. Ela só mostra o exemplo do componente e o tema, nunca conteúdo do site. O quadro usa `sandbox`, sem permissão de script.

**Custo.** Quem recebe o endereço vê o componente até a assinatura vencer. O conteúdo é o mesmo que o visitante já vê no site.
