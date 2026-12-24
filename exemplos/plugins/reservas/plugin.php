<?php

namespace Plugin\Reservas;

use AgentPress\Plugin\Events;
use AgentPress\Plugin\Plugin;
use AgentPress\Plugin\Registry;

return new class implements Plugin {
    public function register(Registry $r): void
    {
        $r->route('POST', '/reservas-pedir', [Bookings::class, 'add']);
        $r->route('GET', '/reservas-gerir/{id}', [Bookings::class, 'view']);
        $r->route('POST', '/reservas-gerir/{id}', [Bookings::class, 'change']);
        $r->component('calendario', [Bookings::class, 'calendar'], true);
        $r->on(Events::PERSON_ERASED, [Bookings::class, 'erase']);
        $r->schedule('limpar', 1440, [Bookings::class, 'tidy']);
    }
};
