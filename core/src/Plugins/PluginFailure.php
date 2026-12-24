<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

/** O código de um plugin falhou. Já foi registrado e, se for o caso, o plugin já voltou à versão anterior. */
final class PluginFailure extends \RuntimeException
{
    public function __construct(public readonly string $slug, public readonly string $point, public readonly string $action, \Throwable $cause)
    {
        parent::__construct('Plugin ' . $slug . ' falhou em ' . $point . ': ' . $cause->getMessage(), 0, $cause);
    }
}
