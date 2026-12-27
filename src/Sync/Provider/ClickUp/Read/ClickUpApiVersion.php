<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Sync\Provider\ClickUp\Read;

/**
 * Since 3.31.0 (ClickUp complete import, hooks beyond tasks): the ClickUp API a {@see ClickUpReadInterface} call goes to.
 * The base URIs are constants, never configurable.
 */
enum ClickUpApiVersion: string
{
    case V2 = 'v2';
    case V3 = 'v3';

    public function baseUri(): string
    {
        return 'https://api.clickup.com/api/' . $this->value . '/';
    }
}
