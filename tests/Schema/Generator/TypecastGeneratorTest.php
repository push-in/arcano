<?php

declare(strict_types=1);

namespace Arcano\Schema\Tests\Generator;

use Arcano\ORM\Schema;
use Arcano\Schema\Compiler;
use Arcano\Schema\Definition\Entity;
use Arcano\Schema\Definition\Field;
use Arcano\Schema\Generator\GenerateTypecast;
use Arcano\Schema\Generator\RenderTables;
use Arcano\Schema\Registry;
use Arcano\Schema\Tests\BaseTest;
use Arcano\Schema\Tests\Fixtures\User;

abstract class TypecastGeneratorTest extends BaseTest
{
    public function testCompiledUser(): void
    {
        $e = User::define();

        $r = new Registry($this->dbal);
        $r->register($e)->linkTable($e, 'default', 'user');

        $c = new Compiler();
        $schema = $c->compile($r, [new RenderTables(), new GenerateTypecast()]);


        $this->assertSame('int', $schema['user'][Schema::TYPECAST]['p_id']);
        $this->assertSame('float', $schema['user'][Schema::TYPECAST]['p_balance']);
        $this->assertSame('datetime', $schema['user'][Schema::TYPECAST]['p_created_at']);
        $this->assertSame('string', $schema['user'][Schema::TYPECAST]['p_name']);

        $this->assertTrue(in_array($schema['user'][Schema::TYPECAST]['p_id'], ['int', 'bool']));
    }

    public function testCalendarColumnsKeepTheirOwnRules(): void
    {
        $e = new Entity();
        $e->setRole('calendar');
        $e->setClass(User::class);
        $e->getFields()->set('id', (new Field())->setType('primary')->setColumn('id')->setPrimary(true));
        $e->getFields()->set('day', (new Field())->setType('date')->setColumn('day'));
        $e->getFields()->set('opens', (new Field())->setType('time')->setColumn('opens'));
        $e->getFields()->set('starts', (new Field())->setType('datetime')->setColumn('starts'));
        $e->getFields()->set('stamp', (new Field())->setType('timestamp')->setColumn('stamp'));

        $r = new Registry($this->dbal);
        $r->register($e)->linkTable($e, 'default', 'calendar');
        $schema = (new Compiler())->compile($r, [new RenderTables(), new GenerateTypecast()]);

        $this->assertSame('date', $schema['calendar'][Schema::TYPECAST]['day']);
        $this->assertSame('time', $schema['calendar'][Schema::TYPECAST]['opens']);
        $this->assertSame('datetime', $schema['calendar'][Schema::TYPECAST]['starts']);
        $this->assertSame('datetime', $schema['calendar'][Schema::TYPECAST]['stamp']);
    }
}
