<?php

declare(strict_types=1);

namespace Arcano\ORM\Tests\Functional\Driver\Common\Select;

use Arcano\ORM\Factory;
use Arcano\ORM\Mapper\Mapper;
use Arcano\ORM\ORMInterface;
use Arcano\ORM\Relation;
use Arcano\ORM\Schema;
use Arcano\ORM\Select;
use Arcano\ORM\Select\JoinableLoader;
use Arcano\ORM\Select\QueryBuilder;
use Arcano\ORM\Select\QueryScope;
use Arcano\ORM\Select\Repository;
use Arcano\ORM\Select\RequiredScopeInterface;
use Arcano\ORM\Select\ScopeInterface;
use Arcano\ORM\Tests\Fixtures\Comment;
use Arcano\ORM\Tests\Fixtures\Image;
use Arcano\ORM\Tests\Fixtures\ImagedInterface;
use Arcano\ORM\Tests\Fixtures\RequiredColumnScope;
use Arcano\ORM\Tests\Fixtures\Tag;
use Arcano\ORM\Tests\Fixtures\TagContext;
use Arcano\ORM\Tests\Fixtures\User;
use Arcano\ORM\Tests\Functional\Driver\Common\BaseTest;
use Arcano\ORM\Tests\Traits\TableTrait;

/**
 * A required scope (tenant-like) on every role: the "tenant" of a user is its balance,
 * of a comment and a tag their level, and of a tag link its `as` column. The current
 * tenant is B: user 2 (balance 200), comments and tags of level 2, links marked 'b'.
 */
abstract class RequiredScopeTest extends BaseTest
{
    use TableTrait;

    public function setUp(): void
    {
        parent::setUp();

        $this->makeTable('user', [
            'id' => 'primary',
            'email' => 'string',
            'balance' => 'float',
        ]);
        $this->getDatabase()->table('user')->insertMultiple(
            ['email', 'balance'],
            [
                ['a@tenant.test', 100],
                ['b@tenant.test', 200],
            ],
        );

        $this->makeTable('comment', [
            'id' => 'primary',
            'user_id' => 'integer',
            'level' => 'integer',
            'message' => 'string',
        ]);
        $this->getDatabase()->table('comment')->insertMultiple(
            ['user_id', 'level', 'message'],
            [
                // Tenant B comment pointing at the user of tenant A.
                [1, 2, 'b comment on a user'],
                [2, 2, 'b comment'],
                // Tenant A comment on the user of tenant B.
                [2, 1, 'a comment'],
            ],
        );

        $this->makeTable('tag', [
            'id' => 'primary',
            'level' => 'integer',
            'name' => 'string',
        ]);
        $this->getDatabase()->table('tag')->insertMultiple(
            ['name', 'level'],
            [
                ['a tag', 1],
                ['b tag', 2],
            ],
        );

        $this->makeTable('tag_user_map', [
            'id' => 'primary',
            'user_id' => 'integer',
            'tag_id' => 'integer',
            'as' => 'string,nullable',
        ]);
        $this->getDatabase()->table('tag_user_map')->insertMultiple(
            ['user_id', 'tag_id', 'as'],
            [
                [2, 1, 'b'],
                [2, 2, 'b'],
                [2, 2, 'a'],
            ],
        );

        $this->makeTable('image', [
            'id' => 'primary',
            'parent_id' => 'integer,nullable',
            'parent_type' => 'string,nullable',
            'url' => 'string',
        ]);
        $this->getDatabase()->table('image')->insertMultiple(
            ['parent_id', 'parent_type', 'url'],
            [
                [1, 'user', 'a.png'],
                [2, 'user', 'b.png'],
            ],
        );

        $this->orm = $this->tenantSchema();
    }

    public function testRootSelectAppliesTheRequiredScope(): void
    {
        $this->assertSame(['b@tenant.test'], $this->emails(new Select($this->orm, User::class)));
        $this->assertSame(['b@tenant.test'], $this->emails($this->orm->getRepository(User::class)->select()));
        $this->assertSame(['b@tenant.test'], $this->emails($this->orm->getRepository(User::class)->findAll()));
        $this->assertNull($this->orm->getRepository(User::class)->findByPK(1));
        $this->assertNotNull($this->orm->getRepository(User::class)->findByPK(2));
        $this->assertSame(1, (new Select($this->orm, User::class))->count());
    }

    public function testExtraScopeAddsToTheRequiredScope(): void
    {
        $outside = new QueryScope(['email' => 'a@tenant.test']);
        $inside = new QueryScope(['email' => 'b@tenant.test']);

        $this->assertSame([], $this->emails($this->orm->getRepository(User::class)->select()->scope($outside)));
        $this->assertSame([], $this->emails((new Select($this->orm, User::class))->scope($outside)));
        $this->assertSame(['b@tenant.test'], $this->emails((new Select($this->orm, User::class))->scope($inside)));
    }

