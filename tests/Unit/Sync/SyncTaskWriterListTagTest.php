<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Sync;

use Nowo\TaskBoardBundle\Sync\ListTagBaseline;
use PHPUnit\Framework\TestCase;

/**
 * Audit ZPY-v2 N1: whether a tags baseline predates the list tag no longer depends on where the list tag sits among the
 * row's tags — it is compared by value. Since 3.28.0 (audit ZQA nit) through {@see ListTagBaseline}, no reflection.
 */
final class SyncTaskWriterListTagTest extends TestCase
{
    public function testTheListTagIsComparedByValueWhereverItSits(): void
    {
        $own = ['ux', 'api'];
        $old = [ListTagBaseline::hash(['api', 'ux']), 'local'];

        self::assertTrue(ListTagBaseline::predates($old, ['ux', 'api', 'list:Ideas'], $own, 'list:Ideas'), 'last');
        self::assertTrue(ListTagBaseline::predates($old, ['list:Ideas', 'ux', 'api'], $own, 'list:Ideas'), 'first');
        self::assertTrue(ListTagBaseline::predates(null, ['ux', 'list:Ideas', 'api'], $own, 'list:Ideas'), 'no baseline, in the middle');

        self::assertFalse(ListTagBaseline::predates($old, ['ux', 'api'], $own, null), 'the run tags no lists');
        self::assertFalse(ListTagBaseline::predates($old, ['ux', 'api'], $own, 'list:Ideas'), 'the row has no list tag');
        self::assertFalse(ListTagBaseline::predates([ListTagBaseline::hash(['other']), 'local'], ['list:Ideas', 'ux', 'api'], $own, 'list:Ideas'), 'a newer baseline');
        self::assertFalse(ListTagBaseline::predates($old, ['list:Ideas'], [], 'list:Ideas'), 'no provider tags: a stored baseline is newer');

        // A provider tag equal to the list tag is never an old baseline, whatever the order.
        self::assertFalse(ListTagBaseline::predates(null, ['ux', 'list:Ideas', 'list:Ideas'], ['ux', 'list:Ideas'], 'list:Ideas'));
        self::assertFalse(ListTagBaseline::predates(null, ['list:Ideas', 'list:Ideas', 'ux'], ['ux', ' list:Ideas '], 'list:Ideas'));
    }

    public function testTheTagsAreNormalisedAsTheBaselineHashesThem(): void
    {
        self::assertSame(['api', 'ux'], ListTagBaseline::normalized([' ux', 'api', '', 'ux ', '  ']));
        self::assertSame(ListTagBaseline::hash(['api', 'ux']), ListTagBaseline::hash(ListTagBaseline::normalized(['ux', 'api'])));
    }
}
