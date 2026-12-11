<?php

namespace Plugins\G7\Builder\Http\Controllers;

use App\Helpers\ResponseHelper;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public icon and image controllers' answer: the streamed file the store found, else 404 with the plugin's message
 * key.
 */
trait StoredFileAnswer
{
    private function fileOr404(?Response $file, string $notFoundKey): Response
    {
        return $file ?? ResponseHelper::error($notFoundKey, 404, domain: 'g7-builder');
    }
}
