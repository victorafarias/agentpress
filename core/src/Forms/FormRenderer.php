<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Members\MemberForms;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Theme\PageState;

/** HTML dos formulários do site. Funciona sem script e em página em cache. */
final readonly class FormRenderer
{
    /** Preenchimento automático do navegador, pelo nome do campo. */
    private const AUTOCOMPLETE = [
        'nome' => 'name', 'name' => 'name', 'nome_completo' => 'name', 'full_name' => 'name', 'empresa' => 'organization', 'company' => 'organization', 'cidade' => 'address-level2', 'city' => 'address-level2',
        'cep' => 'postal-code', 'zip' => 'postal-code', 'endereco' => 'street-address', 'address' => 'street-address',
    ];

    public function __construct(private Forms $forms, private MemberForms $members, private Config $config, private Settings $settings, private Translator $t)
    {
    }

    private function t(string $key): string
    {
        return htmlspecialchars($this->t->t($key, [], $this->settings->str('site.locale')));
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $errors campo => texto
     */
    public function render(string $handle, PageState $s, array $values = [], array $errors = []): string
    {
        if ($handle === '_login') {
            return $this->members->block($s);
        }
        $s->tag('form:' . $handle);
        $f = $this->forms->live($handle);
        if ($f === null) {
            $s->errors[] = "form \"$handle\" does not exist";

            return '';
        }
        $s->needsScript = true;
        $p = $f['revision']->payload;
        $html = '';
        foreach (Data::maps($p, 'fields') as $d) {
            $n = Data::str($d, 'name');
            $html .= $this->field($d, $handle, $values[$n] ?? null, $errors[$n] ?? '');
        }
        $consent = Data::str($p, 'consent');
        if ($consent !== '') {
            $e = $errors['_aceite'] ?? '';
            $policy = $this->settings->str('privacy.policy_path');
            $html .= '<div class="campo"><div class="opcao"><input id="f-' . $handle . '-aceite" name="_aceite" type="checkbox" value="1" required' . $this->described($handle, 'aceite', $e, false) . '><label for="f-' . $handle . '-aceite">' . nl2br(htmlspecialchars($consent)) . '</label></div>'
                . ($policy === '' ? '' : '<small><a href="' . htmlspecialchars($this->config->basePath() . $policy) . '">' . $this->t('site.privacy_policy') . '</a></small>') . $this->error($handle, 'aceite', $e) . '</div>';
        }
        $general = $errors[''] ?? '';

        return '<form class="formulario" method="post" action="' . htmlspecialchars($this->config->basePath()) . '/_ap/formulario/' . $handle . '" data-enviar="' . $handle . '">'
            . ($general === '' ? '' : '<p class="erro" role="alert">' . htmlspecialchars($general) . '</p>')
            . $html
            // Armadilha: fica fora da tela e da leitura; só um programa a preenche.
            . '<p class="extra" aria-hidden="true"><label>' . $this->t('site.form_trap') . ' <input name="_site" type="text" tabindex="-1" autocomplete="off"></label></p>'
            . '<input type="hidden" name="_v" value="' . $f['revision']->publicId . '">'
            . '<button class="botao" type="submit"' . ($s->preview ? ' disabled' : '') . '>' . (Data::str($p, 'submit') === '' ? $this->t('site.form_submit') : htmlspecialchars(Data::str($p, 'submit'))) . '</button>'
            . ($s->preview ? '<small>' . $this->t('site.form_preview') . '</small>' : '') . '</form>';
    }

    /** @param array<string, mixed> $d */
    private function field(array $d, string $form, mixed $value, string $error): string
    {
        $name = Data::str($d, 'name');
        $type = Data::str($d, 'type');
        $id = 'f-' . $form . '-' . $name;
        $required = Data::bool($d, 'required');
        $help = Data::str($d, 'help');
        $label = htmlspecialchars(Data::str($d, 'label')) . ($required ? '' : ' <span class="opcional">' . $this->t('site.form_optional') . '</span>');
        $after = ($help === '' ? '' : '<small id="d-' . $id . '">' . htmlspecialchars($help) . '</small>') . $this->error($form, $name, $error);
        $attrs = ($required ? ' required' : '') . $this->described($form, $name, $error, $help !== '');
        $chosen = is_array($value) ? array_map(Data::toStr(...), $value) : [Data::toStr($value)];
        $options = Data::strings($d, 'options');
        if ($type === 'choice' || $type === 'choices') {
            $html = '';
            foreach ($options as $i => $o) {
                $html .= '<div class="opcao"><input id="' . $id . '-' . $i . '" name="' . $name . ($type === 'choices' ? '[]' : '') . '" type="' . ($type === 'choice' ? 'radio' : 'checkbox') . '" value="' . htmlspecialchars($o) . '"' . (in_array($o, $chosen, true) ? ' checked' : '')
                    . ($type === 'choice' && $required ? ' required' : '') . '><label for="' . $id . '-' . $i . '">' . htmlspecialchars($o) . '</label></div>';
            }

            return '<fieldset' . $this->described($form, $name, $error, $help !== '') . ' data-campo="' . $name . '"><legend>' . $label . '</legend>' . $html . $after . '</fieldset>';
        }
        if ($type === 'checkbox') {
            return '<div class="campo"><div class="opcao"><input id="' . $id . '" name="' . $name . '" type="checkbox" value="1"' . ($chosen[0] === '1' ? ' checked' : '') . $attrs . '><label for="' . $id . '">' . $label . '</label></div>' . $after . '</div>';
        }
        $v = htmlspecialchars($chosen[0] ?? '');
        $input = match ($type) {
            'long_text' => '<textarea id="' . $id . '" name="' . $name . '" rows="6" maxlength="' . Submissions::LIMITS['long_text'] . '"' . $attrs . '>' . $v . '</textarea>',
            'select' => '<select id="' . $id . '" name="' . $name . '"' . $attrs . '><option value="">' . $this->t('site.form_choose') . '</option>'
                . implode('', array_map(static fn (string $o): string => '<option' . (in_array($o, $chosen, true) ? ' selected' : '') . '>' . htmlspecialchars($o) . '</option>', $options)) . '</select>',
            default => '<input id="' . $id . '" name="' . $name . '" type="' . (['email' => 'email', 'phone' => 'tel', 'number' => 'number', 'date' => 'date'][$type] ?? 'text') . '" value="' . $v . '"'
                . match ($type) {
                    'email' => ' maxlength="190" autocomplete="email"',
                    'phone' => ' maxlength="40" autocomplete="tel"',
                    'number' => ' step="any"' . (isset($d['min']) ? ' min="' . Data::toStr($d['min']) . '"' : '') . (isset($d['max']) ? ' max="' . Data::toStr($d['max']) . '"' : ''),
                    'date' => '',
                    default => ' maxlength="' . Submissions::LIMITS['text'] . '"' . (isset(self::AUTOCOMPLETE[$name]) ? ' autocomplete="' . self::AUTOCOMPLETE[$name] . '"' : ''),
                } . $attrs . '>',
        };

        return '<div class="campo"><label for="' . $id . '">' . $label . '</label>' . $input . $after . '</div>';
    }

    private function described(string $form, string $name, string $error, bool $help): string
    {
        $ids = array_filter([$error === '' ? '' : "e-f-$form-$name", $help ? "d-f-$form-$name" : '']);

        return ($error === '' ? '' : ' aria-invalid="true"') . ($ids === [] ? '' : ' aria-describedby="' . implode(' ', $ids) . '"');
    }

    private function error(string $form, string $name, string $error): string
    {
        return $error === '' ? '' : '<small class="erro" id="e-f-' . $form . '-' . $name . '">' . htmlspecialchars($error) . '</small>';
    }
}
