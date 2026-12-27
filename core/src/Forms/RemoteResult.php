<?php

declare(strict_types=1);

namespace AgentPress\Forms;

/** O que a API externa respondeu, já reduzido ao que o visitante pode ver. Os textos são de terceiros: quem mostra precisa escapar. */
final readonly class RemoteResult
{
    /**
     * @param string $message texto da API; vazio pede o texto padrão
     * @param array<string, string> $fields campo do formulário => problema apontado pela API
     * @param bool $refused a API entendeu e recusou; falso quando ninguém sabe se ela recebeu
     * @param array{label?: string, url?: string} $link o que o dono do site oferece nesta situação, como entrar em uma conta que já existe
     * @param bool $known a mensagem foi escrita pelo dono do site para esta situação
     * @param array<string, mixed> $answer resposta de um envio aceito, inteira: só sai daqui o que redirect_state nomear
     */
    public function __construct(public bool $ok, public string $message = '', public array $fields = [], public bool $refused = false, public bool $repeated = false, public array $link = [], public bool $known = false, #[\SensitiveParameter] public array $answer = [])
    {
    }
}
