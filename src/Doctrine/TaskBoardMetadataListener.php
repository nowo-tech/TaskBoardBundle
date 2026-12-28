<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Doctrine;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\AssociationMapping;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\JoinColumnMapping;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use Nowo\TaskBoardBundle\Doctrine\Type\TaskBoardUserRefType;
use Nowo\TaskBoardBundle\Entity\ColumnSet;
use Nowo\TaskBoardBundle\Entity\Task;
use Nowo\TaskBoardBundle\Entity\TaskBoard;
use Nowo\TaskBoardBundle\Entity\TaskBoardFolder;
use Nowo\TaskBoardBundle\Entity\TaskChangeHistory;
use Nowo\TaskBoardBundle\Entity\TaskComment;
use Nowo\TaskBoardBundle\Entity\TaskCustomField;
use Nowo\TaskBoardBundle\Entity\TaskCustomFieldTombstone;
use Nowo\TaskBoardBundle\Entity\TaskDocument;
use Nowo\TaskBoardBundle\Entity\TaskLink;
use Nowo\TaskBoardBundle\Entity\TaskMember;
use Nowo\TaskBoardBundle\Entity\TaskTimeEntry;
use Nowo\TaskBoardBundle\Entity\TaskTimeTrackCount;
use Nowo\TaskBoardBundle\Entity\TaskVote;
use Nowo\TaskBoardBundle\Entity\Team;
use Nowo\TaskBoardBundle\Entity\TeamMember;
use Nowo\TaskBoardBundle\Number\Entity\TaskNumberCounter;
use Nowo\TaskBoardBundle\Number\Entity\TaskNumberEntry;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestion;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestionAnswer;
use Nowo\TaskBoardBundle\Question\Entity\TaskQuestionRecipient;
use Nowo\TaskBoardBundle\Recurrence\Entity\TaskRecurrence;
use Nowo\TaskBoardBundle\Sync\Entity\TaskBoardConnection;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncDirectory;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlan;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncImportPlanItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncItem;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncPerson;
use Nowo\TaskBoardBundle\Sync\Entity\TaskSyncRun;
use Nowo\TaskBoardBundle\Template\Entity\TaskTemplate;
use Nowo\TaskBoardBundle\Trash\Entity\TaskBoardTrashEntry;
use Nowo\TaskBoardBundle\User\TaskBoardUsers;
use Nowo\TaskBoardBundle\ValueObject\TaskBoardUserRef;
use Psr\Log\LoggerInterface;

use function array_diff;
use function array_replace_recursive;
use function array_values;
use function ltrim;
use function sha1;
use function substr;

