<?php

declare(strict_types=1);

namespace Tools\PHPStan;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Fails the build when code reaches a tenant-owned table without going through the tenant scope.
 *
 * Anything that cannot be proven safe is rejected: a table name or SQL string that is not a
 * compile-time constant might be tenant data. See docs/TENANCY.md.
 *
 * @implements Rule<CallLike>
 */
final class NoRawTenantQueriesRule implements Rule
{
    /** Methods whose first argument is a table name. */
    private const array TABLE_METHODS = ['table'];

    /** Methods whose first argument is SQL. */
    private const array SQL_METHODS = [
        'select', 'selectone', 'selectfromwriteconnection', 'selectresultsets', 'scalar', 'cursor', 'insert', 'update',
        'delete', 'statement', 'affectingstatement', 'unprepared',
    ];

    /** Eloquent methods that drop every global scope, the tenant scope included. */
    private const array UNSCOPED_ELOQUENT = ['getquery', 'withoutglobalscopes', 'newquerywithoutscopes', 'newmodelquery'];

    /**
     * @param  list<string>  $tenantTables
     * @param  list<class-string>  $allowedClasses
     */
    public function __construct(private readonly array $tenantTables, private readonly array $allowedClasses) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof StaticCall && ! $node instanceof MethodCall && ! $node instanceof NullsafeMethodCall) {
            return [];
        }

        if (! $node->name instanceof Identifier || $this->isAllowed($scope)) {
            return [];
        }

        $method = strtolower($node->name->name);
        $target = $node instanceof StaticCall ? $this->staticTarget($node, $scope) : $scope->getType($node->var);

        if ($target === null) {
            return [];
        }

        if ($this->isDatabase($target)) {
            return $this->checkDatabaseCall($node, $method, $scope);
        }

        if (in_array($method, ['from', 'fromsub', 'fromraw', 'join', 'leftjoin', 'rightjoin', 'crossjoin'], true) && $this->is($target, QueryBuilder::class)) {
            return $method === 'fromraw' || $method === 'fromsub' ? [] : $this->checkTable($node, $scope, constantOnly: true);
        }

        if (in_array($method, self::UNSCOPED_ELOQUENT, true) && ($this->is($target, EloquentBuilder::class) || $this->is($target, Model::class))) {
            return [$this->error("{$node->name->name}() drops the tenant scope. Use withoutTenancy() for deliberate platform access.")];
        }

        return [];
    }

    /** @return list<IdentifierRuleError> */
    private function checkDatabaseCall(StaticCall|MethodCall|NullsafeMethodCall $node, string $method, Scope $scope): array
    {
        if (in_array($method, self::TABLE_METHODS, true)) {
            return $this->checkTable($node, $scope);
        }

        if ($method === 'query') {
            return [$this->error('DB::query() is not tenant scoped. Use a model.')];
        }

        return in_array($method, self::SQL_METHODS, true) ? $this->checkSql($node, $scope) : [];
    }

    /** @return list<IdentifierRuleError> */
    private function checkTable(StaticCall|MethodCall|NullsafeMethodCall $node, Scope $scope, bool $constantOnly = false): array
    {
        $argument = $node->getArgs()[0] ?? null;

        if ($argument === null) {
            return [];
        }

        $tables = $scope->getType($argument->value)->getConstantStrings();

        if ($tables === []) {
            return $constantOnly ? [] : [$this->error('Query builder used with a table name that is not constant, so it may be tenant data.')];
        }

        foreach ($tables as $table) {
            $name = preg_split('/\s+(?:as\s+)?/i', trim($table->getValue()))[0] ?? '';
            $name = str_contains($name, '.') ? substr(strrchr($name, '.') ?: '', 1) : $name;

            if (in_array($name, $this->tenantTables, true)) {
                return [$this->error("Query builder used on tenant-owned table [{$name}]. Use its model.")];
            }
        }

        return [];
    }

    /** @return list<IdentifierRuleError> */
    private function checkSql(StaticCall|MethodCall|NullsafeMethodCall $node, Scope $scope): array
    {
        $argument = $node->getArgs()[0] ?? null;

        if ($argument === null) {
            return [];
        }

        $statements = $scope->getType($argument->value)->getConstantStrings();

        if ($statements === []) {
            return [$this->error('Raw SQL that is not constant may reach tenant data.')];
        }

        foreach ($statements as $sql) {
            foreach ($this->tenantTables as $table) {
                if (preg_match('/\b'.preg_quote($table, '/').'\b/i', $sql->getValue()) === 1) {
                    return [$this->error("Raw SQL touches tenant-owned table [{$table}]. Use its model.")];
                }
            }
        }

        return [];
    }

    private function staticTarget(StaticCall $node, Scope $scope): ?Type
    {
        if (! $node->class instanceof Name) {
            return $scope->getType($node->class)->getObjectTypeOrClassStringObjectType();
        }

        $class = $scope->resolveName($node->class);

        return new ObjectType($class === 'DB' ? DB::class : $class);
    }

    private function isDatabase(Type $type): bool
    {
        return $this->is($type, DB::class) || $this->is($type, ConnectionInterface::class) || $this->is($type, DatabaseManager::class);
    }

    private function is(Type $type, string $class): bool
    {
        return (new ObjectType($class))->isSuperTypeOf($type)->yes();
    }

    private function isAllowed(Scope $scope): bool
    {
        $class = $scope->getClassReflection()?->getName();

        return $class !== null && in_array($class, $this->allowedClasses, true);
    }

    private function error(string $message): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier('tenancy.rawQuery')
            ->tip('Allow-list a reviewed class under tenancyRawQueryAllowList in phpstan.neon. See docs/TENANCY.md.')
            ->build();
    }
}
