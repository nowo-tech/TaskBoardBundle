<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Search\Header;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * Since 3.25.0 (Beacon spec 240, T019): `NOWO_TB_COMMENT_FULLTEXT(c.body, :against)`, MySQL / MariaDB
 * `MATCH (body) AGAINST (:against IN BOOLEAN MODE)` in DQL, on the comments' FULLTEXT index
 * (`task_board_comments_text_idx`, mapped with `search.fulltext` and `search.comments`). {@see TaskTextMatch} uses it only
 * on those platforms, with `+word*` terms of letters and digits; compare it with `> 0`.
 *
 * MySQL / MariaDB only: covered by the MySQL and MariaDB jobs (HeaderSearchFulltextTest).
 *
 * @codeCoverageIgnore
 */
final class TaskCommentTextMatchFunction extends FunctionNode
{
    public const NAME = 'NOWO_TB_COMMENT_FULLTEXT';

    private Node|string $body = '';

    private Node|string $against = '';

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        // @igor-ignore - Doctrine DQL function node: a new instance per parsed query, not a service.
        $this->body = $parser->StringPrimary();
        $parser->match(TokenType::T_COMMA);
        // @igor-ignore - Doctrine DQL function node: a new instance per parsed query, not a service.
        $this->against = $parser->StringPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return 'MATCH (' . $sqlWalker->walkStringPrimary($this->body) . ') AGAINST (' . $sqlWalker->walkStringPrimary($this->against) . ' IN BOOLEAN MODE)';
    }
}
