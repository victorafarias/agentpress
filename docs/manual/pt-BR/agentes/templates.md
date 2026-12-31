# Modelos de página

Como um tipo de página é arrumado em volta dos blocos.

A maioria dos sites não precisa de modelo próprio: o tema base cobre páginas, posts, itens de qualquer tipo, listas, busca e página não encontrada. Mude só quando a própria arrumação precisa mudar em todas as páginas de um tipo. Para uma página só, o guia `layout` tem barras laterais, grades e estilos.

```json changeset_open
{"title": "Página de projeto"}
```

```json content_type_save
{"changeset_id": "CHANGESET_ID", "handle": "projeto", "label": "Projeto", "label_plural": "Projetos", "fields": [{"name": "ano", "type": "number", "label": "Ano"}, {"name": "fotos", "type": "image", "multiple": true}]}
```

Chame `template_save` só com o nome para ler o modelo atual e partir dele.

```json template_save
{"changeset_id": "CHANGESET_ID", "name": "entry:projeto"}
```

```json template_save
{
  "changeset_id": "CHANGESET_ID", "name": "entry:projeto",
  "template": "<article class=\"miolo ficha\">\n  <header class=\"artigo-topo\"><h1>{{ entry.title }}</h1>{% if entry.fields.ano %}<p>{{ entry.fields.ano }}</p>{% endif %}</header>\n  {{ content() }}\n  {% if entry.fields.fotos %}<ul class=\"fotos\">{% for f in entry.fields.fotos %}<li>{{ image(f, {sizes: '50vw'}) }}</li>{% endfor %}</ul>{% endif %}\n</article>",
  "css": ".fotos { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; padding: 0; list-style: none; }"
}
```

Para mudar um trecho do CSS, use `css_edits`, com a `revision` devolvida em `base_revision`. Cada `old_text` precisa aparecer uma vez só, e o resto fica igual:

```json template_save
{"changeset_id": "CHANGESET_ID", "name": "entry:projeto", "base_revision": "REVISION", "css_edits": [{"old_text": "gap: 1rem", "new_text": "gap: 1.5rem"}]}
```

`reset: true` volta ao tema base.

## Nomes e variáveis

| Nome | Recebe |
| --- | --- |
| `layout` | `site`. Precisa de `{{ content() }}`, onde entra a página. Use `menu(site.header_menu)`. `show_header` e `show_footer` são falsos na página com `hide_header` ou `hide_footer`: ponha o topo dentro de `{% if show_header %}` e o rodapé dentro de `{% if show_footer %}` |
| `page`, `post`, `entry`, `entry:<tipo>`, `custom-<nome>` | `entry` (`title`, `url`, `summary`, `cover`, `fields`, `details`, `terms`, `published_at`), `archive` (`url`, `title`). Precisa de `{{ content() }}`, onde entram os blocos. `canvas` é verdadeiro na página com `canvas_mode`: ponha a classe `miolo--canvas` ao lado de `miolo` e deixe de fora o que não é bloco |
| `archive`, `archive:<tipo>` | `title`, `description`, `items` (mesma forma de `entry`), `total`, `pager` (`page`, `pages`, `previous`, `next`) |
| `search` | `query`, `items`, `total` |
| `not_found` | `path` |
| `gate` | Aparece no lugar de uma página restrita: `entry` (só `title` e `url`), `member` (quem entrou e não tem acesso, ou nulo), `login` (endereço) |
| `system` | Respostas de formulário e páginas da conta de membro: `title`, `text`. Precisa ter `{{ content() }}` |

- A classe `miolo` no elemento de fora mantém as margens do site. Dentro dela, os blocos podem ser largos ou ocupar a tela toda.
- Para o cabeçalho ou o espaço do topo ser outro em todas as páginas de um modelo, use `templates` em `theme_update`, no guia `theme`: `{"templates": {"archive": {"header_position": "fixed", "top_space": "none"}}}`. Uma página ainda decide por si em `page_style`. A medida que chega ao CSS é `--miolo-topo`.
- O cabeçalho que fica na tela é o primeiro `<header>` do `layout`, antes do `<main>`. Ponha `data-topo` em outro elemento para escolhê-lo, ou `data-topo="sticky"`, `"fixed"` ou `"static"` para decidir no layout, no lugar de `shape`. O que `templates` ou uma página escolher vale mais. Ele precisa estar direto na página, sem elemento em volta: um cabeçalho `sticky` sai junto com o elemento em que está. `site.header_position` diz como ele fica nesta página, sem contar o que está escrito no `data-topo`.
- Valem as mesmas regras de Twig e CSS do guia de componentes. Regras que vários modelos e componentes dividem entram em `base_css`, no guia `theme`.
- O link que reabre o aviso de cookies é `{% if site.cookie_link %}<button type="button" data-abrir-consentimento hidden>{{ text('cookie_choices') }}</button>{% endif %}`. `site.cookie_link` é falso com o aviso desligado e quando o botão do tema, em um canto, toma o lugar dele. O texto é o de `cookie_button`.
- Se um modelo falha no site, o visitante vê a versão do tema base. A prévia mostra o motivo no fim da página.