final readonly class TaskBoardMetadataListener
{
    /** Since 3.34.0 (audit ZRO-M1): the predicate of the partial live-order index as PostgreSQL reports it, with the trash. */
    public const LIVE_WHERE_TRASH = '((archived_at IS NULL) AND (trashed_at IS NULL))';

    /** Since 3.34.0 (audit ZRO-M1): the same predicate without the trash (`trash.enabled: false`). */
    public const LIVE_WHERE = '(archived_at IS NULL)';

    /**
     * Since 2.15.1 (REQ-SEC-006, audit F5): the string keys the bundle looks rows up by, compared byte for byte
     * ({@see KeyCollation}).
     *
     * @var array<class-string, list<string>>
     */
    public const KEY_FIELDS = [
        TaskBoard::class         => ['tenantKey', 'slug'],
        TaskLink::class          => ['importSource', 'externalId'],
        TaskNumberEntry::class   => ['scopeKey'],
        TaskNumberCounter::class => ['scopeKey'],
        ColumnSet::class         => ['scopeKey'],
        TaskSyncDirectory::class => ['scopeKey', 'workspaceId'],
        TaskSyncItem::class      => ['externalId'],
        // Since 3.2.0 (CU-2): the plan's tenant, workspace and user ids, and the item's source.
        TaskSyncImportPlan::class     => ['tenantKey', 'workspaceId', 'createdById', 'startedById'],
        TaskSyncImportPlanItem::class => ['sourceId'],
        // Since 2.16.0 (spec 234, FR-061): a template's tenant, mapped only with `task_templates.enabled`.
        TaskTemplate::class => ['tenantKey'],
        // Since 2.19.0 (Beacon spec 234, FR-031): a folder's tenant.
        TaskBoardFolder::class => ['tenantKey'],
        // Since 2.19.0 (FR-028): a tenant custom field's tenant.
        TaskCustomField::class => ['tenantKey', 'sourceRef'],
        // Since 3.3.0 (audit ZCF-L2).
        TaskCustomFieldTombstone::class => ['sourceRef'],
        // Since 2.23.0 (Beacon spec 242): the host's opaque recipient ids, mapped only with `task_questions.enabled`.
        TaskQuestionRecipient::class => ['subjectId'],
        TaskQuestionAnswer::class    => ['answeredBySubject'],
        // Since 3.9.0 (audit ZFT-L4, REQ-SEC-006): who voided a manual entry, and the TimeTrack ledger's ids.
        TaskTimeEntry::class      => ['voidedById'],
        TaskTimeTrackCount::class => ['entryId', 'taskId'],
        // Since 3.15.0 (spec 274): a trash batch's tenant and actor, mapped only with `trash.enabled`.
        TaskBoardTrashEntry::class => ['tenantKey', 'trashedById'],
    ];

    public function __construct(
        private string $tasksTableName,
        private string $boardsTableName,
        private string $teamsTableName,
        private string $teamMembersTableName,
        private string $userClass,
        // Since 2.15.0 (REQ-ARCH-001 rule 2): `database.user_reference`.
        private string $userReference = TaskBoardUsers::ENTITY,
        // Since 2.15.1 (REQ-SEC-006 item 8): warns about a `server_version` without its patch number.
        private ?LoggerInterface $logger = null,
        // Since 3.15.0 (Beacon spec 274): false (`trash.enabled: false`) leaves the trash columns of boards and tasks
        // unmapped — no schema change for a host that keeps the trash off; the reads' condition is then a no-op
        // (Trash\TrashedRows).
        private bool $trashEnabled = false,
    ) {
    }

    public function loadClassMetadata(LoadClassMetadataEventArgs $args): void
    {
        $metadata = $args->getClassMetadata();
        $class    = $metadata->getName();

        if (!$this->trashEnabled && ($class === Task::class || $class === TaskBoard::class)) {
            $this->unmapTrash($metadata);
        }
        if ($class === Task::class) {
            $this->mapPartialLiveOrderIndex($metadata, $args->getObjectManager()->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform);
        }

        match ($class) {
            Task::class       => $metadata->setPrimaryTable(array_merge($metadata->table, ['name' => $this->tasksTableName])),
            TaskBoard::class  => $metadata->setPrimaryTable(array_merge($metadata->table, ['name' => $this->boardsTableName])),
            Team::class       => $metadata->setPrimaryTable(array_merge($metadata->table, ['name' => $this->teamsTableName])),
            TeamMember::class => $metadata->setPrimaryTable(array_merge($metadata->table, ['name' => $this->teamMembersTableName])),
            default           => null,
        };

        $userFieldsByClass = [
            // Since 2.18.0 (Beacon spec 234): `updatedBy`, the last writer, on tasks and comments.
            Task::class       => ['creator', 'updatedBy'],
            TaskBoard::class  => ['creator'],
            TeamMember::class => ['user'],
            TaskMember::class => ['user'],
            // Since 3.21.0: the voter.
            TaskVote::class          => ['user'],
            TaskChangeHistory::class => ['user'],
            TaskDocument::class      => ['creator'],
            TaskTimeEntry::class     => ['user'],
            ColumnSet::class         => ['createdBy'],
            TaskComment::class       => ['author', 'updatedBy'],
            // Since 1.23 (sync tables, mapped with sync.enabled).
            TaskBoardConnection::class => ['createdBy'],
            TaskSyncRun::class         => ['actor'],
            // Since 1.25: the people directory.
            TaskSyncDirectory::class => ['reviewedBy'],
            TaskSyncPerson::class    => ['mappedUser', 'suggestedUser', 'mappedBy', 'reassignToUser'],
            // Since 2.3.0 (spec 215, mapped with recurrence.enabled).
            TaskRecurrence::class => ['author'],
            // Since 2.23.0 (Beacon spec 242, mapped with task_questions.enabled).
            TaskQuestion::class       => ['askedBy', 'withdrawnBy'],
            TaskQuestionAnswer::class => ['answeredBy'],
        ];

        $userFields = $userFieldsByClass[$class] ?? [];
        $keyFields  = self::KEY_FIELDS[$class] ?? [];
        $idMode     = $this->userReference === TaskBoardUsers::ID;
        $collation  = null;
        if ($keyFields !== [] || ($idMode && $userFields !== [])) {
            $connection = $args->getObjectManager()->getConnection();
            $collation  = KeyCollation::forConnection($connection);
            if ($class === TaskBoard::class) {
                KeyCollation::warnAboutPartialVersion($connection, $this->logger);
            }
        }

        foreach ($userFields as $field) {
            if (isset($metadata->associationMappings[$field])) {
                if ($idMode) {
                    $this->mapUserReference($metadata, $field, $collation);
                } else {
                    $this->remapUserAssociation($metadata, $field);
                }
            }
        }
        if ($collation !== null) {
            foreach ($keyFields as $field) {
                if (isset($metadata->fieldMappings[$field])) {
                    $mapping          = $metadata->fieldMappings[$field];
                    $mapping->options = ['collation' => $collation] + ($mapping->options ?? []);
                }
            }
        }
    }

    /**
     * Since 2.15.0 (`database.user_reference: id`): the user field becomes a string column with the user's id
     * ({@see TaskBoardUserRefType}) in the join column's place, same name and nullability, with an index of its own. On
     * MySQL / MariaDB the column compares byte for byte with NO PAD (`utf8mb4_0900_bin` on MySQL 8, `utf8mb4_nopad_bin` on
     * MariaDB; audit OC-M1, BUNDLES_FIX_RULES "Identifier columns").
     *
     * @param ClassMetadata<object> $metadata
     */
    private function mapUserReference(ClassMetadata $metadata, string $fieldName, ?string $collation): void
    {
        $mapping = $metadata->associationMappings[$fieldName];
        $join    = $mapping instanceof ToOneOwningSideMapping ? ($mapping->joinColumns[0] ?? null) : null;
        $column  = $join instanceof JoinColumnMapping ? $join->name : $fieldName . '_id';
        unset($metadata->associationMappings[$fieldName]);
        $field = [
            'fieldName'  => $fieldName,
            'type'       => TaskBoardUserRefType::NAME,
            'columnName' => $column,
            'length'     => TaskBoardUserRef::MAX_LENGTH,
            'nullable'   => !$join instanceof JoinColumnMapping || $join->nullable !== false,
        ];
        // Audit OC-M1: a binary NO PAD collation (utf8mb4_bin is PAD SPACE: "u " = "u"); since 2.15.1 through
        // KeyCollation, which also honours a MySQL server_version older than 8.0.17 (REQ-SEC-006 item 8).
        if ($collation !== null) {
            $field['options'] = ['collation' => $collation];
        }
        $metadata->mapField($field);
        $metadata->table['indexes']['idx_' . substr(sha1($metadata->getTableName() . '.' . $column), 0, 16)] = ['columns' => [$column]];
    }

    /**
     * Called for a field the metadata maps as an association (ORM 3: always an {@see AssociationMapping}).
     *
     * @param ClassMetadata<object> $metadata
     */
    private function remapUserAssociation(ClassMetadata $metadata, string $fieldName): void
    {
        $mapping = $metadata->associationMappings[$fieldName];

        $newMapping = array_replace_recursive($mapping->toArray(), [
            'targetEntity' => ltrim($this->userClass, '\\'),
        ]);
        $newMapping['fieldName'] = $mapping->fieldName;
        unset($metadata->associationMappings[$fieldName]);
        $metadata->mapManyToOne($newMapping);
    }

    /**
     * Since 3.15.0: drops `trashedAt` / `trashBatchId` and the index on the batch id from the mapping (no column in the
     * schema, never read or written; the entity keeps its null defaults). Since 3.34.0 also `trashed_at` from the two
     * live-order indexes, which keep their names.
     *
     * @param ClassMetadata<object> $metadata
     */
    private function unmapTrash(ClassMetadata $metadata): void
    {
        foreach (['trashedAt', 'trashBatchId'] as $field) {
            if (isset($metadata->fieldMappings[$field])) {
                unset($metadata->fieldNames[$metadata->fieldMappings[$field]->columnName], $metadata->fieldMappings[$field]);
            }
        }
        unset($metadata->table['indexes']['task_board_tasks_trash_batch_idx']);
        // Since 3.34.0: the live-order indexes keep their names, without the trash column.
        foreach (['task_board_tasks_board_live_order_idx', 'task_board_tasks_column_live_order_idx'] as $name) {
            if (isset($metadata->table['indexes'][$name]['columns'])) {
                $metadata->table['indexes'][$name]['columns'] = array_values(array_diff($metadata->table['indexes'][$name]['columns'], ['trashed_at']));
            }
        }
    }

    /**
     * Since 3.34.0 (audit ZRO-M1): the partial index of a column's live cards exists on PostgreSQL only, with its predicate
     * written as PostgreSQL reports it back (`pg_get_expr`), so the schema diff stays empty right after creating the
     * schema. Other platforms drop it: MySQL / MariaDB have no partial indexes (DBAL would create it without the WHERE, a
     * copy of `column_live_order_idx` minus the filter columns, and drop / re-add it on every diff), and SQLite does not
     * read the predicate back (a table rebuild on every diff).
     *
     * @param ClassMetadata<object> $metadata
     */
    private function mapPartialLiveOrderIndex(ClassMetadata $metadata, bool $postgreSql): void
    {
        $name = 'task_board_tasks_column_live_order_pg_idx';
        if (!isset($metadata->table['indexes'][$name])) {
            return;
        }
        if (!$postgreSql) {
            unset($metadata->table['indexes'][$name]);

            return;
        }
        $metadata->table['indexes'][$name]['options']['where'] = $this->trashEnabled ? self::LIVE_WHERE_TRASH : self::LIVE_WHERE;
    }
}