    public function testRemovingTheScopeKeepsTheRequiredScope(): void
    {
        $this->assertSame(['b@tenant.test'], $this->emails($this->orm->getRepository(User::class)->select()->scope()));
        $this->assertSame(['b@tenant.test'], $this->emails((new Select($this->orm, User::class))->scope(null)));
    }

    public function testOrWhereCannotBypassTheRequiredScope(): void
    {
        $select = (new Select($this->orm, User::class))
            ->where('email', 'a@tenant.test')
            ->orWhere('id', 1);
        $this->assertSame([], $this->emails($select));

        $extra = new QueryScope(['@or' => [['email' => 'a@tenant.test'], ['id' => 1]]]);
        $this->assertSame([], $this->emails((new Select($this->orm, User::class))->scope($extra)));
    }

    public function testExtraScopeCallingOrWhereCannotBypassTheRequiredScope(): void
    {
        // An extra scope that calls orWhere() itself: the required scope must come after it.
        $users = new class implements ScopeInterface {
            public function apply(QueryBuilder $query): void
            {
                $query->where('email', 'nobody')->orWhere('id', 1);
            }
        };
        $this->assertSame([], $this->emails((new Select($this->orm, User::class))->scope($users)));

        $comments = new class implements ScopeInterface {
            public function apply(QueryBuilder $query): void
            {
                $query->where('message', 'nobody')->orWhere('level', 1);
            }
        };
        foreach ([JoinableLoader::POSTLOAD, JoinableLoader::INLOAD] as $method) {
            $loaded = (new Select($this->orm, User::class))
                ->load('comments', ['method' => $method, 'scope' => $comments])
                ->fetchAll();
            $this->assertCount(1, $loaded);
            $this->assertSame([], $this->messages($loaded[0]->comments));
        }
    }

    public function testRelationFiltersKeepTheRequiredScope(): void
    {
        // 'a comment' belongs to tenant A but points at the user of tenant B.
        foreach ([JoinableLoader::JOIN, JoinableLoader::LEFT_JOIN] as $method) {
            $select = (new Select($this->orm, User::class))
                ->with('comments', ['method' => $method, 'scope' => false])
                ->where('comments.message', 'a comment');
            $this->assertSame([], $this->emails($select));
        }
        $this->assertSame([], $this->emails((new Select($this->orm, User::class))->where('comments.message', 'a comment')));

        foreach ([JoinableLoader::POSTLOAD, JoinableLoader::INLOAD] as $method) {
            $loaded = (new Select($this->orm, User::class))->load('comments', [
                'method' => $method,
                'scope' => false,
                'where' => ['@or' => [['message' => 'a comment'], ['level' => 1]]],
            ])->fetchAll();
            $this->assertCount(1, $loaded);
            $this->assertSame([], $this->messages($loaded[0]->comments));
        }
    }

    /**
     * @dataProvider provideLoadScopes
     */
    public function testBelongsToLoadKeepsTheRequiredScope(mixed $scope, int $method): void
    {
        $comment = (new Select($this->orm, Comment::class))
            ->load('user', ['scope' => $scope, 'method' => $method])
            ->where('message', 'b comment on a user')
            ->fetchOne();

        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertNull($comment->user);
    }

    /**
     * @dataProvider provideLoadScopes
     */
    public function testHasManyLoadKeepsTheRequiredScope(mixed $scope, int $method): void
    {
        $users = (new Select($this->orm, User::class))
            ->load('comments', ['scope' => $scope, 'method' => $method])
            ->fetchAll();

        $this->assertCount(1, $users);
        $user = $users[0];
        $this->assertSame(['b comment'], $this->messages($user->comments));
    }

    /**
     * @dataProvider provideLoadScopes
     */
    public function testManyToManyLoadKeepsTheRequiredScopesOfTargetAndPivot(mixed $scope, int $method): void
    {
        $users = (new Select($this->orm, User::class))
            ->load('tags', ['scope' => $scope, 'method' => $method])
            ->fetchAll();

        $this->assertCount(1, $users);
        $user = $users[0];
        $names = [];
        foreach ($user->tags as $tag) {
            $names[] = $tag->name;
        }
        // 'a tag' is another tenant's; the second link to 'b tag' belongs to tenant A.
        $this->assertSame(['b tag'], $names);
    }

    public function testManyToManyPromiseKeepsTheRequiredScopesOfTargetAndPivot(): void
    {
        $user = (new Select($this->orm, User::class))->fetchOne();

        $this->assertInstanceOf(User::class, $user);
        $names = [];
        foreach ($user->tags as $tag) {
            $names[] = $tag->name;
        }
        $this->assertSame(['b tag'], $names);
    }

