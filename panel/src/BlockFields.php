<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\ObjectStore;
use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\ComponentCheck;
use AgentPress\Theme\Icons;

/**
 * Os campos de um bloco, feitos do esquema do componente: do núcleo, do site ou de um plugin.
 * Do plugin só se lê o esquema. Nada dele é executado aqui.
 *
 * Um campo só é gravado quando o que chegou é diferente do que a tela mostrou. Assim, abrir e salvar sem mexer
 * não muda nada, nem o que a tela mostra de outro jeito, como um texto com formatação.
 *
 * @phpstan-import-type Field from AdjustFields
 */
final readonly class BlockFields
{
    /** Linhas em branco para itens novos: na lista do bloco e em uma lista dentro de um item. */
    private const BLANK_ROWS = [3, 1];
    /** A partir daqui, um texto sem limite no esquema ganha um campo de várias linhas. */
    private const LONG = 120;

    /** @param bool $draft se o que se lê volta para a tela, por causa de um erro, e não para o site */
    public function __construct(private Translator $t, private ObjectStore $store, private AdjustFields $base, private bool $draft = false)
    {
    }

    /**
     * Para mostrar de novo o que a pessoa preencheu. O item que ela tirou deixa o lugar marcado: sem isso, os outros
     * mudariam de posição no próximo envio, e o que a tela não mostra de um item iria parar em outro.
     */
    public function draft(): self
    {
        return new self($this->t, $this->store, $this->base, true);
    }

    /**
     * @param array<array-key, string> $options
     *
     * @return Field
     */
    private function make(string $name, string $kind, string $label, mixed $value, array $options = []): array
    {
        return ['nome' => $name, 'tipo' => $kind, 'rotulo' => $label, 'valor' => $value, 'opcoes' => $options, 'dica' => '', 'proprio' => '', 'falta' => false];
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $props
     *
     * @return list<Field>
     */
    public function props(string $component, array $schema, array $props): array
    {
        return $this->object($component, [], $schema, $props, 'props', true);
    }

    /**
     * Os campos que a tela não mostra, pelo nome.
     *
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    public function hidden(string $component, array $schema): array
    {
        return array_values(array_unique($this->left($component, [], $schema)));
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private function left(string $component, array $path, array $schema): array
    {
        $out = [];
        foreach (Data::map($schema, 'properties') as $k => $s) {
            $s = Data::toMap($s);
            $here = [...$path, $k];
            array_push($out, ...(!self::drawn($component, $k, $s) ? [$this->label($component, $here, $s)] : $this->left($component, $here, Data::str($s, 'type') === 'array' ? Data::map($s, 'items') : $s)));
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed>
     */
    public function readProps(string $component, array $post, array $schema, array $before): array
    {
        return $this->readObject($component, [], $schema, $post, $before, true);
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $value
     * @param bool $top o site só aplica o padrão do esquema nos campos de fora: nos de dentro, mostrá-lo seria mentira
     *
     * @return list<Field>
     */
    private function object(string $component, array $path, array $schema, array $value, string $at, bool $top): array
    {
        $out = [];
        foreach (Data::map($schema, 'properties') as $k => $s) {
            $s = Data::toMap($s);
            if (!self::drawn($component, $k, $s)) {
                continue;
            }
            $here = [...$path, $k];
            $v = $value[$k] ?? ($top ? $s['default'] ?? null : null);
            $required = in_array($k, Data::strings($schema, 'required'), true);
            $field = match (self::shape($s)) {
                'group' => $this->make("{$at}[$k]", 'group', $this->label($component, $here, $s), $this->object($component, $here, $s, Data::toMap($v), "{$at}[$k]", false)),
                'rows' => $this->rows($component, $here, $s, $v, "{$at}[$k]"),
                default => $this->leaf($component, $here, $s, $v, "{$at}[$k]", $v === null || (!$required && !($top && isset($s['default'])))),
            };
            // Um campo que já estava vazio não trava quem veio mudar outro.
            $falta = $top && $required && ($field['valor'] !== '' || !array_key_exists($k, $value));
            $out[] = ['falta' => $falta, 'dica' => $this->hint($component, $here, $s, $field)] + $field;
        }

        return $out;
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $s
     *
     * @return Field
     */
    private function rows(string $component, array $path, array $s, mixed $v, string $at): array
    {
        $items = Data::map($s, 'items');
        $list = is_array($v) ? array_values($v) : [];
        $n = count($list);
        // Um item novo que nasceria sem algo obrigatório que a tela não mostra só o agente consegue criar.
        $blank = array_filter(Data::strings($items, 'required'), static fn (string $k): bool => !self::drawn($component, $k, Data::toMap(Data::map($items, 'properties')[$k] ?? []))) === [] ? self::BLANK_ROWS[count($path) > 1 ? 1 : 0] : 0;
        $total = max($n, min($n + $blank, Data::int($s, 'maxItems', PHP_INT_MAX)));
        $rows = $titles = [];
        for ($i = $shown = 0; $i < $total; ++$i) {
            $row = $list[$i] ?? null;
            if ($i < $n && $row === null) {
                $rows[] = [$this->make("{$at}[$i]", 'hidden', '', '')];
                $titles[] = '';
                continue;
            }
            ++$shown;
            $rows[] = self::shape($items) === 'group'
                ? $this->object($component, $path, $items, Data::toMap($row), "{$at}[$i]", false)
                : [$this->leaf($component, $path, $items, $row, "{$at}[$i]", true)];
            $name = $i < $n ? Text::excerpt(self::name($items, $row), 80) : '';
            $titles[] = match (true) {
                $i >= $n => $this->t->t('adjust.new_row'),
                $name === '' => $this->t->t('adjust.row', ['number' => $shown]),
                default => $this->t->t('adjust.row_named', ['number' => $shown, 'text' => $name]),
            };
        }

        return $this->make($at, 'rows', $this->label($component, $path, $s), $rows, $titles);
    }

    /**
     * O primeiro texto de um item, para a pessoa saber qual é qual.
     *
     * @param array<string, mixed> $s
     */
    private static function name(array $s, mixed $row): string
    {
        foreach (is_array($row) ? Data::map($s, 'properties') : [] as $k => $sub) {
            $sub = Data::toMap($sub);
            $text = Data::str($sub, 'type') === 'string' && !isset($sub['enum']) && in_array(Data::str($sub, 'kind'), ['', 'richtext'], true) ? trim(html_entity_decode(strip_tags(Data::str(Data::toMap($row), $k)), ENT_QUOTES | ENT_HTML5)) : '';
            // Um selo ou um ícone não diz qual é o item.
            if ($text !== '' && !in_array($k, ['badge', 'icon'], true)) {
                return $text;
            }
        }

        return '';
    }

    /**
     * Um campo da tela, feito do esquema de uma propriedade.
     *
     * @param list<string> $path
     * @param array<string, mixed> $s
     * @param bool $blank se "nada escolhido" é uma opção
     *
     * @return Field
     */
    private function leaf(string $component, array $path, array $s, mixed $v, string $at, bool $blank): array
    {
        $k = self::last($path);
        $label = $this->label($component, $path, $s);
        $type = Data::str($s, 'type');
        $kind = Data::str($s, 'kind');
        $text = self::shown($component, $s, $v);
        $limits = ['min' => Data::toStr($s['minimum'] ?? ''), 'max' => Data::toStr($s['maximum'] ?? '')];

        return match (true) {
            $type === 'boolean' => $this->make($at, 'check', $label, $text === '1'),
            isset($s['enum']) => $this->make($at, 'select', $label, $text, self::kept($text, $this->options($component, $path, $s, $blank))),
            self::picked($component, $k) => $this->make($at, 'select', $label, $text, $this->names($k, $text)),
            $kind === 'icon' => $this->make($at, 'select', $label, $text, $this->names('icon', $text)),
            $kind === 'media' => $this->make($at, 'select', $label, $text, $this->base->images($text)),
            $type === 'integer' => $this->make($at, 'number', $label, $text, $limits),
            $type === 'number' && self::core($component) => $this->make($at, 'select', $label, $text, $this->steps($s, $text)),
            $type === 'number' => $this->make($at, 'number', $label, $text, $limits + ['step' => 'any']),
            $type === 'array' && self::short($component, $s) => $this->make($at, 'text', $label, $text),
            $type === 'array', $type === 'object', $kind === 'richtext', Data::int($s, 'maxLength') > 200, mb_strlen($text) > self::LONG, str_contains($text, "\n") => $this->make($at, 'textarea', $label, $text),
            default => $this->make($at, 'text', $label, $text),
        };
    }

    /**
     * O valor como a tela o mostra. É também a régua para saber se alguém mexeu.
     *
     * @param array<string, mixed> $s
     */
    private static function shown(string $component, array $s, mixed $v): string
    {
        $text = match (true) {
            Data::str($s, 'type') === 'boolean' => $v === true ? '1' : '',
            Data::str($s, 'kind') === 'param_map' => AdjustFields::mapText(Data::toMap($v)),
            Data::str($s, 'type') === 'array' => implode(self::short($component, $s) ? ', ' : "\n", array_map(self::line(...), is_array($v) ? array_values($v) : [])),
            Data::str($s, 'kind') === 'richtext' => self::plain(Data::toStr($v)),
            default => Data::toStr($v),
        };

        return self::norm($text);
    }

    /** O navegador troca as quebras de linha, e o espaço das pontas não é conteúdo. */
    private static function norm(mixed $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", Data::toStr($text)));
    }

    /**
     * O que chegou é o que a tela tinha mostrado?
     *
     * @param array<string, mixed> $s
     */
    private function same(string $component, string $k, array $s, mixed $post, mixed $old): bool
    {
        if (!self::drawn($component, $k, $s)) {
            return true;
        }
        if (self::shape($s) === 'group') {
            foreach (Data::map($s, 'properties') as $sub => $part) {
                if (!$this->same($component, $sub, Data::toMap($part), Data::toMap($post)[$sub] ?? null, Data::toMap($old)[$sub] ?? null)) {
                    return false;
                }
            }

            return true;
        }
        if (self::shape($s) === 'rows') {
            [$post, $list, $items] = [is_array($post) ? $post : [], is_array($old) ? array_values($old) : [], Data::map($s, 'items')];
            foreach ($list as $i => $row) {
                if (self::dropped($items, $post[$i] ?? null) || !$this->same($component, $k, $items, $post[$i] ?? null, $row)) {
                    return false;
                }
            }

            return array_filter(array_diff_key($post, $list), static fn (mixed $row): bool => self::filled($component, $items, $row)) === [];
        }

        // Só uma caixa deixa de chegar quando está vazia. Outro campo que não veio não estava na tela.
        return ($post === null && Data::str($s, 'type') !== 'boolean') || self::norm($post) === self::shown($component, $s, $old);
    }

    /**
     * O lugar de um item que já tinha sido tirado antes de um erro.
     *
     * @param array<string, mixed> $items
     */
    private static function dropped(array $items, mixed $given): bool
    {
        return $given === '' && self::shape($items) === 'group';
    }

    /** Há alguma coisa preenchida, escolhida ou marcada? */
    private static function touched(mixed $row): bool
    {
        return is_array($row) ? array_filter($row, self::touched(...)) !== [] : ($row === true || self::norm($row) !== '');
    }

    /**
     * O item existe? Onde há textos, só um ícone, uma opção ou uma caixa marcada não basta: a linha conta como em branco,
     * e quem apagou os textos de um item quis tirá-lo.
     *
     * @param array<string, mixed> $s esquema do item
     */
    private static function filled(string $component, array $s, mixed $v): bool
    {
        if (self::shape($s) !== 'group' || !self::weighs($component, '', $s)) {
            return self::touched($v);
        }
        foreach (Data::map($s, 'properties') as $k => $part) {
            $part = Data::toMap($part);
            if (self::weighs($component, $k, $part) && self::filled($component, $part, Data::toMap($v)[$k] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $s */
    private static function weighs(string $component, string $k, array $s): bool
    {
        return match (self::shape($s)) {
            'group' => array_filter(Data::map($s, 'properties'), static fn (mixed $p, string $sub): bool => self::weighs($component, $sub, Data::toMap($p)), ARRAY_FILTER_USE_BOTH) !== [],
            'rows' => true,
            default => ComponentCheck::editable($s) && Data::str($s, 'type') !== 'boolean' && !isset($s['enum']) && Data::str($s, 'kind') !== 'icon' && !self::picked($component, $k),
        };
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $post
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed> o de antes, com o que mudou
     */
    private function readObject(string $component, array $path, array $schema, array $post, array $before, bool $top): array
    {
        $out = $before;
        foreach (Data::map($schema, 'properties') as $k => $s) {
            $s = Data::toMap($s);
            $default = $top ? $s['default'] ?? null : null;
            $old = $before[$k] ?? $default;
            // Uma caixa desmarcada também é resposta. Obrigatória, ela precisa ser gravada mesmo sem ninguém mexer.
            $owed = Data::str($s, 'type') === 'boolean' && !array_key_exists($k, $before) && in_array($k, Data::strings($schema, 'required'), true);
            if (!$owed && $this->same($component, $k, $s, $post[$k] ?? null, $old)) {
                continue;
            }
            $v = $this->read($component, [...$path, $k], $s, $post[$k] ?? null, $old);
            // O vazio sai do bloco, a não ser que isso trouxesse o padrão de volta ou fizesse faltar uma lista que pode ser vazia.
            $keep = match ($v) {
                null => false,
                '' => !in_array($default, [null, ''], true),
                [] => !in_array($default, [null, []], true) || (Data::str($s, 'type') === 'array' && in_array($k, Data::strings($schema, 'required'), true)),
                default => true,
            };
            if ($keep || ($this->draft && is_array($v) && $v !== [])) {
                $out[$k] = $v;
            } else {
                unset($out[$k]);
            }
        }

        return $out;
    }

    /**
     * O que veio de um campo, no tipo que o esquema pede. O que não dá para converter segue como texto, para a conferência recusar e a tela mostrar de novo.
     *
     * @param list<string> $path
     * @param array<string, mixed> $s
     */
    private function read(string $component, array $path, array $s, mixed $post, mixed $old): mixed
    {
        $k = self::last($path);
        if (self::shape($s) === 'group') {
            // Quem apagou os textos de um botão quis tirar o botão, mesmo que sobre uma opção marcada.
            return self::filled($component, $s, $old) && !self::filled($component, $s, $post) ? [] : $this->readObject($component, $path, $s, Data::toMap($post), Data::toMap($old), false);
        }
        if (self::shape($s) === 'rows') {
            return $this->readRows($component, $path, Data::map($s, 'items'), is_array($post) ? $post : [], is_array($old) ? array_values($old) : []);
        }
        $v = self::norm(is_array($post) ? '' : $post);

        return match (true) {
            Data::str($s, 'type') === 'boolean' => $v === '1',
            Data::str($s, 'kind') === 'param_map' => AdjustFields::readMap($v) ?: null,
            Data::str($s, 'type') === 'array' => self::readLines($component, $s, $v, is_array($old) ? array_values($old) : []),
            Data::str($s, 'kind') === 'richtext' => self::rich($v),
            default => self::scalar($s, $v),
        };
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $items
     * @param array<array-key, mixed> $post
     * @param list<mixed> $old
     *
     * @return list<mixed> sem as linhas deixadas em branco
     */
    private function readRows(string $component, array $path, array $items, array $post, array $old): array
    {
        $k = self::last($path);
        $out = [];
        foreach ($old as $i => $row) {
            $given = $post[$i] ?? null;
            $gone = self::dropped($items, $given);
            if (!$gone && $this->same($component, $k, $items, $given, $row)) {
                $out[] = $row;
            } elseif (!$gone && (self::filled($component, $items, $given) || !self::filled($component, $items, $row))) {
                $out[] = $this->row($component, $path, $items, $given, $row);
            } elseif ($this->draft) {
                $out[] = null;
            }
        }
        foreach (array_diff_key($post, $old) as $given) {
            if (self::filled($component, $items, $given)) {
                $out[] = $this->row($component, $path, $items, $given, null);
            }
        }

        return $out;
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $items
     */
    private function row(string $component, array $path, array $items, mixed $post, mixed $old): mixed
    {
        return self::shape($items) === 'group' ? $this->readObject($component, $path, $items, Data::toMap($post), Data::toMap($old), false) : $this->read($component, $path, $items, $post, $old);
    }

    /**
     * @param array<string, mixed> $s
     * @param list<mixed> $old
     *
     * @return list<mixed> o item em que ninguém mexeu volta como era, mesmo que a tela o mostre de outro jeito
     */
    private static function readLines(string $component, array $s, string $text, array $old): array
    {
        $known = [];
        foreach ($old as $item) {
            $known[self::line($item)] = $item;
        }
        $lines = array_filter(array_map(trim(...), preg_split(self::short($component, $s) ? '/[\s,;]+/' : '/\R/', $text) ?: []), static fn (string $x): bool => $x !== '');

        return array_map(static fn (string $x): mixed => $known[$x] ?? self::scalar(Data::map($s, 'items'), $x), array_values($lines));
    }

    private static function line(mixed $item): string
    {
        return trim((string) preg_replace('/\s*\R\s*/', ' ', Data::toStr($item)));
    }

    /** @param array<string, mixed> $s */
    private static function scalar(array $s, string $v): mixed
    {
        return match (true) {
            $v === '' => Data::str($s, 'type') === 'string' ? '' : null,
            Data::str($s, 'type') === 'integer' && preg_match('/^-?\d{1,15}$/D', $v) === 1 => (int) $v,
            Data::str($s, 'type') === 'number' && is_numeric(str_replace(',', '.', $v)) => str_replace(',', '.', $v) + 0,
            default => $v,
        };
    }

    /**
     * Um valor só, um grupo de campos ou uma lista em que cada item tem os próprios campos.
     *
     * @param array<string, mixed> $s
     *
     * @return 'leaf'|'group'|'rows'
     */
    private static function shape(array $s): string
    {
        return match (true) {
            Data::str($s, 'type') === 'object' && Data::str($s, 'kind') === '' => 'group',
            Data::str($s, 'type') === 'array' && (Data::str($s, 'items.type') === 'object' || isset(Data::map($s, 'items')['enum']) || in_array(Data::str($s, 'items.kind'), ['media', 'icon', 'richtext'], true)) => 'rows',
            default => 'leaf',
        };
    }

    private static function core(string $component): bool
    {
        return str_starts_with($component, 'core/');
    }

    /** No núcleo, estes nomes são de coisas que o site já tem. Em outro componente, "menu" pode ser o do restaurante. */
    private static function picked(string $component, string $k): bool
    {
        return self::core($component) && in_array($k, ['icon', 'menu', 'form'], true);
    }

    /** @param array<string, mixed> $s */
    private static function drawn(string $component, string $k, array $s): bool
    {
        return ComponentCheck::editable($s) || self::picked($component, $k);
    }

    /** @param list<string> $path */
    private static function last(array $path): string
    {
        return $path === [] ? '' : $path[count($path) - 1];
    }

    /**
     * Uma lista de nomes técnicos do núcleo vai em uma linha, com vírgulas. As outras têm frases, e vão uma por linha.
     *
     * @param array<string, mixed> $s
     */
    private static function short(string $component, array $s): bool
    {
        return self::core($component) && Data::int($s, 'items.maxLength') <= 60;
    }

    /**
     * O nome de um campo. No núcleo vem das traduções, do mais específico para o mais geral. Nos outros, de quem escreveu o esquema.
     *
     * @param list<string> $path
     * @param array<string, mixed> $s
     */
    public function label(string $component, array $path, array $s): string
    {
        $key = self::core($component) ? $this->key('adjust.f_', $component, $path) : '';
        $title = trim(Data::str($s, 'title'));

        return $key !== '' ? $this->t->t($key) : ($title !== '' ? $title : ucfirst(str_replace('_', ' ', self::last($path))));
    }

    /**
     * De core/pricing, items, action, label: pricing_items_action_label, items_action_label, action_label e label.
     *
     * @param list<string> $path
     */
    private function key(string $family, string $component, array $path): string
    {
        for ($parts = [basename($component), ...$path]; $parts !== []; array_shift($parts)) {
            if ($this->t->has($family . implode('_', $parts))) {
                return $family . implode('_', $parts);
            }
        }

        return '';
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $s
     * @param Field $field
     */
    private function hint(string $component, array $path, array $s, array $field): string
    {
        // A descrição do núcleo é escrita para o agente, em inglês.
        $key = self::core($component) ? str_replace('adjust.f_', 'adjust.d_', $this->key('adjust.f_', $component, $path)) : '';
        $out = [self::core($component) ? ($key !== '' && $this->t->has($key) ? $this->t->t($key) : '') : trim(Data::str($s, 'description'))];
        if ($field['tipo'] === 'rows') {
            $photo = Data::str($s, 'items.kind') === 'media' || in_array('media', array_map(static fn (mixed $p): string => Data::str(Data::toMap($p), 'kind'), Data::map($s, 'items.properties')), true);
            $out[] = $this->t->t($photo ? 'adjust.rows_remove_image' : 'adjust.rows_remove');
            $out[] = in_array($this->t->t('adjust.new_row'), $field['opcoes'], true) ? $this->t->t('adjust.rows_add') : '';
        } elseif ($field['tipo'] === 'textarea' && Data::str($s, 'kind') === 'richtext') {
            $out[] = $this->t->t(self::tagged(Data::toStr($field['valor'])) ? 'adjust.html_hint' : 'adjust.rich_hint');
        } elseif ($field['tipo'] === 'textarea' && Data::str($s, 'type') === 'array') {
            $out[] = $this->t->t('adjust.lines_hint');
        }

        return implode(' ', array_filter($out, static fn (string $x): bool => $x !== ''));
    }

    /**
     * @param list<string> $path
     * @param array<string, mixed> $s
     *
     * @return array<string, string>
     */
    private function options(string $component, array $path, array $s, bool $blank): array
    {
        $values = array_map(Data::toStr(...), is_array($s['enum'] ?? null) ? array_values($s['enum']) : []);
        if (self::core($component)) {
            return $this->base->options($values, basename($component) . '_' . self::last($path), $blank);
        }

        return ($blank ? ['' => $this->t->t('adjust.v_default')] : []) + array_combine($values, $values);
    }

    /**
     * Uma escolha que saiu da lista continua à mostra, para abrir e salvar não a trocar pela primeira.
     *
     * @param array<array-key, string> $options
     *
     * @return array<array-key, string>
     */
    private static function kept(string $now, array $options): array
    {
        return $now === '' || isset($options[$now]) ? $options : $options + [$now => $now];
    }

    /** @return array<string, string> */
    private function names(string $kind, string $now): array
    {
        $labels = $this->store->all($kind);
        $all = $kind === 'icon' ? Icons::names($this->store) : array_map(strval(...), array_keys($labels));
        $out = ['' => $this->t->t('adjust.v_no_' . $kind)];
        foreach (array_unique([...$all, ...($now === '' ? [] : [$now])]) as $n) {
            $out[$n] = Data::str($labels[$n] ?? [], 'name', $n);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<array-key, string> de meio em meio, mais a que já estava
     */
    private function steps(array $s, string $now): array
    {
        $out = ['' => $this->t->t('adjust.v_no_rating')];
        for ($n = Data::float($s, 'minimum', 0.5); $n <= Data::float($s, 'maximum', 5); $n += 0.5) {
            $out[(string) $n] = Formatter::number($n, $this->t->locale(), fmod($n, 1) === 0.0 ? 0 : 1);
        }

        return $now === '' || isset($out[$now]) ? $out : $out + [$now => Formatter::number((float) $now, $this->t->locale(), 1)];
    }

    /** Texto simples para quem não escreve HTML. O que tem mais do que parágrafos aparece como está. */
    private static function plain(string $html): string
    {
        $text = preg_match('#^\s*(<p>[^<]*</p>\s*)*$#D', $html) === 1 ? trim(html_entity_decode((string) preg_replace('#\s*</p>\s*#', "\n\n", str_replace('<p>', '', $html)), ENT_QUOTES | ENT_HTML5)) : $html;

        // Um texto que fala de HTML viraria HTML na volta.
        return self::tagged($text) ? $html : $text;
    }

    private static function tagged(string $text): bool
    {
        return preg_match('#</?[a-z][^>]*>#i', $text) === 1;
    }

    private static function rich(string $text): string
    {
        return $text === '' || self::tagged($text) ? $text : implode('', array_map(static fn (string $p): string => '<p>' . htmlspecialchars(trim($p), ENT_NOQUOTES) . '</p>', preg_split('/\n{2,}/', $text) ?: []));
    }

    /**
     * O que muda conforme de onde a pessoa veio: textos por parâmetro do endereço e campanha nos links.
     *
     * @param array<string, mixed> $b
     * @param array<string, mixed> $def
     *
     * @return list<Field>
     */
    public function visit(array $b, array $def): array
    {
        $out = [$this->base->field('visit[keep_campaign]', 'check', 'visit_campaign', Data::bool($b, 'keep_campaign'))];
        $texts = self::texts($def);
        if ($texts === []) {
            return $out;
        }
        $names = ['' => $this->t->t('adjust.v_choose')];
        foreach ($texts as $k => $s) {
            $names[$k] = $this->label(Data::str($def, 'handle'), [$k], $s);
        }
        $rows = [];
        foreach (Data::map($b, 'by_param.cases') as $value => $changes) {
            foreach (array_intersect_key(Data::toMap($changes), $texts) as $k => $v) {
                $rows[] = [(string) $value, (string) $k, self::shown(Data::str($def, 'handle'), $texts[$k], $v)];
            }
        }
        $list = [];
        for ($i = 0; $i < count($rows) + self::BLANK_ROWS[0]; ++$i) {
            [$value, $k, $text] = $rows[$i] ?? ['', '', ''];
            $list[] = [$this->base->field("visit[rows][$i][value]", 'text', 'visit_value', $value), $this->base->field("visit[rows][$i][prop]", 'select', 'visit_prop', $k, $names), $this->base->field("visit[rows][$i][text]", 'textarea', 'visit_text', $text)];
        }

        return [...$out, $this->base->field('visit[param]', 'text', 'visit_param', Data::str($b, 'by_param.param')), $this->base->field('visit[rows]', 'rows', 'visit_rows', $list)];
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $b
     * @param array<string, mixed> $def
     *
     * @return array<string, mixed> {param, cases}, ou vazio
     */
    public function readVisit(array $post, array $b, array $def): array
    {
        $param = trim(Data::str($post, 'param'));
        $texts = self::texts($def);
        $before = array_map(Data::toMap(...), Data::map($b, 'by_param.cases'));
        // Uma troca que a tela não mostra, como a de um botão, continua como o agente deixou.
        $cases = array_map(static fn (array $c): array => array_diff_key($c, $texts), $before);
        foreach (Data::map($post, 'rows') as $r) {
            $r = Data::toMap($r);
            [$value, $k, $text] = [trim(Data::str($r, 'value')), Data::str($r, 'prop'), self::norm(Data::str($r, 'text'))];
            if ($value !== '' && isset($texts[$k])) {
                $old = $before[$value][$k] ?? null;
                $cases[$value][$k] = $old !== null && self::shown(Data::str($def, 'handle'), $texts[$k], $old) === $text ? $old : (Data::str($texts[$k], 'kind') === 'richtext' ? self::rich($text) : $text);
            }
        }
        $cases = array_filter($cases, static fn (array $c): bool => $c !== []);

        return $param === '' || $cases === [] ? [] : ['param' => $param, 'cases' => $cases];
    }

    /**
     * @param array<string, mixed> $def
     *
     * @return array<string, array<string, mixed>> os textos de um bloco que podem mudar por parâmetro
     */
    private static function texts(array $def): array
    {
        if (($def['container'] ?? false) === true || Data::str($def, 'handle') === 'core/redirect') {
            return [];
        }

        return array_filter(array_diff_key(array_map(Data::toMap(...), Data::map($def, 'schema.properties')), ['form' => 1, 'menu' => 1, 'question_param' => 1]), static fn (array $s): bool => Data::str($s, 'type') === 'string' && !isset($s['enum']) && in_array(Data::str($s, 'kind'), ['', 'richtext'], true));
    }

    /**
     * Um problema da conferência, em palavras de quem está na tela: qual campo e por quê. A conferência fala com o agente, em inglês.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $props
     * @param string $field caminho que a conferência apontou, como items.1.answer
     *
     * @return array{chave: string, params: array<string, string|int>}|null nulo quando a tela já tem um texto próprio para o campo
     */
    public function problem(string $component, array $schema, array $props, string $field): ?array
    {
        if (self::core($component) && in_array(explode('.', $field)[0], ['param_map', 'keep_params', 'to'], true) && Data::get($props, $field) !== null) {
            return null;
        }
        [$s, $v, $path, $names] = [$schema, $props, [], []];
        foreach ($field === '' ? [] : explode('.', $field) as $part) {
            $v = is_array($v) ? $v[$part] ?? null : null;
            if (Data::str($s, 'type') === 'array') {
                $s = Data::map($s, 'items');
                $names[] = $this->t->t('adjust.path_item', ['number' => (int) $part + 1]);
            } else {
                $s = Data::toMap(Data::map($s, 'properties')[$part] ?? []);
                $path[] = $part;
                $names[] = $this->label($component, $path, $s);
            }
        }
        if (Data::str($s, 'type') === 'object' && Data::str($s, 'kind') === '') {
            $v = Data::toMap($v);
            foreach (Data::strings($s, 'required') as $k) {
                if (!isset($v[$k])) {
                    return $this->reason('p_required', [...$names, $this->label($component, [...$path, $k], Data::toMap(Data::map($s, 'properties')[$k] ?? []))]);
                }
            }
            $extra = array_diff_key($v, Data::map($s, 'properties'));

            return $extra === [] ? $this->reason('p_other', $names) : $this->reason('p_extra', [...$names, (string) array_key_first($extra)]);
        }
        $size = is_array($v) ? count($v) : mb_strlen(Data::toStr($v));
        [$min, $max] = is_array($v) ? ['minItems', 'maxItems'] : ['minLength', 'maxLength'];

        return match (true) {
            $v === null, $v === '' => $this->reason('p_required', $names),
            in_array(Data::str($s, 'type'), ['integer', 'number'], true) => match (true) {
                !is_int($v) && !is_float($v) => $this->reason('p_number', $names),
                isset($s['minimum']) && $v < Data::float($s, 'minimum') => $this->reason('p_min', $names, ['limit' => Data::toStr($s['minimum'])]),
                isset($s['maximum']) && $v > Data::float($s, 'maximum') => $this->reason('p_max', $names, ['limit' => Data::toStr($s['maximum'])]),
                default => $this->reason('p_other', $names),
            },
            isset($s[$max]) && $size > Data::int($s, $max) => $this->reason(is_array($v) ? 'p_many' : 'p_long', $names, ['limit' => Data::int($s, $max), 'now' => $size]),
            isset($s[$min]) && $size < Data::int($s, $min) => $this->reason(is_array($v) ? 'p_few' : 'p_short', $names, ['n' => Data::int($s, $min)]),
            isset($s['enum']) => $this->reason('p_choice', $names),
            Data::str($s, 'kind') === 'link' => $this->reason(HtmlCleaner::safeLink(Data::toStr($v)) && !self::core($component) ? 'p_other' : 'p_link', $names),
            Data::str($s, 'kind') === 'media' => $this->reason('p_image', $names),
            Data::str($s, 'kind') === 'icon' => $this->reason('p_icon', $names),
            default => $this->reason('p_other', $names),
        };
    }

    /**
     * @param list<string> $names
     * @param array<string, string|int> $params
     *
     * @return array{chave: string, params: array<string, string|int>}
     */
    private function reason(string $key, array $names, array $params = []): array
    {
        return ['chave' => 'adjust.' . $key, 'params' => ['field' => implode(', ', $names)] + $params];
    }
}
