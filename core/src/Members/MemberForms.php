<?php

declare(strict_types=1);

namespace AgentPress\Members;

use AgentPress\I18n\Translator;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Theme\PageState;

/** HTML da área de membros, no visual dos formulários do site. */
final readonly class MemberForms
{
    public function __construct(private MemberUrls $urls, private Settings $settings, private Translator $t)
    {
    }

    /** @param array<string, string|int> $params */
    private function t(string $key, array $params = []): string
    {
        return htmlspecialchars($this->t->t($key, $params, $this->settings->str('site.locale')));
    }

    /** O bloco core/login dentro de uma página. Para quem não entrou, é igual para todos e pode ficar em cache. */
    public function block(PageState $s): string
    {
        $s->tag('settings');
        if ($s->member !== null) {
            $s->private = true;

            return '<p>' . $this->t('site.member_hello', ['name' => Data::str($s->member, 'name')]) . '</p>' . $this->links();
        }
        $to = $this->settings->str('members.after_login');

        return $this->login($to === '' || $to === '/' ? Data::str($s->entry ?? [], 'path', '/') : $to, '', '', $s->preview);
    }

    public function links(bool $account = true): string
    {
        return '<div class="acoes">' . ($account ? '<a class="botao" href="' . htmlspecialchars($this->urls->href('account')) . '">' . $this->t('site.member_account') . '</a>' : '')
            . '<form method="post" action="' . htmlspecialchars($this->urls->href('logout')) . '"><button class="botao" type="submit">' . $this->t('site.member_logout') . '</button></form></div>';
    }

    public function login(string $to, string $email = '', string $error = '', bool $disabled = false): string
    {
        return $this->form($this->urls->href('login'), $error, $this->field('email', 'email', 'site.member_email', $email, 'username') . $this->field('password', 'password', 'site.member_password', '', 'current-password')
            . '<input type="hidden" name="para" value="' . htmlspecialchars($to) . '">', 'site.login', $disabled)
            . '<p class="formulario-links"><a href="' . htmlspecialchars($this->urls->href('forgot')) . '">' . $this->t('site.member_forgot') . '</a>'
            . ($this->settings->bool('members.registration') ? ' <a href="' . htmlspecialchars($this->urls->href('register')) . '">' . $this->t('site.member_register') . '</a>' : '') . '</p>';
    }

    /** @param array<string, string> $errors */
    public function register(string $name, string $email, array $errors): string
    {
        $policy = $this->settings->str('privacy.policy_path');

        return $this->form($this->urls->href('register'), $errors[''] ?? '', $this->field('name', 'text', 'site.member_name', $name, 'name', $errors['name'] ?? '') . $this->field('email', 'email', 'site.member_email', $email, 'email', $errors['email'] ?? '')
            . $this->field('password', 'password', 'site.member_password', '', 'new-password', $errors['password'] ?? '', 'password.hint')
            . '<p class="extra" aria-hidden="true"><label>' . $this->t('site.form_trap') . ' <input name="_site" type="text" tabindex="-1" autocomplete="off"></label></p>', 'site.member_register')
            . ($policy === '' ? '' : '<p class="formulario-links"><a href="' . htmlspecialchars($policy) . '">' . $this->t('site.privacy_policy') . '</a></p>');
    }

    public function forgot(): string
    {
        return $this->form($this->urls->href('forgot'), '', $this->field('email', 'email', 'site.member_email', '', 'username'), 'site.member_send_link');
    }

    public function reset(string $token, string $email, string $error): string
    {
        return $this->form($this->urls->href('reset', $token), '', '<input type="hidden" autocomplete="username" value="' . htmlspecialchars($email) . '">' . $this->field('password', 'password', 'site.member_new_password', '', 'new-password', $error, 'password.hint'), 'site.member_save_password');
    }

    public function verify(string $token, string $email, string $error): string
    {
        return $this->form($this->urls->href('verify', $token), '', '<input type="hidden" autocomplete="username" value="' . htmlspecialchars($email) . '">' . $this->field('password', 'password', 'site.member_password', '', 'current-password', $error), 'site.member_confirm')
            . '<p class="formulario-links"><a href="' . htmlspecialchars($this->urls->href('forgot')) . '">' . $this->t('site.member_forgot') . '</a></p>';
    }

    /**
     * @param list<array{slug: string, name: string, until: string|null, active: bool}> $groups
     * @param \Closure(string): string $date
     * @param array<string, string> $errors
     */
    public function account(Member $m, array $groups, \Closure $date, array $errors): string
    {
        $list = '';
        foreach ($groups as $g) {
            $list .= !$g['active'] ? '' : '<li>' . htmlspecialchars($g['name']) . ($g['until'] === null ? '' : ' ' . $this->t('site.member_until', ['date' => $date($g['until'])])) . '</li>';
        }

        return '<p>' . htmlspecialchars($m->email) . '</p>' . ($list === '' ? '' : '<h2>' . $this->t('site.member_groups') . '</h2><ul>' . $list . '</ul>')
            . '<h2>' . $this->t('site.member_change_password') . '</h2>'
            . $this->form($this->urls->href('account'), $errors['geral'] ?? '', '<input type="hidden" name="acao" value="senha"><input type="hidden" autocomplete="username" value="' . htmlspecialchars($m->email) . '">'
                . $this->field('current', 'password', 'site.member_current_password', '', 'current-password', $errors['current'] ?? '') . $this->field('password', 'password', 'site.member_new_password', '', 'new-password', $errors['password'] ?? '', 'password.hint'), 'site.member_save_password')
            . '<h2>' . $this->t('site.member_data') . '</h2><p>' . $this->t('site.member_data_text') . '</p>'
            . '<form method="post" action="' . htmlspecialchars($this->urls->href('account')) . '"><input type="hidden" name="acao" value="exportar"><button class="botao" type="submit">' . $this->t('site.member_export') . '</button></form>'
            . '<details class="apagar"' . (isset($errors['apagar']) ? ' open' : '') . '><summary>' . $this->t('site.member_erase') . '</summary><p>' . $this->t('site.member_erase_text') . '</p>'
            . $this->form($this->urls->href('account'), '', '<input type="hidden" name="acao" value="apagar">' . $this->field('confirm', 'password', 'site.member_current_password', '', 'current-password', $errors['apagar'] ?? ''), 'site.member_erase_now') . '</details>'
            . $this->links(false);
    }

    private function form(string $action, string $error, string $fields, string $submit, bool $disabled = false): string
    {
        return '<form class="formulario" method="post" action="' . htmlspecialchars($action) . '">' . ($error === '' ? '' : '<p class="erro" role="alert">' . htmlspecialchars($error) . '</p>') . $fields
            . '<button class="botao" type="submit"' . ($disabled ? ' disabled' : '') . '>' . $this->t($submit) . '</button></form>';
    }

    private function field(string $name, string $type, string $label, string $value, string $auto, string $error = '', string $hint = ''): string
    {
        $ids = array_filter([$error === '' ? '' : 'e-m-' . $name, $hint === '' ? '' : 'd-m-' . $name]);

        return '<div class="campo"><label for="m-' . $name . '">' . $this->t($label) . '</label><input id="m-' . $name . '" name="' . $name . '" type="' . $type . '" value="' . htmlspecialchars($value) . '" autocomplete="' . $auto . '" maxlength="' . ($type === 'password' ? 1000 : 190) . '" required'
            . ($error === '' ? '' : ' aria-invalid="true"') . ($ids === [] ? '' : ' aria-describedby="' . implode(' ', $ids) . '"') . '>'
            . ($hint === '' ? '' : '<small id="d-m-' . $name . '">' . $this->t($hint) . '</small>') . ($error === '' ? '' : '<small class="erro" id="e-m-' . $name . '">' . htmlspecialchars($error) . '</small>') . '</div>';
    }
}
