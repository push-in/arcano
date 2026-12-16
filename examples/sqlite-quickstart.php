<?php

/**
 * The README's usage section, runnable: the two entities with attributes in
 * sqlite-quickstart/, the schema compiled from them, and an author saved with
 * two posts and loaded back with its posts, on an in-memory SQLite database.
 *
 *     composer install
 *     php examples/sqlite-quickstart.php
 */

declare(strict_types=1);

namespace Arcano\Examples\SqliteQuickstart;

use Arcano\Annotated\{Embeddings, Entities, MergeColumns, MergeIndexes, TableInheritance};
use Arcano\Annotated\Locator\{TokenizerEmbeddingLocator, TokenizerEntityLocator};
use Arcano\Database\Config\DatabaseConfig;
use Arcano\Database\Config\SQLite\MemoryConnectionConfig;
use Arcano\Database\Config\SQLiteDriverConfig;
use Arcano\Database\DatabaseManager;
use Arcano\ORM\{EntityManager, Factory, ORM, Schema};
use Arcano\Schema\{Compiler, Registry};
use Arcano\Schema\Generator as G;
use Spiral\Tokenizer\{Config\TokenizerConfig, Tokenizer};

require dirname(__DIR__) . '/vendor/autoload.php';
// The entities: an application loads them with its Composer autoloader.
require __DIR__ . '/sqlite-quickstart/Author.php';
require __DIR__ . '/sqlite-quickstart/Post.php';

$dbal = new DatabaseManager(new DatabaseConfig([
    'default' => 'default',
    'databases' => [
        'default' => ['connection' => 'sqlite'],
    ],
    'connections' => [
        // A file database: new SQLite\FileConnectionConfig(database: __DIR__ . '/app.sqlite').
        'sqlite' => new SQLiteDriverConfig(connection: new MemoryConnectionConfig()),
    ],
]));

// The tokenizer reads the entity directory (it skips files that include other
// files, such as this script).
$classes = (new Tokenizer(new TokenizerConfig(['directories' => [__DIR__ . '/sqlite-quickstart']])))->classLocator();

$schema = (new Compiler())->compile(new Registry($dbal), [
    new G\ResetTables(),
    new Embeddings(new TokenizerEmbeddingLocator($classes)),
    new Entities(new TokenizerEntityLocator($classes)),
    new TableInheritance(),
    new MergeColumns(),
    new G\GenerateRelations(),
    new G\GenerateModifiers(),
    new G\ValidateEntities(),
    new G\RenderTables(),
    new G\RenderRelations(),
    new G\RenderModifiers(),
    new G\ForeignKeys(),
    new MergeIndexes(),
    // Creates the tables in this empty database; an application runs
    // migrations instead (see Migrations below in the README).
    new G\SyncTables(),
    new G\GenerateTypecast(),
]);

$orm = new ORM(new Factory($dbal), new Schema($schema));

$author = new Author();
$author->name = 'Ada';
foreach (['Notes on the Analytical Engine', 'Sketch of the Engine'] as $title) {
    $post = new Post();
    $post->title = $title;
    $author->posts[] = $post;
}
(new EntityManager($orm))->persist($author)->run();

$orm->getHeap()->clean();
$loaded = $orm->getRepository(Author::class)->select()->load('posts')->wherePK($author->id)->fetchOne();
\assert($loaded instanceof Author);

printf("Author #%d %s has %d posts:\n", $loaded->id, $loaded->name, \count($loaded->posts));
foreach ($loaded->posts as $post) {
    printf("- %s\n", $post->title);
}
