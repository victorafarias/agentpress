# API de plugins 1.2

Tudo o que um plugin pode usar do sistema. Página gerada a partir do código.

As classes ficam em `AgentPress\Plugin`. O passo a passo, com um plugin completo, está no guia `plugins`. Para ver os plugins do site:

```json plugin_list
{}
```

## Registro

### Plugin

O que `plugin.php` devolve.

- `register(Registry $r): void`: Diga aqui o que o plugin oferece. Roda em toda página: não consulte o banco nem outros sistemas neste método.

### Registry

Um manipulador é uma função anônima ou `[Classe::class, 'metodo']`. Os parâmetros são preenchidos pelo tipo (`Site`, `Request`, `array` com os dados) ou pelo nome (partes do endereço, argumentos da ferramenta). O construtor da classe pode pedir `Site`.

- `$r->component(string $name, Closure|array $data, bool $live = false): void`: Dados do bloco `components/<nome>`. Recebe os campos do bloco em um `array` e devolve o que o template lê em `data`. Com `live: true` a página não fica em cache; sem isso, chame `$site->refreshPages()` quando os dados mudarem.
- `$r->job(string $name, Closure|array $handler): void`: Trabalho pedido com `$site->jobs->push()`.
- `$r->on(string $event, Closure|array $handler): void`: Ouve um aviso do sistema. Roda pela fila, depois da resposta ao visitante. Se lançar exceção, é repetido até três vezes.
- `$r->route(string $method, string $path, Closure|array $handler, bool $crossSite = false): void`: Endereço público. Partes variáveis entre chaves: `/reservas/{id}`. Devolva uma `Response`. Envios de outros sites são recusados, salvo com `crossSite: true` (avisos de outros sistemas, que você precisa conferir).
- `$r->schedule(string $name, int $everyMinutes, Closure|array $handler): void`: Tarefa periódica, no mínimo a cada 10 minutos. A hora exata não é garantida.
- `$r->tool(Tool $tool): void`: Ferramenta para agentes. Liste o nome também em `tools`, em plugin.json.

## O sistema, em `$site`

### Site

Chega pronto a qualquer manipulador que tenha um parâmetro `Site $site`.

- `$site->content: Content`: Conteúdo publicado.
- `$site->db: Database`: Tabelas do plugin.
- `$site->files: Files`: Arquivos privados.
- `$site->goals: Goals`: Metas.
- `$site->http: Http`: Chamadas a outros sistemas.
- `$site->jobs: Jobs`: Trabalho para depois.
- `$site->log: Log`: Registro para depuração.
- `$site->mail: Mail`: E-mail.
- `$site->settings: Settings`: Configurações do plugin.
- `$site->asset(string $file): string`: Endereço de um arquivo de `assets/`, como `assets/foto.webp`.
- `$site->locale(): string`: Idioma do site, como `pt-BR`.
- `$site->name(): string`: Nome do site.
- `$site->now(): DateTimeImmutable`: Agora, em UTC. Guarde datas em UTC.
- `$site->path(string $path = '/'): string`: Endereço dentro do site, para HTML montado no PHP. Em templates, use `link()`.
- `$site->refreshPages(): void`: Refaz as páginas em cache que mostram blocos deste plugin.
- `$site->timezone(): string`: Fuso do site, como `America/Sao_Paulo`.
- `$site->today(): string`: O dia de hoje no fuso do site, como `2026-05-31`.
- `$site->tooMany(string $what, string $who, int $max, int $seconds): bool`: Conta uma tentativa e diz se `$who` passou de `$max` em `$seconds`. Use em toda rota que grava.
- `$site->url(string $path = '/'): string`: Endereço completo, para e-mails e outros sistemas.

### Database

Só as tabelas declaradas em `tables`, escritas entre chaves: `SELECT * FROM {bookings} WHERE id = ?`. Valores vão sempre em `$params`, nunca dentro do SQL.

