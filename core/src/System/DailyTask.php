<?php

declare(strict_types=1);

namespace AgentPress\System;

interface DailyTask
{
    public function daily(): void;
}
