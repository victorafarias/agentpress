<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\EntrySearch;
use AgentPress\Content\FieldValues;
use AgentPress\Content\Types;
use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;

/**
 * Os campos que o tipo dá a cada item: preço, prazo, foto. A tela mostra todos, também os que o site não mostra.
 * São descritos como o esquema de um componente, para a tela de um bloco e esta tratarem um valor do mesmo jeito.
 *
 * @phpstan-import-type Field from AdjustFields
 */
final readonly class TypeFields
{
    /** O nome do componente nos métodos de BlockFields: não é do núcleo, e o rótulo vem do tipo. */
    private const AS = 'campo';
    private const MAX_CHOICES = 200;

    public function __construct(private BlockFields $blocks, private EntrySearch $search, private Settings $settings, private Translator $t)
    {
    }

    /**
     * @param array<string, mixed> $type
     * @param array<string, mixed> $values
     *
     * @return list<Field>
     */
    public function form(array $type, array $values): array
    {
        $out = [];
        $defs = array_values(Types::fields($type));
        foreach ($this->blocks->props(self::AS, $this->schema($type), $this->local($type, $values)) as $i => $f) {
            $d = $defs[$i];
            if ($d['type'] === 'date' || $d['type'] === 'datetime') {
                $f['tipo'] = $d['type'] === 'date' ? 'date' : 'datetime-local';
            } elseif ($d['type'] === 'relation') {
                $f = $this->named($f, $this->titles(Data::str($d, 'to')));
            }
            if (($d['show_on_page'] ?? true) === false) {
                $f['dica'] = trim($f['dica'] . ' ' . $this->t->t('adjust.internal_field'));
            }
            $out[] = $f;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $type
     * @param array<string, mixed> $post
     * @param array<string, mixed> $before
     *
     * @return array<string, mixed> só o que mudou, no formato de content_update: null limpa o campo
     */
    public function read(array $type, array $post, array $before): array
    {
        $before = $this->local($type, $before);
        $after = $this->blocks->readProps(self::AS, $post, $this->schema($type), $before);
        $out = [];
        foreach (array_keys(Types::fields($type)) as $name) {
            if (($after[$name] ?? null) !== ($before[$name] ?? null)) {
                $out[$name] = $after[$name] ?? null;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $type
     * @param array<string, mixed> $values o que estava na tela
     *
     * @return array{chave: string, params: array<string, string|int>}|null
     */
    public function problem(array $type, array $values, string $field): ?array
    {
        return $this->blocks->problem(self::AS, $this->schema($type), $values, $field);
    }

    /**
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    private function schema(array $type): array
    {
        $properties = $required = [];
        foreach (Types::fields($type) as $name => $d) {
            $one = match (Data::str($d, 'type')) {
                'number' => ['type' => 'number'] + array_filter(['minimum' => $d['min'] ?? null, 'maximum' => $d['max'] ?? null], static fn (mixed $v): bool => $v !== null),
                'boolean' => ['type' => 'boolean'],
                'image' => ['type' => 'string', 'kind' => 'media'],
                'url' => ['type' => 'string', 'kind' => 'link'],
                'rich_text' => ['type' => 'string', 'kind' => 'richtext'],
                'long_text' => ['type' => 'string', 'maxLength' => 20000],
                'select' => ['type' => 'string', 'enum' => Data::strings($d, 'options')],
                'relation' => ['type' => 'string', 'enum' => array_keys($this->titles(Data::str($d, 'to')))],
                default => ['type' => 'string'],
            };
            $unit = Data::str($d, 'unit');
            $about = ['title' => Data::str($d, 'label') . ($unit === '' ? '' : " ($unit)"), 'description' => Data::str($d, 'help')];
            $properties[$name] = $about + (($d['multiple'] ?? false) === true ? ['type' => 'array', 'items' => $one, 'maxItems' => 100] : $one);
            if (($d['required'] ?? false) === true) {
                $required[] = $name;
            }
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => $required];
    }

    /**
     * Data e hora no fuso do site, como o campo do navegador as escreve.
     *
     * @param array<string, mixed> $type
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function local(array $type, array $values): array
    {
        foreach (Types::fields($type) as $name => $d) {
            $utc = $d['type'] === 'datetime' ? FieldValues::utc(Data::str($values, $name), 'UTC') : null;
            if ($utc !== null) {
                $values[$name] = Clock::parse($utc)->setTimezone(Formatter::zone($this->settings->str('site.timezone')))->format('Y-m-d\TH:i');
            }
        }

        return $values;
    }

    /** @return array<string, string> id => título dos itens que um campo de relação pode escolher */
    private function titles(string $type): array
    {
        $out = [];
        foreach ($this->search->find(['type' => $type, 'statuses' => ['published'], 'sort' => ['by' => 'title']], self::MAX_CHOICES, 0, false)['rows'] as $r) {
            $out[Data::str($r, 'public_id')] = Data::str($r, 'title');
        }

        return $out;
    }

    /**
     * Troca o id pelo título em cada escolha de um campo de relação.
     *
     * @param Field $f
     * @param array<string, string> $titles
     *
     * @return Field
     */
    private function named(array $f, array $titles): array
    {
        if ($f['tipo'] === 'rows' && is_array($f['valor'])) {
            $f['valor'] = array_map(static fn (mixed $row): array => array_map(static function (mixed $leaf) use ($titles): array {
                $leaf = Data::toMap($leaf);

                return ['opcoes' => self::rename(Data::map($leaf, 'opcoes'), $titles)] + $leaf;
            }, is_array($row) ? $row : []), $f['valor']);
        } else {
            $f['opcoes'] = self::rename($f['opcoes'], $titles);
        }

        return $f;
    }

    /**
     * @param array<array-key, mixed> $options
     * @param array<string, string> $titles
     *
     * @return array<array-key, string>
     */
    private static function rename(array $options, array $titles): array
    {
        $out = [];
        foreach ($options as $id => $label) {
            $out[$id] = $titles[$id] ?? Data::toStr($label);
        }

        return $out;
    }
}
