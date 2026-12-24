<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** O arquivo plugin.php devolve um objeto deste tipo. */
interface Plugin
{
    public function register(Registry $r): void;
}
