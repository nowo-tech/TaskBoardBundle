<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Unit\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

use function array_diff;
use function array_intersect;
use function array_keys;
use function array_values;
use function array_walk_recursive;
use function basename;
use function file_get_contents;
use function glob;
use function in_array;
use function is_array;
use function mb_strlen;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function sort;
use function sprintf;

/**
 * Guards against untranslated strings: in every non-en catalogue (all domains) a key must exist, and a value identical to
 * the English one (any length, ignoring values without letters once placeholders are removed) must be listed in
 * ALLOWED_IDENTICAL for that locale. A non-es value identical to the Spanish one (longer than 12 characters, not English)
 * must be listed in ALLOWED_SAME_AS_SPANISH. An allow-list entry that no longer applies is reported as stale.
 */
final class TranslationCatalogueTest extends TestCase
{
    private const DIR = __DIR__ . '/../../../src/Resources/translations';

    /**
     * Keys that are correctly identical to English in a locale (brands, product and technical names, codes, loanwords
     * and cognates), per locale.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_IDENTICAL = [
        'de' => [
            'task_board.import_plan.fields.type.labels',
            'task_board.import_plan.fields.type.text',
            'task_board.import_plan.subtitle_source',
            'task_board.import_plan.tree.type.space',
            'task_board.custom_field.type.text',
            'task_board.custom_field.form.name',
            'task_board.custom_field.form.option_name',
            'task_board.import_plan.subtitle_workspace',
            'task_board.import_plan.list.workspace',
            'task_board.import_plan.list.status',
            'task_board.import_plan.step.workspace',
            'task_board.import_plan.step.boards',
            'task_board.import_plan.step.run',
            'task_board.import_plan.connect.kind.oauth',
            'task_board.import_plan.workspace.legend',
            'task_board.import_plan.layout.legend',
            'task_board.import_plan.boards.title',
            'task_board.import_plan.boards.target',
            'task_board.import_plan.statuses.boards',
            'task_board.import_plan.preview.board',
            'task_board.import_plan.run.title',
            'task_board.sync.connect.kind_oauth',
            'nav.brand',
            'task_board.board.title',
            'task_board.copy.target',
            'task_board.form.board.slug',
            'task_board.form.link.url',
            'task_board.form.task.start',
            'task_board.form.task.tags',
            'task_board.import.help.clickup_title',
            'task_board.import.source.clickup_csv',
            'task_board.import.source.clickup_json',
            'task_board.import.source.jira_csv',
            'task_board.import.source.trello_json',
            'task_board.link.issue',
            'task_board.link.url',
            'task_board.member.stakeholder',
            'task_board.menu.status',
            'task_board.multi.column.person',
            'task_board.multi.export.labels',
            'task_board.multi.export.status',
            'task_board.multi.filter.label',
            'task_board.multi.filter.status',
            'task_board.priority.normal',
            'task_board.question.form.context_help',
            'task_board.question.form.option',
            'task_board.question.mine.column.board',
            'task_board.search.group.boards',
            'task_board.sync.details.status',
            'task_board.sync.details.tags',
            'task_board.sync.field.column',
            'task_board.sync.field.tags',
            'task_board.sync.history.details',
            'task_board.sync.history.status',
            'task_board.sync.provider.clickup',
            'task_board.sync.provider.jira',
            'task_board.sync.provider.trello',
            'task_board.task.links',
            'task_board.task.status',
            'task_board.task.workflow',
        ],
        'es' => [
            'task_board.import_plan.connect.kind.oauth',
            'task_board.sync.connect.kind_oauth',
            'nav.brand',
            'task_board.form.board.slug',
            'task_board.form.column.color',
            'task_board.form.link.url',
            'task_board.import.help.clickup_title',
            'task_board.import.source.clickup_csv',
            'task_board.import.source.clickup_json',
            'task_board.import.source.jira_csv',
            'task_board.import.source.trello_json',
            'task_board.link.issue',
            'task_board.link.pull_request',
            'task_board.link.url',
            'task_board.multi.export.no',
            'task_board.priority.normal',
            'task_board.sync.details.minutes',
            'task_board.sync.fields.no',
            'task_board.sync.provider.clickup',
            'task_board.sync.provider.jira',
            'task_board.sync.provider.trello',
            'task_board.sync.trigger.manual',
        ],
        'fr' => [
            'task_board.import_plan.fields.type.email',
            'task_board.import_plan.fields.type.date',
            'task_board.import_plan.sources',
            'task_board.sync.people.col_actions',
            'task_board.custom_field.options',
            'task_board.custom_field.actions',
            'task_board.custom_field.form.type',
            'task_board.custom_field.form.option_name',
            'task_board.custom_field.form.options',
            'task_board.import_plan.connect.kind.oauth',
            'task_board.sync.connect.kind_oauth',
            'nav.brand',
            'task_board.custom_field.filter.operator',
            'task_board.dependency.form.type',
            'task_board.form.board.description',
            'task_board.form.board.slug',
            'task_board.form.link.url',
            'task_board.form.task.description',
            'task_board.history.channel.mcp',
            'task_board.import.form.source',
            'task_board.import.help.clickup_title',
            'task_board.import.source.clickup_csv',
            'task_board.import.source.clickup_json',
            'task_board.import.source.jira_csv',
            'task_board.import.source.trello_json',
            'task_board.link.documentation',
            'task_board.link.merge_request',
            'task_board.link.pull_request',
            'task_board.link.url',
            'task_board.menu.column',
            'task_board.question.form.option',
            'task_board.question.form.options',
            'task_board.question.form.text',
            'task_board.question.mine.column.question',
            'task_board.question.options',
            'task_board.question.section',
            'task_board.recurrence.status.active',
            'task_board.sync.details.minutes',
            'task_board.sync.details.points',
            'task_board.sync.field.description',
            'task_board.sync.provider.clickup',
            'task_board.sync.provider.jira',
            'task_board.sync.provider.trello',
            'task_board.sync.trigger.console',
            'task_board.task.dates',
            'task_board.task.description_section',
            'task_board.task.documentation',
            'task_board.time.form.date',
            'task_board.time.form.minutes',
            'task_board.time.form.note',
        ],
        'it' => [
            'task_board.import_plan.fields.type.email',
            'task_board.import_plan.subtitle_workspace',
            'task_board.import_plan.list.workspace',
            'task_board.import_plan.step.workspace',
            'task_board.import_plan.connect.kind.oauth',
            'task_board.import_plan.workspace.legend',
            'task_board.sync.connect.kind_oauth',
            'nav.brand',
            'task_board.form.board.slug',
            'task_board.form.link.url',
            'task_board.form.task.tags',
            'task_board.history.channel.api',
            'task_board.history.channel.app',
            'task_board.history.channel.mcp',
            'task_board.history.channel.web',
            'task_board.import.help.clickup_title',
            'task_board.import.source.clickup_csv',
            'task_board.import.source.clickup_json',
            'task_board.import.source.jira_csv',
            'task_board.import.source.trello_json',
            'task_board.link.attachment',
            'task_board.link.issue',
            'task_board.link.merge_request',
            'task_board.link.pull_request',
            'task_board.link.url',
            'task_board.multi.export.no',
            'task_board.sync.connect.provider',
            'task_board.sync.details.minutes',
            'task_board.sync.fields.no',
            'task_board.sync.provider.clickup',
            'task_board.sync.provider.jira',
            'task_board.sync.provider.trello',
            'task_board.sync.provider.unknown',
            'task_board.sync.trigger.console',
        ],
        'nl' => [
            'task_board.import_plan.fields.type.email',
            'task_board.import_plan.fields.type.labels',
            'task_board.custom_field.form.type',
            'task_board.import_plan.list.heading',
            'task_board.import_plan.list.status',
            'task_board.import_plan.step.run',
            'task_board.import_plan.connect.kind.oauth',
            'task_board.import_plan.statuses.type.open',
            'task_board.import_plan.run.title',
            'task_board.sync.connect.kind_oauth',
            'nav.brand',
            'task_board.calendar.mode_week',
            'task_board.custom_field.operator.eq',
            'task_board.form.board.slug',
            'task_board.form.link.label',
            'task_board.form.link.url',
            'task_board.form.task.start',
            'task_board.form.task.tags',
            'task_board.history.channel.api',
            'task_board.history.channel.app',
            'task_board.history.channel.mcp',
            'task_board.history.channel.web',
            'task_board.import.help.clickup_title',
            'task_board.import.source.clickup_csv',
            'task_board.import.source.clickup_json',
            'task_board.import.source.jira_csv',
            'task_board.import.source.trello_json',
            'task_board.link.issue',
            'task_board.link.merge_request',
            'task_board.link.pull_request',
            'task_board.link.url',
            'task_board.list.filters',
            'task_board.member.stakeholder',
            'task_board.menu.status',
            'task_board.multi.column.open',
            'task_board.multi.export.labels',
            'task_board.multi.export.start',
            'task_board.multi.export.status',
            'task_board.multi.filter.label',
            'task_board.multi.filter.status',
            'task_board.multi.status.open',
            'task_board.priority.urgent',
            'task_board.question.form.context',
            'task_board.question.open_count',
            'task_board.sync.comment.open',
            'task_board.sync.connect.provider',
            'task_board.sync.connect.providers',
            'task_board.sync.details.minutes',
            'task_board.sync.details.status',
            'task_board.sync.field.column',
            'task_board.sync.history.details',
            'task_board.sync.history.status',
            'task_board.sync.provider.clickup',
            'task_board.sync.provider.jira',
            'task_board.sync.provider.trello',
            'task_board.sync.provider.unknown',
            'task_board.sync.trigger.console',
            'task_board.task.status',
            'task_board.task.workflow',
        ],
        'pt' => [
            'task_board.import_plan.fields.type.email',
            'task_board.import_plan.connect.kind.oauth',
            'task_board.sync.connect.kind_oauth',
            'nav.brand',
            'task_board.form.board.slug',
            'task_board.form.link.url',
            'task_board.history.channel.api',
            'task_board.history.channel.app',
            'task_board.history.channel.mcp',
            'task_board.history.channel.web',
            'task_board.import.help.clickup_title',
            'task_board.import.source.clickup_csv',
            'task_board.import.source.clickup_json',
            'task_board.import.source.jira_csv',
            'task_board.import.source.trello_json',
            'task_board.link.issue',
            'task_board.link.merge_request',
            'task_board.link.pull_request',
            'task_board.link.url',
            'task_board.priority.normal',
            'task_board.sync.details.minutes',
            'task_board.sync.provider.clickup',
            'task_board.sync.provider.jira',
            'task_board.sync.provider.trello',
            'task_board.sync.trigger.manual',
        ],
    ];

    /**
     * Keys whose non-es value legitimately equals the Spanish one (longer than 12 characters, different from English):
     * words and phrases that are genuinely the same in Spanish and the locale, per locale.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_SAME_AS_SPANISH = [
        'fr' => [
            'task_board.custom_field.imported',
        ],
        'it' => [
            'task_board.import_plan.tree.summary.list.one',
            'task_board.import_plan.fields.native_existing',
            'task_board.copy.copy_title',
            'task_board.import.help.col_priority',
        ],
        'pt' => [
            'task_board.import_plan.tree.summary.list.one',
            'task_board.import_plan.tree.summary.list.other',
            'task_board.import_plan.fields.import_as',
            'task_board.import_plan.fields.native_existing',
            'task_board.multi.export.custom_fields',
            'task_board.custom_field.title',
            'task_board.custom_field.delete_confirm',
            'task_board.custom_field.imported',
            'task_board.custom_field.edit_title',
            'task_board.custom_field.flash.saved',
            'task_board.custom_field.flash.deleted',
            'task_board.import_plan.fields.title',
            'task_board.import_plan.statuses.type.custom',
            'task_board.board.show_less',
            'task_board.calendar.sr_moved',
            'task_board.dependency.relation.blocked_by',
            'task_board.dependency.relation.duplicated_by',
            'task_board.index.open_gantt',
            'task_board.index.open_list',
            'task_board.index.views_of',
            'task_board.list.sort_title',
            'task_board.list.total_shown',
            'task_board.menu.flash.timer_started',
            'task_board.menu.timer',
            'task_board.multi.export.xlsx',
            'task_board.number.copy_named',
            'task_board.question.answered_by',
            'task_board.question.form.context_help',
            'task_board.question.mine.to_answer',
            'task_board.question.withdrawn_by',
            'task_board.recurrence.next',
            'task_board.sync.fields.rating',
        ],
    ];

    /**
     * Since 3.35.1: a notice is for whoever reads the page: it says what they can do, never the name of a setting of the
     * configuration (`board.max_tasks`, `sync.comments.max_per_task`…).
     */
    public function testNoTextNamesAConfigurationKey(): void
    {
        preg_match_all("/Node\\('([a-z]+(?:_[a-z]+)+)'/", (string) file_get_contents(__DIR__ . '/../../../src/DependencyInjection/Configuration.php'), $matches);
        $settings = $matches[1];
        self::assertContains('max_tasks', $settings);
        $named = [];
        foreach (glob(self::DIR . '/*.yaml') ?: [] as $file) {
            $catalogue = (array) Yaml::parseFile($file);
            array_walk_recursive($catalogue, static function (mixed $text, int|string $key) use (&$named, $settings, $file): void {
                preg_match_all('/[a-z]+(?:_[a-z]+)+/', (string) preg_replace('/%\w+%/', '', (string) $text), $words);
                foreach (array_intersect($words[0], $settings) as $setting) {
                    $named[] = basename($file) . ' ' . $key . ': ' . $setting;
                }
            });
        }
        self::assertSame([], $named);
    }

