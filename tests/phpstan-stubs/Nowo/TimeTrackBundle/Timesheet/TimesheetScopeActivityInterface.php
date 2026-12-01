<?php

declare(strict_types=1);

namespace Nowo\TimeTrackBundle\Timesheet;

/**
 * PHPStan stub (since TaskBoard 3.13.0): TimeTrack 2.8's optional scope activity port (Beacon spec 273, TT-6), implemented
 * by a TimesheetScopePolicyInterface service. TaskBoard's period lock bridge checks it with `instanceof` only, so an older
 * TimeTrack (without it) keeps the fail-closed rule. The unit tests load this file when the installed TimeTrack has none.
 */
interface TimesheetScopeActivityInterface
{
    /** Whether the scope keeps timesheets now (false = no lock can exist there). */
    public function hasTimesheets(string $scopeKey): bool;
}