- `$site->db->exec(string $sql, array $params = []): int`: INSERT, UPDATE ou DELETE. Devolve quantas linhas mudaram.
- `$site->db->insert(string $table, array $values): int`: Grava uma linha e devolve o número dela. Nome da tabela sem chaves.
- `$site->db->int(string $sql, array $params = []): int`: A primeira coluna da primeira linha, como número inteiro. Bom para COUNT(*).
- `$site->db->lock(string $name, Closure $fn, int $waitSeconds = 5): mixed`: Uma pessoa de cada vez. Use para conferir vaga e gravar sem que duas pessoas fiquem com a mesma.
- `$site->db->row(string $sql, array $params = []): ?array`: A primeira linha, ou nulo.
- `$site->db->rows(string $sql, array $params = []): array`: Todas as linhas.
- `$site->db->transaction(Closure $fn): mixed`: Tudo ou nada. Desfaz se algo lançar exceção.
- `$site->db->update(string $table, array $values, array $where): int`: Muda as linhas em que as colunas de `$where` têm aqueles valores.
- `$site->db->value(string $sql, array $params = []): mixed`: A primeira coluna da primeira linha.

### Settings

Valores de `settings`, em plugin.json. O responsável preenche no painel; o agente, com `plugin_configure`.

- `$site->settings->get(string $name): mixed`: O valor no tipo declarado: texto, número, verdadeiro ou falso.
- `$site->settings->text(string $name): string`: O valor como texto.

### Http

Só HTTPS, e só os domínios de `external_hosts` ou de uma configuração do tipo `url`. Falha de rede não lança exceção: confira `ok()`. Em rotas o visitante espera; prefira uma tarefa.

- `$site->http->get(string $url, array $headers = [], int $timeout = 10): HttpResponse`: Busca um endereço.
- `$site->http->post(string $url, array|string $data, array $headers = [], int $timeout = 10): HttpResponse`: Envia. Um `array` vai como JSON; um texto vai como está.
- `$site->http->request(string $method, string $url, array $headers = [], string $body = '', int $timeout = 10): HttpResponse`: Qualquer método.

### HttpResponse

O que o outro sistema respondeu.

- `$answer->body: string`: Texto recebido. É conteúdo de fora: confira antes de usar.
- `$answer->error: string`: Motivo, quando não houve resposta.
- `$answer->status: int`: Situação HTTP; `0` se não houve resposta.
- `$answer->json(): array`: O corpo como `array`; vazio se não for JSON.
- `$answer->ok(): bool`: Verdadeiro de 200 a 299.

### Mail

Só texto, pela fila do site.

- `$site->mail->owner(string $subject, string $text, string $replyTo = ''): bool`: Para o responsável pelo site.
- `$site->mail->send(string $to, string $subject, string $text, string $replyTo = ''): bool`: Devolve falso se o endereço não é válido ou se o limite acabou.

### Jobs

Trabalho para depois da resposta.

- `$site->jobs->push(string $name, array $data = [], int $delaySeconds = 0): void`: Põe na fila o trabalho registrado com `job()`. `$delaySeconds` adia.

### Goals

Conta um acontecimento na medição do site.

- `$site->goals->reach(string $event, ?float $value = null): void`: Vira meta com `goal_save`, tipo `event`, `match` `<plugin>:<acontecimento>`. Chame na rota, enquanto o visitante espera.

### Content

Só leitura, e só o que é público. Cada item tem `id`, `type`, `title`, `path`, `url` e `fields`.

- `$site->content->entry(string $id): ?array`: Um conteúdo pelo `id`, ou nulo.
- `$site->content->find(string $type, int $limit = 50, array $filters = []): array`: Conteúdos de um tipo. `$filters` compara campos: `['capacity' => 4]`.

### Files

Arquivos que o navegador não alcança. Nomes em minúsculas, com até duas pastas: `notas/2026.pdf`. A pasta do código não aceita escrita.

- `$site->files->delete(string $name): void`: Apaga.
- `$site->files->get(string $name): ?string`: O conteúdo, ou nulo.
- `$site->files->list(string $folder = ''): array`: Nomes dos arquivos de uma pasta.
- `$site->files->put(string $name, string $content): void`: Grava ou substitui. Até 10 MB.

### Log

Fica nos arquivos do site. Não escreva dados de visitantes.

- `$site->log->error(string $message, array $context = []): void`: Anota um problema que o plugin contornou.
- `$site->log->info(string $message, array $context = []): void`: Anota algo.

## Pedidos e respostas

### Request

O pedido que chegou à rota.