    /** @return iterable<string, array{string, string}> */
    public static function catalogues(): iterable
    {
        $files = glob(self::DIR . '/*.yaml') ?: [];
        sort($files);

        foreach ($files as $file) {
            if (preg_match('/^(.+)\.([a-z]{2})\.yaml$/', basename($file), $m) === 1 && $m[2] !== 'en') {
                yield basename($file) => [$m[1], $m[2]];
            }
        }
    }

    #[DataProvider('catalogues')]
    public function testLocaleHasEveryEnglishKey(string $domain, string $locale): void
    {
        $missing = array_values(array_diff(array_keys($this->load($domain, 'en')), array_keys($this->load($domain, $locale))));

        self::assertSame([], $missing, sprintf('Keys of %s.en.yaml missing in %s.%s.yaml', $domain, $domain, $locale));
    }

    #[DataProvider('catalogues')]
    public function testNoUntranslatedEnglishValues(string $domain, string $locale): void
    {
        $english = $this->load($domain, 'en');
        $target  = $this->load($domain, $locale);
        $allowed = self::ALLOWED_IDENTICAL[$locale] ?? [];
        $gaps    = [];

        foreach ($english as $key => $value) {
            if (!isset($target[$key]) || $target[$key] !== $value || in_array($key, $allowed, true)) {
                continue;
            }

            if (preg_match('/[^\W\d_]/u', (string) preg_replace('/%[^%\s]+%|\{[^}]+\}/', '', $value)) === 1) {
                $gaps[] = $key;
            }
        }

        self::assertSame([], $gaps, sprintf('Values identical to English in %s.%s.yaml (translate or allow-list)', $domain, $locale));
    }

