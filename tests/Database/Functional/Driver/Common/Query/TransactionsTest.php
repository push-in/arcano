<?php

declare(strict_types=1);

namespace Arcano\Database\Tests\Functional\Driver\Common\Query;

use Arcano\Database\Config\DatabaseConfig;
use Arcano\Database\Database;
use Arcano\Database\DatabaseManager;
use Arcano\Database\Tests\Functional\Driver\Common\BaseTest;

abstract class TransactionsTest extends BaseTest
{
    public function testOpenTransactionsAreRolledBackAtTheEndOfARequest(): void
    {
        $dbal = new DatabaseManager(new DatabaseConfig(['default' => 'default', 'databases' => [], 'connections' => []]));
        $dbal->addDriver('request', $this->database->getDriver());

        $this->database->begin();
        $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->database->begin();
        $this->database->table->insertOne(['name' => 'John', 'value' => 456]);

        $this->assertSame(2, $dbal->rollbackOpenTransactions());
        $this->assertSame(0, $this->database->getDriver()->getTransactionLevel());
        $this->assertSame(0, $this->database->table->count());
        $this->assertSame(0, $dbal->rollbackOpenTransactions());
    }

    public function testAfterCommitRunsRightAwayOutsideATransaction(): void
    {
        $ran = [];
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'now';
        });

        $this->assertSame(['now'], $ran);
    }

    public function testAfterCommitWaitsForTheOutermostCommitAndSeesTheCommittedRows(): void
    {
        $ran = [];
        $db = $this->database;
        $this->database->begin();
        $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->database->afterCommit(static function () use (&$ran, $db): void {
            $ran[] = 'first:' . $db->getDriver()->getTransactionLevel() . ':' . $db->table->count();
        });
        $this->database->begin();
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'nested';
        });
        $this->database->commit();

        $this->assertSame([], $ran, 'releasing a savepoint commits nothing yet');

        $this->database->commit();

        $this->assertSame(['first:0:1', 'nested'], $ran);
    }

    public function testAfterCommitCallbacksOfARolledBackTransactionNeverRun(): void
    {
        $ran = [];
        try {
            $this->database->transaction(function (Database $db) use (&$ran): void {
                $db->table->insertOne(['name' => 'Anton', 'value' => 123]);
                $db->afterCommit(static function () use (&$ran): void {
                    $ran[] = 'rolled back';
                });

                throw new \RuntimeException('abort');
            });
        } catch (\RuntimeException) {
        }

        $this->database->transaction(static function (Database $db) use (&$ran): void {
            $db->afterCommit(static function () use (&$ran): void {
                $ran[] = 'committed';
            });
        });

        $this->assertSame(['committed'], $ran);
    }

    public function testARolledBackSavepointDropsOnlyItsOwnCallbacks(): void
    {
        $ran = [];
        $this->database->begin();
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'outer';
        });
        $this->database->begin();
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'savepoint';
        });
        $this->database->rollback();
        $this->database->commit();

        $this->assertSame(['outer'], $ran);
    }

    public function testCallbacksOfTransactionsRolledBackAtTheEndOfARequestNeverRun(): void
    {
        $dbal = new DatabaseManager(new DatabaseConfig(['default' => 'default', 'databases' => [], 'connections' => []]));
        $dbal->addDriver('request', $this->database->getDriver());
        $ran = [];
        $this->database->begin();
        $this->database->begin();
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'stale';
        });
        $dbal->rollbackOpenTransactions();

        $this->database->begin();
        $this->database->commit();

        $this->assertSame([], $ran);
    }

    public function testAnAfterCommitCallbackThatThrowsRunsAfterTheCommitAndDropsTheRest(): void
    {
        $ran = [];
        $this->database->begin();
        $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'first';
            throw new \RuntimeException('callback failed');
        });
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'second';
        });

        try {
            $this->database->commit();
            $this->fail('the callback exception reaches the caller of commit()');
        } catch (\RuntimeException $e) {
            $this->assertSame('callback failed', $e->getMessage());
        }

        // The COMMIT already ran: the connection is out of the transaction and the row stays.
        $this->assertSame(0, $this->database->getDriver()->getTransactionLevel());
        $this->database->begin();
        $this->database->rollback();
        $this->assertSame(1, $this->database->table->count());
        $this->assertSame(['first'], $ran);
    }

    public function testADisconnectDropsTheCallbacksOfTheLostTransaction(): void
    {
        $ran = [];
        $this->database->begin();
        $this->database->afterCommit(static function () use (&$ran): void {
            $ran[] = 'lost';
        });
        $this->database->getDriver()->disconnect();

        $this->database->begin();
        $this->database->commit();

        $this->assertSame([], $ran);
    }

    public function testCommitTransactionInsert(): void
    {
        $this->database->begin();

        $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->assertSame(1, $this->database->table->count());

        $this->database->commit();

        $this->assertSame(1, $this->database->table->count());
    }

    public function testCommitTransactionInsertClosure(): void
    {
        $db = $this->database;

        $this->database->transaction(
            function () use ($db): void {
                $db->table->insertOne(['name' => 'Anton', 'value' => 123]);
                $this->assertSame(1, $this->database->table->count());
            },
        );

        $this->assertSame(1, $this->database->table->count());
    }

    public function testCommitTransactionInsertClosureIsolationLevel(): void
    {
        $db = $this->database;

        $this->database->transaction(
            function () use ($db): void {
                $db->table->insertOne(['name' => 'Anton', 'value' => 123]);
                $this->assertSame(1, $this->database->table->count());
            },
            Database::ISOLATION_READ_COMMITTED,
        );

        $this->assertSame(1, $this->database->table->count());
    }

    public function testCommitTransactionInsertClosureIsolationLevel1(): void
    {
        $db = $this->database;

        $this->database->transaction(
            function () use ($db): void {
                $db->table->insertOne(['name' => 'Anton', 'value' => 123]);
                $this->assertSame(1, $this->database->table->count());
            },
            Database::ISOLATION_READ_UNCOMMITTED,
        );

        $this->assertSame(1, $this->database->table->count());
    }

    public function testCommitTransactionInsertClosureIsolationLevel2(): void
    {
        $db = $this->database;

        $this->database->transaction(
            function () use ($db): void {
                $db->table->insertOne(['name' => 'Anton', 'value' => 123]);
                $this->assertSame(1, $this->database->table->count());
            },
            Database::ISOLATION_REPEATABLE_READ,
        );

        $this->assertSame(1, $this->database->table->count());
    }

    public function testCommitTransactionInsertClosureIsolationLevel3(): void
    {
        $db = $this->database;

        $this->database->transaction(
            function () use ($db): void {
                $db->table->insertOne(['name' => 'Anton', 'value' => 123]);
                $this->assertSame(1, $this->database->table->count());
            },
            Database::ISOLATION_SERIALIZABLE,
        );

        $this->assertSame(1, $this->database->table->count());
    }

    public function testRollbackTransactionInsert(): void
    {
        $this->database->begin();

        $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->assertSame(1, $this->database->table->count());

        $this->database->rollback();

        $this->assertSame(0, $this->database->table->count());
    }

    public function testRollbackTransactionInsertClosure(): void
    {
        $db = $this->database;

        try {
            $this->database->transaction(
                function () use ($db): void {
                    $db->table->insertOne(['name' => 'Anton', 'value' => 123]);
                    $this->assertSame(1, $this->database->table->count());

                    throw new \Error('Something happen');
                },
            );
        } catch (\Error $e) {
            $this->assertSame('Something happen', $e->getMessage());
        }

        $this->assertSame(0, $this->database->table->count());
    }

    public function testCommitTransactionNestedInsert(): void
    {
        $this->database->begin();

        $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->assertSame(1, $this->database->table->count());

        //Nested savepoint
        $this->database->begin();

        $this->database->table->insertOne(['name' => 'John', 'value' => 456]);
        $this->assertSame(2, $this->database->table->count());

        $this->database->commit();
        $this->assertSame(2, $this->database->table->count());

        $this->database->commit();
        $this->assertSame(2, $this->database->table->count());
    }

    public function testRollbackTransactionNestedInsert(): void
    {
        $this->database->begin();

        $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->assertSame(1, $this->database->table->count());

        //Nested savepoint
        $this->database->begin();

        $this->database->table->insertOne(['name' => 'John', 'value' => 456]);
        $this->assertSame(2, $this->database->table->count());

        $this->database->rollback();
        $this->assertSame(1, $this->database->table->count());

        $this->database->commit();
        $this->assertSame(1, $this->database->table->count());
    }

    public function testRollbackDDLChanges(): void
    {
        if (static::DRIVER === 'mysql') {
            $this->markTestSkipped('MySQL does not support DDL transactions.');
        }

        // Creating a new table with primary field
        $table = $this->database->table('table');
        $schema = $table->getSchema();
        $schema->primary('id');
        $schema->save();

        $this->database->begin();

        // Add a new field on a first transaction level
        $schema->integer('value');
        $schema->save();

        $this->assertTrue($table->hasColumn('value'));

        // Nested savepoint
        $this->database->begin();

        // Add another one field on a second transaction level
        $schema->integer('new_value');
        $schema->save();

        $this->assertTrue($table->hasColumn('new_value'));

        // Revert changes on the second level
        $this->database->rollback();

        // Commit changes on the first level
        $this->database->commit();

        $this->assertTrue($table->hasColumn('value'));
        $this->assertFalse($table->hasColumn('new_value'));
    }

    public function testSelectForUpdateException(): void
    {
        $id = $this->database->table->insertOne(['name' => 'Anton', 'value' => 123]);
        $this->assertSame(1, $this->database->table->count());

        $this->database->begin();
        $user = $this->database->table
            ->select()
            ->where('id', $id)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->forUpdate()
            ->run()
            ->fetch();

        $this->database->table->update(['value' => 234], ['id' => $user['id']])->run();
        $this->database->commit();

        $this->assertEquals(234, (int) $this->database->table->select()->run()->fetchColumn(2));
    }

    public function setUp(): void
    {
        parent::setUp();

        $schema = $this->database->table('table')->getSchema();
        $schema->primary('id');
        $schema->text('name');
        $schema->integer('value');
        $schema->save();
    }
}
