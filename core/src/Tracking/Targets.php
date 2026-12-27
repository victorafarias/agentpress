<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

use AgentPress\Content\ObjectStore;
use AgentPress\Database\Db;
use AgentPress\Support\Data;

/**
 * O que os eventos esperam achar nas páginas. Um clique em um bloco que não existe ou o envio de um formulário com outro nome nunca contam, e nada
 * na página diz isso. Só olha o que está no ar: um tema ou um plugin também pode desenhar o que falta aqui, então o resultado é aviso, não erro.
 */
final readonly class Targets
{
    /** Ids que o próprio sistema escreve na página. */
    private const OWN = ['conteudo'];

    public function __construct(private ObjectStore $store, private Db $db)
    {
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return list<string> um texto para cada coisa que não foi achada
     */
    public function missing(array $item): array
    {
        $out = [];
        $forms = $this->store->with(null, fn (): array => $this->store->all('form'));
        foreach (Data::maps($item, 'events') as $e) {
            $which = 'event "' . Data::str($e, 'name') . '" of integration "' . Data::str($item, 'id') . '"';
            $form = Data::str($e, 'form');
            if ($form !== '' && !isset($forms[$form])) {
                $out[] = "$which waits for the form \"$form\", and no published form has this id" . ($forms === [] ? '' : ' (there are: ' . implode(', ', array_slice(array_keys($forms), 0, 10)) . ')') . '. Unless a plugin draws it, the event never counts';
            }
            foreach ($this->unseen(Data::str($e, 'selector')) as $what) {
                $out[] = "$which waits for a click on $what, and nothing published has it. Unless the theme or a plugin writes it on the page, the event never counts. "
                    . ($what[0] === '#' ? 'Use the id of a block, as in content_get, for example "#plans a"' : 'core/text drops data-* attributes: point to the id of the block, for example "#plans a", or write the attribute in a component of the site');
            }
        }

        return array_values(array_unique($out));
    }

    /** @return list<string> os endereços das páginas no ar com um formulário que pede uma senha */
    public function passwordPages(): array
    {
        $out = [];
        foreach ($this->store->with(null, fn (): array => $this->store->all('form')) as $handle => $f) {
            if (in_array('password', array_column(Data::maps($f, 'fields'), 'type'), true)) {
                array_push($out, ...$this->db->column("SELECT e.path FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.status = 'published' AND JSON_SEARCH(r.payload, 'one', ?, NULL, '$**.form') IS NOT NULL ORDER BY e.path LIMIT 50", [addcslashes($handle, '\\%_')]));
            }
        }

        return array_values(array_unique(array_filter($out, is_string(...))));
    }

    /**
     * Os #id e [data-*] do seletor que nenhum conteúdo no ar tem.
     *
     * @return list<string>
     */
    private function unseen(string $selector): array
    {
        $out = [];
        preg_match_all('/\[\s*(data-[a-z0-9-]+)/i', $selector, $attributes);
        foreach (array_unique($attributes[1]) as $name) {
            if (!$this->published('payload LIKE ?', '%' . addcslashes($name, '\\%_') . '%')) {
                $out[] = "[$name]";
            }
        }
        // Um # dentro de colchetes ou de aspas é parte de um valor, como em a[href="#planos"].
        preg_match_all('/#([A-Za-z][A-Za-z0-9_-]*)/', (string) preg_replace('/\[[^\]]*\]|"[^"]*"|\'[^\']*\'/', '', $selector), $ids);
        foreach (array_diff(array_unique($ids[1]), self::OWN) as $id) {
            // O id de um bloco é um campo; o de um componente do site está escrito no meio do modelo.
            if (!$this->published("JSON_SEARCH(payload, 'one', ?, NULL, '$**.id') IS NOT NULL", addcslashes($id, '\\%_')) && !$this->published('payload REGEXP ?', '[^a-z-]id=.{0,2}' . $id . '[^A-Za-z0-9_-]')) {
                $out[] = '#' . $id;
            }
        }

        return $out;
    }

    private function published(string $where, string $value): bool
    {
        return $this->db->value("SELECT 1 FROM {objects} o JOIN {revisions} r ON r.id = o.published_revision_id WHERE o.trashed_at IS NULL AND o.kind IN ('entry', 'component', 'template') AND $where LIMIT 1", [$value]) !== null;
    }
}