    /** @return iterable<string, array{string, string}> */
    public static function nonSpanishCatalogues(): iterable
    {
        foreach (self::catalogues() as $name => [$domain, $locale]) {
            if ($locale !== 'es') {
                yield $name => [$domain, $locale];
            }
        }
    }

    #[DataProvider('nonSpanishCatalogues')]
    public function testNoSpanishLeftInOtherLocales(string $domain, string $locale): void
    {
        $english = $this->load($domain, 'en');
        $spanish = $this->load($domain, 'es');
        $target  = $this->load($domain, $locale);
        $allowed = self::ALLOWED_SAME_AS_SPANISH[$locale] ?? [];
        $leaks   = [];

        foreach ($spanish as $key => $value) {
            if (!isset($target[$key]) || $target[$key] !== $value || $value === ($english[$key] ?? null) || mb_strlen($value) <= 12 || in_array($key, $allowed, true)) {
                continue;
            }

            $leaks[] = $key;
        }

        self::assertSame([], $leaks, sprintf('Values identical to Spanish in %s.%s.yaml (translate or allow-list)', $domain, $locale));
    }

    public function testAllowListHasNoStaleEntries(): void
    {
        $english = [];
        $locales = [];

        foreach (self::catalogues() as [$domain, $locale]) {
            $english += $this->load($domain, 'en');
            $locales[$locale] = ($locales[$locale] ?? []) + $this->load($domain, $locale);
        }

        $stale = [];

        foreach (self::ALLOWED_IDENTICAL as $locale => $keys) {
            foreach ($keys as $key) {
                if (!isset($english[$key]) || ($locales[$locale][$key] ?? null) !== $english[$key]) {
                    $stale[] = $locale . ':' . $key;
                }
            }
        }

        self::assertSame([], $stale, 'Allow-list entries that no longer exist or are no longer identical to English');
    }