- `$request->method: string`: `GET`, `POST` e outros.
- `$request->params: array`: As partes variáveis do endereço.
- `$request->path: string`: O endereço, sem o que vem depois de `?`.
- `$request->body(): string`: O corpo como chegou. Use para conferir assinaturas.
- `$request->data(): array`: Todos os campos.
- `$request->header(string $name): string`: Um cabeçalho, ou texto vazio.
- `$request->input(string $name, string $default = ''): string`: Um campo do formulário ou do JSON, sem espaços nas pontas.
- `$request->ip(): string`: Endereço de rede de quem pediu. Serve para `tooMany()`; não guarde.
- `$request->member(): ?array`: Quem está conectado como membro (`id`, `name`, `email`, `groups`), ou nulo.
- `$request->query(string $name, string $default = ''): string`: Um valor depois de `?`, sem espaços nas pontas.
- `$request->wantsJson(): bool`: Verdadeiro se quem pediu espera JSON.

### Response

O que a rota devolve.

- `$response->body: string`: O corpo.
- `$response->headers: array`: Os cabeçalhos.
- `$response->status: int`: Situação HTTP.
- `$response->title: ?string`: O título, em respostas de `page()`.
- `Response::download(string $content, string $name, string $type = 'application/octet-stream'): self`: Arquivo para baixar.
- `Response::form(Request $request, bool $ok, string $message, array $errors = [], string $redirect = ''): self`: Resposta de formulário. Quem enviou pelo script do site recebe JSON e vê os erros nos campos; os outros veem uma página. `$errors` é `['campo' => 'mensagem']`.
- `$response->header(string $name, string $value): self`: A mesma resposta com mais um cabeçalho. Cookies e cabeçalhos de segurança são do sistema.
- `Response::json(mixed $data, int $status = 200): self`: JSON.
- `Response::page(string $title, string $html, int $status = 200): self`: Uma página com o visual do site: o layout, o tema, o CSS do site, o cabeçalho e o botão de cookies dele. `$html` entra como está: passe `htmlspecialchars()` em tudo o que veio de fora.
- `Response::redirect(string $to): self`: Leva a outro endereço.
- `Response::text(string $text, int $status = 200, string $type = 'text/plain'): self`: Texto puro, ou outro tipo, como `text/calendar`.

## Ferramentas para agentes

### Tool

O agente vê `<plugin>_<nome>` e precisa da permissão `plugin:<plugin>`, que só uma pessoa concede.

- `new Tool(string $name, string $description, array $input, Closure|array $handler, bool $write = false, bool $visitorData = true)`: `$input` é o esquema JSON dos argumentos, como `['properties' => ['day' => ['type' => 'string']], 'required' => ['day']]`. O manipulador devolve um `array`. Marque `write: true` se muda algo. Só use `visitorData: false` se a resposta nunca traz texto escrito por visitantes.

## Avisos do sistema

### Events

Os dados chegam em um `array`.

- `Events::CHANGESET_PUBLISHED (changeset.published)`: Um pacote de mudanças foi publicado: `changeset_id`, `title` e `items`, cada um com `kind`, `id`, `handle`, `title`, `path` e `operation`.
- `Events::FORM_SUBMITTED (form.submitted)`: Um formulário do site chegou e não é spam: `form`, `submission_id`, `page`, `fields` (nome e valor) e `labels`.
- `Events::MEMBER_CONFIRMED (member.confirmed)`: Alguém confirmou o cadastro: `member_id`, `name` e `email`.
- `Events::PERSON_ERASED (person.erased)`: Alguém pediu a exclusão dos próprios dados: `email`. Apague ou anonimize o que o plugin guarda com esse endereço.

## Erros

### PluginError

Lance para recusar um pedido. A mensagem aparece para a pessoa e não conta como falha do plugin.

- `$e->status: int`: Situação HTTP da resposta.
- `new PluginError(string $message, int $status = 422)`: Por exemplo, `throw new PluginError('Escolha outra data.')`.

### DatabaseError

Erro do banco.

- `$e->duplicate: bool`: Verdadeiro quando a linha já existia em uma chave única.

## plugin.json

