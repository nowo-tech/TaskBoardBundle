<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\PHPStan;

use Nowo\TaskBoardBundle\Support\UserLabel;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function array_intersect;
use function explode;
use function strtolower;

/**
 * Since 3.34.0 (owner decision 2026-12-28: a co-member's e-mail is shown only to that member): `UserLabel::of()` falls
 * back to the e-mail, so it is for internal matching only. This rule refuses it in the output layers (any namespace
 * with an Entity, Twig, Api, ClientApi, View, Form or Controller segment); they use `UserLabel::display()`.
 * Dev-only (loaded by phpstan.neon.dist), never shipped in src.
 *
 * @implements Rule<StaticCall>
 */
final class UserLabelOfInOutputRule implements Rule
{
    /** The namespace segments of the output layers. */
    public const OUTPUT_SEGMENTS = ['Entity', 'Twig', 'Api', 'ClientApi', 'View', 'Form', 'Controller'];

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->class instanceof Name || !$node->name instanceof Identifier || strtolower($node->name->toString()) !== 'of') {
            return [];
        }
        if ($scope->resolveName($node->class) !== UserLabel::class) {
            return [];
        }
        $namespace = $scope->getNamespace() ?? '';
        if (array_intersect(explode('\\', $namespace), self::OUTPUT_SEGMENTS) === []) {
            return [];
        }

        return [
            RuleErrorBuilder::message('UserLabel::of() may return an e-mail and is for internal matching only: use UserLabel::display() in the output layers (owner decision 2026-12-28).')
                ->identifier('nowoTaskBoard.userLabelOf')
                ->build(),
        ];
    }
}
