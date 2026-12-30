# Componentes

Crie um bloco próprio quando nenhum dos que existem serve.

Veja `component_list` antes. Um componente tem campos (`schema`), um `template` em Twig restrito, `css` e um `example`.

```json changeset_open
{"title": "Componente de horários"}
```

```json component_save
{
  "changeset_id": "CHANGESET_ID",
  "handle": "site/horarios",
  "label": "Horários",
  "description": "Tabela de dias e horários. Use nas páginas de contato.",
  "schema": {
    "type": "object",
    "properties": {
      "titulo": {"type": "string", "title": "Título", "maxLength": 80},
      "dias": {"type": "array", "title": "Dias e horários", "minItems": 1, "maxItems": 7, "items": {"type": "object", "properties": {"dia": {"type": "string", "title": "Dia"}, "horas": {"type": "string", "title": "Horário"}}, "required": ["dia", "horas"]}}
    },
    "required": ["dias"]
  },
  "template": "{% if props.titulo %}<h2>{{ props.titulo }}</h2>{% endif %}\n<dl class=\"horas\">{% for d in props.dias %}<div><dt>{{ d.dia }}</dt><dd>{{ d.horas }}</dd></div>{% endfor %}</dl>",
  "css": ".horas { display: grid; gap: 0.5rem; margin: 0; }\n.horas div { display: flex; justify-content: space-between; border-bottom: var(--fio) solid var(--linha); }\ndd { margin: 0; color: var(--texto-suave); }",
  "example": {"titulo": "Recepção", "dias": [{"dia": "Segunda a sexta", "horas": "8h às 20h"}, {"dia": "Sábado", "horas": "8h às 22h"}]}
}
```

Depois, use como qualquer outro bloco:

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Horários", "blocks": [{"component": "site/horarios", "props": {"dias": [{"dia": "Todos os dias", "horas": "8h às 20h"}]}}]}
```

## Campos que uma pessoa edita

Quem administra o site muda pelo painel, sem você, os textos de qualquer bloco que tenha campos. O formulário é montado com o `schema`:

- Ponha cada texto, preço, botão, link e imagem em um campo. O que está escrito no `template` só muda por você.
- Divida a página em blocos por seção, e não em um bloco só. Para listas, como perguntas ou planos, use `array` com `items` do tipo `object`.
- Escreva em cada campo um `title`, no idioma do site: é o nome que a pessoa lê. Em `description` cabe uma dica. Sem `title`, aparece o nome do código, e `component_save` avisa.
- Todo campo do `schema` precisa mudar algo na página. Um campo que o `template` não lê vira um aviso, com o nome dele, em `warnings` de `component_save` e `component_get`, e em `site_diagnose`. Em um plugin, vale também o que a função de dados lê, e o aviso aparece ao gravar e ao ativar. O aviso não impede nada.
- Use `default` para o texto que vale enquanto ninguém muda, e `maxLength` onde um texto longo desarruma o desenho.
- Ficam fora da tela `"kind": "html"`, `"kind": "handle"` e um `object` sem `properties`. Nada disso se perde quando a pessoa salva.
- A mudança da pessoa vai ao ar na hora. Se você tinha um pacote aberto com a mesma página, ele é recusado com `revision_conflict`: leia a página de novo com `content_get` e refaça a sua parte.

## Twig restrito

- Marcas: `if`, `for`, `set`. Sem `include`, `extends` nem macros.
- Filtros: `abs`, `capitalize`, `date`, `default`, `escape`, `excerpt`, `first`, `join`, `keys`, `last`, `length`, `lower`, `merge`, `nl2br`, `number`, `replace`, `reverse`, `round`, `slice`, `slug`, `sort`, `split`, `striptags`, `title`, `trim`, `upper`, `url_encode`.
- Funções: `image(id, {sizes, alt, dark})`, `image_url(id)`, `rich(html)`, `link(endereço)`, `children()`, `entries({type, limit, sort, direction, filters, terms})`, `entry(id)`, `menu(identificador)`, `icon(nome, texto, nome_no_escuro)`, `embed(endereço_do_vídeo)`, `map(endereço)`, `cycle`, `max`, `min`, `range`.
- Variáveis: `props`, `site` (`name`, `home`, `locale`), `entry` (a página: `title`, `url`, `fields`) e `block` (`id`, `children`).
- Tudo que sai com `{{ }}` é escapado. Para um campo de texto com HTML, ponha `"kind": "richtext"` no esquema e mostre com `rich()`.
- Para imagens, use `"kind": "media"` e `image()`. Para endereços, `"kind": "link"` e `link()`. Para ícones, `"kind": "icon"` e `icon()`: os nomes estão em `icon_list`.

## CSS

- Cada regra vale só dentro do componente. `:scope` é o elemento de fora dele. Uma regra de que vários componentes precisam entra uma vez em `base_css` do tema, que carrega antes deles: com o mesmo seletor, vale a do componente. Para mudar um componente por fora, há `custom_css`, que carrega depois. Veja o guia `theme`.
- Use as variáveis do tema, para o componente seguir a identidade: `--fundo`, `--superficie`, `--texto`, `--texto-suave`, `--linha`, `--link`, `--destaque`, `--sobre-destaque`, `--realce`, `--sobre-realce`, `--fonte-titulo`, `--fonte-texto`, `--raio-p`, `--raio-g`, `--fio`, `--ritmo` e os tamanhos `--t-1`, `--t1`, `--t2`, `--t3`.
- `--destaque` é o fundo dos botões e pode não ser legível como texto. Para links e textos de destaque, use `--link`.
- Todo texto precisa de contraste 4,5:1 com o fundo, inclusive o de itens passados ou esgotados. `--texto-suave` já tem; `opacity` sobre texto tira.
- Uma área que rola sozinha precisa de `tabindex="0" role="region"` e `aria-label`, para quem usa teclado.
- Classes prontas: `botao`, `botao-leve`, `prosa` e `so-leitor` (só leitores de tela recebem).
- `@media`, `@container` e `@keyframes` funcionam. `@import`, `@font-face`, `position: fixed` e endereços externos, não. Para outra fonte, declare o arquivo dela em `fonts` do tema, no guia `theme`, e use a família em `font-family`. Para prender um bloco à tela, use o `style` do bloco, no guia `layout`.
- O `template` pode ter até 40 KB, e o CSS, até 60 KB. Conta só o que você escreve.
- Sem scripts, atributos de evento, atributos `style` nem iframes. Para comportamento, é preciso um plugin. Para contar cliques, rolagem ou envios no Google, na Meta e em outros, não: veja o guia `tracking`.

## O link que pula para o conteúdo

Toda página começa com o link "Ir para o conteúdo", que só aparece para quem usa a tecla Tab. Em uma página sem cabeçalho, como a de `canvas_mode`, um componente com navegação própria pode trazer o dele. Declare isso com `"capabilities": ["skip-link"]` em `component_save`, ou em `component.json` de um plugin, e o do sistema sai:

`<a class="pular" href="#{{ block.id }}-inicio">Ir para o conteúdo</a> … <div id="{{ block.id }}-inicio" tabindex="-1">`

- O link precisa ser o primeiro ponto do componente em que a tecla Tab para, e o destino vem depois dele. A classe `pular` dá a mesma aparência do link do sistema.
- O componente precisa ser o primeiro bloco da página. Se não for, ou se a página mostrar o cabeçalho, o link do sistema fica, e a prévia avisa.
- `site_diagnose` lista as páginas com dois links desses. Ele reconhece os não declarados pelo texto ou pela classe.
- `"capabilities": []` desfaz a declaração.