    public function testBelongsToMorphedLoadKeepsTheRequiredScope(): void
    {
        $images = (new Select($this->orm, Image::class))->withoutRequiredScope()->orderBy('id')->fetchAll();
        $this->assertCount(2, $images);

        $this->bulkLoader(...$images)->load('parent', ['scope' => false])->run();

        $this->assertNull($images[0]->parent);
        $this->assertInstanceOf(User::class, $images[1]->parent);
    }

    public function testWithoutRequiredScopeReadsEveryRow(): void
    {
        $users = (new Select($this->orm, User::class))
            ->withoutRequiredScope()
            ->load('comments')
            ->orderBy('id')
            ->fetchAll();

        $this->assertSame(['a@tenant.test', 'b@tenant.test'], \array_map(static fn(User $u): string => $u->email, $users));
        $this->assertSame(['b comment on a user'], $this->messages($users[0]->comments));
        $this->assertEqualsCanonicalizing(['b comment', 'a comment'], $this->messages($users[1]->comments));
    }

    public function testWithoutRequiredScopeOnlyLiftsItsOwnSelect(): void
    {
        $select = new Select($this->orm, User::class);
        $lifted = (clone $select)->withoutRequiredScope();

        $this->assertCount(2, $lifted->fetchAll());
        $this->assertSame(['b@tenant.test'], $this->emails($select));
        $this->assertSame(['b@tenant.test'], $this->emails($this->orm->getRepository(User::class)->select()));
    }

    /**
     * The documented caveat of withoutRequiredScope(): what it reads stays in the heap,
     * so a later promise resolves to another tenant's entity until the heap is cleaned.
     */
    public function testEntitiesReadWithoutRequiredScopeStayInTheHeapUntilCleaned(): void
    {
        (new Select($this->orm, User::class))->withoutRequiredScope()->fetchAll();

        $comment = (new Select($this->orm, Comment::class))->where('message', 'b comment on a user')->fetchOne();
        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertInstanceOf(User::class, $comment->user);
        $this->assertSame('a@tenant.test', $comment->user->email);

        $this->orm->getHeap()->clean();

        $comment = (new Select($this->orm, Comment::class))->where('message', 'b comment on a user')->fetchOne();
        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertNull($comment->user);
        $this->assertNull($this->orm->getRepository(User::class)->findByPK(1));
        $this->assertNull((new Select($this->orm, Comment::class))
            ->load('user')
            ->where('message', 'b comment on a user')
            ->fetchOne()?->user);
    }

    public function testDefaultRequiredScopeIsNotCompiledIntoACachedPlan(): void
    {
        $scope = new class implements RequiredScopeInterface {
            public int $balance = 200;

            public function apply(QueryBuilder $query): void
            {
                $query->where('balance', $this->balance);
            }
        };
        $factory = $this->orm->getFactory();
        \assert($factory instanceof Factory);
        $orm = $this->orm->with(
            schema: new Schema([
                User::class => [
                    Schema::ROLE => 'user',
                    Schema::MAPPER => Mapper::class,
                    Schema::DATABASE => 'default',
                    Schema::TABLE => 'user',
                    Schema::PRIMARY_KEY => 'id',
                    Schema::COLUMNS => ['id', 'email', 'balance'],
                    Schema::SCHEMA => [],
                    Schema::RELATIONS => [],
                ],
            ]),
            factory: $factory->withDefaultSchemaClasses([Schema::SCOPE => $scope]),
        );

        // Clones share the statement cache of their prototype, as the repository's do.
        $prototype = new Select($orm, User::class);
        foreach ([200 => 'b@tenant.test', 100 => 'a@tenant.test'] as $balance => $email) {
            $scope->balance = $balance;
            $this->assertSame([$email], $this->emails((clone $prototype)->where('id', '>', 0)->fetchAll()));
            $this->assertSame([$email], $this->emails((clone $prototype)->limit(5)->fetchAll()));
        }
        // A repository over a select without scope() call keeps its primary key plan.
        $repository = new Repository(new Select($orm, User::class));
        $scope->balance = 200;
        $this->assertNull($repository->findByPK(1));
        $scope->balance = 100;
        $this->assertNotNull($repository->findByPK(1));
        $this->assertNull($repository->findByPK(2));
    }

    public function testPlainScopeIsStillReplaced(): void
    {
        $this->orm = $this->tenantSchema(required: false);

        $this->assertCount(1, $this->orm->getRepository(User::class)->select()->fetchAll());
        $this->assertCount(2, $this->orm->getRepository(User::class)->select()->scope()->fetchAll());
        $comment = (new Select($this->orm, Comment::class))
            ->load('user', ['scope' => false])
            ->where('message', 'b comment on a user')
            ->fetchOne();
        $this->assertInstanceOf(User::class, $comment->user);
    }

