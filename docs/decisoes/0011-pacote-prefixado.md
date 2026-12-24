# 0011. O pacote leva as dependências com outro nome

**Contexto.** Quem instala não tem Composer: o ZIP precisa trazer tudo. E um plugin pode trazer a própria versão de uma biblioteca que o núcleo também usa. No PHP, duas versões da mesma classe não convivem no mesmo processo.

**Decisão.**

1. O empacotador reescreve as dependências com o PHP-Scoper: `Twig\Environment` vira `AgentPressVendor\Twig\Environment`. O nome original fica livre para os plugins. Só o namespace `AgentPress` não muda, porque `AgentPress\Plugin` é a API pública.
2. O contêiner de serviços já vai compilado, porque muita hospedagem não deixa gravar PHP ou apaga o que foi gravado.
3. O mesmo código gera o mesmo ZIP, byte a byte: datas fixas e ordem fixa. Assim quem assina compara o pacote feito na própria máquina com o da integração contínua, e a assinatura vale para o que o código diz.
4. O que só o pacote pode quebrar é testado no pacote: `tools/pacote/conferir.mjs` instala o ZIP nos três servidores, executa os comandos do manual e carrega um Twig 2 ao lado do 3.

**Custo.** O código que roda na hospedagem não é o que está no repositório, letra por letra. Um erro de reescrita só aparece no pacote, então os testes de unidade não bastam. O PHP-Scoper tem o próprio `composer.json`, em `tools/pacote`, para não entrar na lista de dependências do sistema.