    public function testSpanishAllowListHasNoStaleEntries(): void
    {
        $english = [];
        $spanish = [];
        $locales = [];

        foreach (self::catalogues() as [$domain, $locale]) {
            $english += $this->load($domain, 'en');
            $spanish += $this->load($domain, 'es');
            $locales[$locale] = ($locales[$locale] ?? []) + $this->load($domain, $locale);
        }

        $stale = [];

        foreach (self::ALLOWED_SAME_AS_SPANISH as $locale => $keys) {
            foreach ($keys as $key) {
                $value = $spanish[$key] ?? null;

                if ($value === null || ($locales[$locale][$key] ?? null) !== $value || $value === ($english[$key] ?? null) || mb_strlen($value) <= 12) {
                    $stale[] = $locale . ':' . $key;
                }
            }
        }

        self::assertSame([], $stale, 'Spanish allow-list entries that no longer exist or no longer equal the Spanish value');
    }

    /** @return array<string, string> */
    private function load(string $domain, string $locale): array
    {
        $data = Yaml::parseFile(sprintf('%s/%s.%s.yaml', self::DIR, $domain, $locale));

        return $this->flatten(is_array($data) ? $data : []);
    }

    /**
     * @param array<mixed> $tree
     *
     * @return array<string, string>
     */
    private function flatten(array $tree, string $prefix = ''): array
    {
        $out = [];

        foreach ($tree as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (is_array($value)) {
                $out += $this->flatten($value, $path);
            } else {
                $out[$path] = (string) $value;
            }
        }

        return $out;
    }
}
