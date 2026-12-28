<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Twig\Fixture;

use Nowo\TaskBoardBundle\Support\UserLabel;

function shown(object $user): string
{
    return UserLabel::of($user) . UserLabel::display($user);
}

namespace Nowo\TaskBoardBundle\Import\Fixture;

use Nowo\TaskBoardBundle\Support\UserLabel;

function matched(object $user): string
{
    return UserLabel::of($user);
}
