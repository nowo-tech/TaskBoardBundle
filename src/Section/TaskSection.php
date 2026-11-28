<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Section;

use InvalidArgumentException;

use function preg_match;
use function sprintf;

/**
 * Since 3.8.0: one host section of the task page and the task panel — a Twig template included at a position.
 *
 * Without a label the template is included as it is (it draws its own markup, like a timer). With a label the bundle
 * draws a section with that heading (translated in `labelDomain`, with an optional icon) and includes the template as
 * its body. The template gets the page variables (`task`, `taskRouteExtra`, `panel`...), `hostSection` (this value)
 * and `variables`.
 */
final readonly class TaskSection
{
    /** 1 to 64 characters of `a-z`, `0-9`, `_`, `.` and `-`, starting with a letter or a digit. */
    public const KEY_PATTERN = '/^[a-z0-9][a-z0-9_.-]{0,63}$/';

    /**
     * @param array<string, mixed> $variables Extra variables of the template
     */
    public function __construct(
        public string $key,
        public string $template,
        public TaskSectionPosition $position = TaskSectionPosition::BeforeTime,
        public int $order = 0,
        public ?string $label = null,
        public string $labelDomain = 'messages',
        public ?string $icon = null,
        public array $variables = [],
    ) {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid task section key "%s": 1 to 64 characters of a-z, 0-9, "_", "." and "-", starting with a letter or a digit.', $key));
        }
        if ($template === '') {
            throw new InvalidArgumentException(sprintf('The task section "%s" has no template.', $key));
        }
    }
}