    public function testJoinedManyToManyAppliesPlainPivotScopeToThePivotJoin(): void
    {
        $this->orm = $this->tenantSchema(required: false);

        $users = $this->orm->getRepository(User::class)->select()
            ->load('tags', ['method' => JoinableLoader::INLOAD])
            ->fetchAll();

        $this->assertCount(1, $users);
        $names = [];
        foreach ($users[0]->tags as $tag) {
            $names[] = $tag->name;
        }
        $this->assertSame(['b tag'], $names);
    }

    public static function provideLoadScopes(): iterable
    {
        foreach (['postload' => JoinableLoader::POSTLOAD, 'inload' => JoinableLoader::INLOAD] as $name => $method) {
            yield "scope false, {$name}" => [false, $method];
            yield "scope null, {$name}" => [null, $method];
            yield "empty scope, {$name}" => [new QueryScope([]), $method];
            yield "or scope, {$name}" => [new QueryScope(['@or' => [['id' => 1], ['id' => 2]]]), $method];
        }
    }

    private function tenantSchema(bool $required = true): ORMInterface
    {
        $scope = static fn(string $column, mixed $value): object => $required
            ? new RequiredColumnScope($column, $value)
            : new QueryScope([$column => $value]);

        return $this->withSchema(new Schema([
            User::class => [
                Schema::ROLE => 'user',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'user',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'email', 'balance'],
                Schema::SCHEMA => [],
                Schema::SCOPE => $scope('balance', 200),
                Schema::RELATIONS => [
                    'comments' => [
                        Relation::TYPE => Relation::HAS_MANY,
                        Relation::TARGET => Comment::class,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'user_id',
                        ],
                    ],
                    'tags' => [
                        Relation::TYPE => Relation::MANY_TO_MANY,
                        Relation::TARGET => Tag::class,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::THROUGH_ENTITY => TagContext::class,
                            Relation::INNER_KEY => 'id',
                            Relation::OUTER_KEY => 'id',
                            Relation::THROUGH_INNER_KEY => 'user_id',
                            Relation::THROUGH_OUTER_KEY => 'tag_id',
                        ],
                    ],
                ],
            ],
            Comment::class => [
                Schema::ROLE => 'comment',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'comment',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'user_id', 'level', 'message'],
                Schema::SCHEMA => [],
                Schema::SCOPE => $scope('level', 2),
                Schema::RELATIONS => [
                    'user' => [
                        Relation::TYPE => Relation::BELONGS_TO,
                        Relation::TARGET => User::class,
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::CASCADE => true,
                            Relation::NULLABLE => true,
                            Relation::INNER_KEY => 'user_id',
                            Relation::OUTER_KEY => 'id',
                        ],
                    ],
                ],
            ],
            Tag::class => [
                Schema::ROLE => 'tag',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'tag',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'name', 'level'],
                Schema::SCHEMA => [],
                Schema::SCOPE => $scope('level', 2),
                Schema::RELATIONS => [],
            ],
            TagContext::class => [
                Schema::ROLE => 'tag_context',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'tag_user_map',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => ['id', 'user_id', 'tag_id', 'as'],
                Schema::TYPECAST => ['id' => 'int', 'user_id' => 'int', 'tag_id' => 'int'],
                Schema::SCHEMA => [],
                Schema::SCOPE => $scope('as', 'b'),
                Schema::RELATIONS => [],
            ],
            Image::class => [
                Schema::ROLE => 'image',
                Schema::MAPPER => Mapper::class,
                Schema::DATABASE => 'default',
                Schema::TABLE => 'image',
                Schema::PRIMARY_KEY => 'id',
                Schema::COLUMNS => [
                    'id' => 'id',
                    'parentId' => 'parent_id',
                    'parentType' => 'parent_type',
                    'url' => 'url',
                ],
                Schema::SCHEMA => [],
                Schema::RELATIONS => [
                    'parent' => [
                        Relation::TYPE => Relation::BELONGS_TO_MORPHED,
                        Relation::TARGET => ImagedInterface::class,
                        Relation::LOAD => Relation::LOAD_PROMISE,
                        Relation::SCHEMA => [
                            Relation::NULLABLE => true,
                            Relation::CASCADE => true,
                            Relation::OUTER_KEY => 'id',
                            Relation::INNER_KEY => 'parentId',
                            Relation::MORPH_KEY => 'parentType',
                        ],
                    ],
                ],
            ],
        ]));
    }

    /**
     * @return list<string>
     */
    private function emails(iterable $users): array
    {
        $emails = [];
        foreach ($users as $user) {
            $emails[] = $user->email;
        }

        return $emails;
    }

    /**
     * @return list<string>
     */
    private function messages(iterable $comments): array
    {
        $messages = [];
        foreach ($comments as $comment) {
            $messages[] = $comment->message;
        }

        return $messages;
    }
}
