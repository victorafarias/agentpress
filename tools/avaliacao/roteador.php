<?php

// Servidor embutido do PHP para a avaliação: arquivo público se existir, senão a entrada do sistema.
declare(strict_types=1);

$p = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($p !== '/' && !str_ends_with($p, '.php') && is_file(dirname(__DIR__, 2) . '/public' . $p)) {
    return false;
}
require dirname(__DIR__, 2) . '/public/index.php';