| Campo | Tipo | Uso |
| --- | --- | --- |
| `name` | string, obrigatório | Nome mostrado no painel. |
| `version` | string, obrigatório | Três números, como `1.0.0`. O sistema acrescenta `+2`, `+3` a cada gravação da mesma versão. |
| `api` | string, obrigatório | Versão da API para a qual foi escrito: `1.1`. Um plugin de `1.0` continua valendo. A categoria `preferences` pede `1.1`. |
| `description` | string | Uma frase sobre o que faz. |
| `tables` | lista de string, até 20 | Tabelas próprias, sem prefixo. Crie em `migrations/001_nome.sql`. |
| `external_hosts` | lista de string, até 30 | Domínios que o PHP chama com `$site->http`, como `api.exemplo.com`. |
| `settings` | lista de object, até 30 | Valores que o responsável preenche no painel. |
| `settings[].name` | string, obrigatório | Nome usado em `$site->settings`. |
| `settings[].label` | string, obrigatório | Rótulo do campo no painel. |
| `settings[].type` | `text`, `long_text`, `number`, `boolean`, `choice`, `url`, `email`, `secret`, obrigatório | `secret` é guardado cifrado e nunca volta a aparecer. |
| `settings[].default` | any | Valor até alguém mudar. Nunca ponha um segredo aqui. |
| `settings[].options` | lista de string, até 40 | Opções do tipo `choice`. |
| `settings[].help` | string | Explicação curta abaixo do campo. |
| `scripts` | lista de object, até 20 | JavaScript do plugin nas páginas do site. |
| `scripts[].file` | string | Um arquivo `.js` de `assets/`. |
| `scripts[].src` | string | Em vez de `file`: endereço de um script de fora. |
| `scripts[].category` | `necessary`, `statistics`, `marketing`, `preferences`, obrigatório | `necessary` só para o que a página precisa para funcionar e que não coleta nada. As outras só carregam para quem aceitou a categoria. |
| `scripts[].on` | string | `all`, ou `component:<nome>` para carregar só onde o bloco aparece. |
| `scripts[].events` | lista de string, até 40 | Os nomes que ele passa a `window.agentpress.track()`. `component_get` mostra quais serviços recebem cada um. Precisa de `"api": "1.2"`. |
| `origins` | object | Endereços de fora que os scripts usam no navegador. O que não estiver aqui é bloqueado. |
| `origins.script` | lista de string, até 20 | Outros scripts que ele carrega. |
| `origins.connect` | lista de string, até 20 | Endereços que chama com `fetch`. |
| `origins.frame` | lista de string, até 20 | Quadros. |
| `origins.image` | lista de string, até 20 | Imagens. |
| `origins.style` | lista de string, até 20 | Folhas de estilo. |
| `origins.font` | lista de string, até 20 | Fontes. |
| `cookies` | lista de object, até 30 | Cookies e outros dados que os scripts guardam no navegador. Aparecem no painel para o responsável. O sistema apaga os cookies de uma categoria quando a pessoa a recusa ou retira o aceite. |
| `cookies[].name` | string, obrigatório | Nome do cookie. |
| `cookies[].category` | `necessary`, `statistics`, `marketing`, `preferences`, obrigatório | A mesma do script que o grava. |
| `cookies[].purpose` | string, obrigatório | Para que serve, no idioma do site. |
| `cookies[].days` | integer, obrigatório | Por quantos dias fica. `0`: até fechar o navegador. |
| `tools` | lista de string, até 30 | Nomes das ferramentas registradas em plugin.php. |
| `rehearse` | lista de object, até 20 | O que experimentar antes de ativar, em cópias das tabelas e sem nada sair do servidor. Cada item tem um de `route`, `event`, `job`, `schedule` ou `tool`. |
| `rehearse[].route` | string | Método e endereço: `POST /reservas`. |
| `rehearse[].event` | string | Um aviso, como `form.submitted`. |
| `rehearse[].job` | string | Um trabalho registrado com `job()`. |
| `rehearse[].schedule` | string | Uma tarefa periódica. |
| `rehearse[].tool` | string | Uma ferramenta, sem o nome do plugin na frente. |
| `rehearse[].data` | object | Campos do formulário, dados do aviso ou do trabalho, ou argumentos da ferramenta. |
| `rehearse[].json` | boolean | Envia `data` como JSON. |
| `rehearse[].expect` | object | O que precisa acontecer. |
| `rehearse[].expect.status` | integer | Situação HTTP esperada. |
| `rehearse[].expect.contains` | string | Texto que precisa aparecer na resposta ou no que o plugin faria (e-mail, chamada). Tem de valer com os dados de verdade do site. |

## Limites

- Tempo por chamada: rota 20 s, bloco 8 s, ferramenta e aviso 30 s, tarefa 45 s.
- Código: até 200 arquivos e 5 MB por versão.
- E-mail: 200 por hora e por plugin. Pedido a uma rota: até 5 MB.
- Um plugin que falha é tirado do ar ou volta à versão anterior sozinho.
