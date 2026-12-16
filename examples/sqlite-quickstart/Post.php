<?php

declare(strict_types=1);

namespace Arcano\Examples\SqliteQuickstart;

use Arcano\Annotated\Annotation\{Column, Entity};

#[Entity(role: 'post')]
class Post
{
    #[Column(type: 'primary')]
    public ?int $id = null;

    #[Column(type: 'string(200)')]
    public string $title = '';
}
