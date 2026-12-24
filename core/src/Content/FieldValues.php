<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\I18n\Formatter;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Text;

/** Confere e normaliza os valores dos campos próprios de um tipo. */
final readonly class FieldValues
{
    public function __construct(private Db $db, private MediaLibrary $media, private HtmlCleaner $html, private Settings $settings)
    {
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $type
     *
     * @return array{array<string, mixed>, list<array{field: string, problem: string}>}
     */
    public function check(array $values, array $type, bool $requireAll = true): array
    {
        $defs = Types::fields($type);
        $out = $problems = [];
        foreach (array_diff(array_keys($values), array_keys($defs)) as $unknown) {
            $problems[] = ['field' => "fields.$unknown", 'problem' => 'this type has no such field. Available: ' . ($defs === [] ? 'none' : implode(', ', array_keys($defs)))];
        }
        foreach ($defs as $name => $d) {
            $v = $values[$name] ?? null;
            if ($v === null || $v === '' || $v === []) {
                if ($requireAll && ($d['required'] ?? false) === true) {
                    $problems[] = ['field' => "fields.$name", 'problem' => 'required'];
                }
                continue;
            }
            if (($d['multiple'] ?? false) === true) {
                $list = [];
                foreach (is_array($v) && array_is_list($v) ? $v : [$v] as $i => $one) {
                    [$ok, $p] = $this->one($one, $d);
                    if ($p !== null) {
                        $problems[] = ['field' => "fields.$name.$i", 'problem' => $p];
                    }
                    $list[] = $ok;
                }
                $out[$name] = array_slice($list, 0, 100);
            } else {
                [$out[$name], $p] = $this->one($v, $d);
                if ($p !== null) {
                    $problems[] = ['field' => "fields.$name", 'problem' => $p];
                }
            }
        }

        return [$out, $problems];
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return array{mixed, string|null}
     */
    private function one(mixed $v, array $d): array
    {
        switch (Data::str($d, 'type')) {
            case 'number':
                if (!is_int($v) && !is_float($v)) {
                    return [null, 'send a number, without quotes or unit'];
                }
                if (isset($d['min']) && $v < $d['min'] || isset($d['max']) && $v > $d['max']) {
                    return [null, 'out of range (' . Data::str($d, 'min', '-∞') . ' to ' . Data::str($d, 'max', '∞') . ')'];
                }

                return [$v, null];
            case 'boolean':
                return is_bool($v) ? [$v, null] : [null, 'send true or false'];
            case 'date':
                $date = is_string($v) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;

                return $date !== false && $date->format('Y-m-d') === $v ? [$v, null] : [null, 'send a date as YYYY-MM-DD'];
            case 'datetime':
                $at = is_string($v) ? self::utc($v, $this->settings->str('site.timezone')) : null;

                return $at === null ? [null, 'send a date and time as YYYY-MM-DDTHH:MM (site time zone) or with an offset'] : [str_replace(' ', 'T', $at) . 'Z', null];
            case 'select':
                return is_string($v) && in_array($v, Data::strings($d, 'options'), true) ? [$v, null] : [null, 'use one of: ' . implode(', ', Data::strings($d, 'options'))];
            case 'image':
                return is_string($v) && $this->media->exists($v) ? [$v, null] : [null, 'send the id of an existing image (media_search or media_upload)'];
            case 'relation':
                $ok = is_string($v) && Ids::isUlid($v) && $this->db->value('SELECT 1 FROM {objects} o JOIN {entries} e ON e.object_id = o.id WHERE o.public_id = ? AND e.type_handle = ? AND o.trashed_at IS NULL', [$v, Data::str($d, 'to')]) !== null;

                return $ok ? [$v, null] : [null, 'send the id of an existing "' . Data::str($d, 'to') . '" entry'];
            case 'url':
                return is_string($v) && HtmlCleaner::safeLink($v) ? [trim($v), null] : [null, 'send an address starting with https://, /, mailto: or tel:'];
            case 'rich_text':
                return is_string($v) ? [$this->html->clean($v), null] : [null, 'send text (basic HTML allowed)'];
            default:
                return is_string($v) || is_int($v) || is_float($v) ? [Text::clean((string) $v, Data::str($d, 'type') === 'text' ? 500 : 20000), null] : [null, 'send text'];
        }
    }

    /** Data escrita no fuso do site (ou com fuso explícito) para o formato do banco, em UTC. */
    public static function utc(string $v, string $tz): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?)?$/D', trim($v)) !== 1) {
            return null;
        }
        try {
            return (new \DateTimeImmutable(trim($v), Formatter::zone($tz)))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * Linhas de ap_entry_index de um campo filtrável.
     *
     * @param array<string, mixed> $d
     *
     * @return list<array{value_string: string|null, value_number: string|null, value_datetime: string|null}>
     */
    public static function index(mixed $value, array $d): array
    {
        $rows = [];
        foreach (is_array($value) ? $value : [$value] as $v) {
            $row = ['value_string' => null, 'value_number' => null, 'value_datetime' => null];
            switch (Data::str($d, 'type')) {
                case 'number':
                    $row['value_number'] = number_format((float) Data::toStr($v, '0'), 6, '.', '');
                    break;
                case 'boolean':
                    $row['value_number'] = $v === true ? '1' : '0';
                    break;
                case 'date':
                    $row['value_datetime'] = Data::toStr($v) . ' 00:00:00';
                    break;
                case 'datetime':
                    $row['value_datetime'] = str_replace(['T', 'Z'], [' ', ''], Data::toStr($v));
                    break;
                default:
                    $row['value_string'] = mb_substr(Data::toStr($v), 0, 190);
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
