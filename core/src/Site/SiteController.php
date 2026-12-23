<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Http\HttpError;
use Symfony\Component\HttpFoundation\Response;

final class SiteController
{
    public function page(): Response
    {
        throw new HttpError(404, 'error.not_found');
    }
}
