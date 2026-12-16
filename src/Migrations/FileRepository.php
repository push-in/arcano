<?php

declare(strict_types=1);

namespace Arcano\Migrations;

use DateTimeInterface;
use Doctrine\Inflector\Inflector;
use Doctrine\Inflector\Rules\English\InflectorFactory;
use Spiral\Core\Container;
use Spiral\Core\FactoryInterface;
use Spiral\Files\Files;
use Spiral\Files\FilesInterface;
use Arcano\Migrations\Config\MigrationConfig;
use Arcano\Migrations\Exception\RepositoryException;
use Spiral\Tokenizer\Reflection\ReflectionFile;

/**
 * Stores migrations as files.
 *
 * @psalm-type TFileArray = array{
 *     filename: non-empty-string,
 *     class: class-string,
 *     order: int,
 *     created: DateTimeInterface,
 *     chunk: string,
 *     name: non-empty-string
 * }
 */
final class FileRepository implements RepositoryInterface
{
    // Migrations file name format. This format will be used when requesting new migration filename.
    private const FILENAME_FORMAT = '%s_%s_%s.php';

    // Timestamp format for files. New names are always written in UTC (as Phinx and the PAM CLI
    // `make:migration` do), so the order of the files is the order they were created in, whatever
    // the process time zone is.
    private const TIMESTAMP_FORMAT = 'Ymd.His';

    private int $chunkID = 0;
    private FactoryInterface $factory;
    private FilesInterface $files;
    private Inflector $inflector;

    public function __construct(private MigrationConfig $config, ?FactoryInterface $factory = null)
    {
        $this->files = new Files();
        $this->factory = $factory ?? new Container();
        $this->inflector = (new InflectorFactory())->build();
    }

    public function getMigrations(): array
    {
        $timestamps = [];
        $chunks = [];
        $migrations = [];

        foreach ($this->getFilesIterator() as $f) {
            if (!\class_exists($f['class'], false)) {
                //Attempting to load migration class (we can not relay on autoloading here)
                require_once($f['filename']);
            }

            /** @var MigrationInterface $migration */
            $migration = $this->factory->make($f['class']);

            $timestamps[] = $f['order'];
            $chunks[] = $f['chunk'];
            $migrations[] = $migration->withState(new State($f['name'], $f['created']));
        }

        \array_multisort($timestamps, $chunks, SORT_NATURAL, $migrations);

        return $migrations;
    }

    public function registerMigration(string $name, string $class, ?string $body = null): string
    {
        if (empty($body) && !\class_exists($class)) {
            throw new RepositoryException(
                "Unable to register migration '{$class}', representing class does not exists",
            );
        }

        $currentTimeStamp = \gmdate(self::TIMESTAMP_FORMAT);
        $inflectedName = $this->inflector->tableize($name);

        foreach ($this->getMigrations() as $migration) {
            if ($migration::class === $class) {
                throw new RepositoryException(
                    "Unable to register migration '{$class}', migration already exists",
                );
            }

            if (
                $migration->getState()->getName() === $inflectedName
                && $migration->getState()->getTimeCreated()->format(self::TIMESTAMP_FORMAT) === $currentTimeStamp
            ) {
                throw new RepositoryException(
                    "Unable to register migration '{$inflectedName}', migration under the same name already exists",
                );
            }
        }

        if (empty($body)) {
            //Let's read body from a given class filename
            $body = $this->files->read((new \ReflectionClass($class))->getFileName());
        }

        $filename = $this->createFilename($name, $currentTimeStamp);

        //Copying
        $this->files->write($filename, $body, FilesInterface::READONLY, true);

        return $filename;
    }

    /**
     * @return \Generator<int, TFileArray>
     */
    private function getFilesIterator(): \Generator
    {
        foreach (
            \array_merge(
                [$this->config->getDirectory()],
                $this->config->getVendorDirectories(),
            ) as $directory
        ) {
            $directory === '' and $directory = '.';
            yield from $this->getFiles($directory);
        }
    }

    /**
     * Internal method to fetch all migration filenames.
     *
     * @param non-empty-string $directory
     *
     * @return \Generator<int, TFileArray>
     */
    private function getFiles(string $directory): \Generator
    {
        foreach ($this->files->getFiles($directory, '*.php') as $filename) {
            $reflection = new ReflectionFile($filename);
            $definition = \explode('_', \basename($filename, '.php'), 3);

            if (\count($definition) < 3) {
                throw new RepositoryException("Invalid migration filename '{$filename}'");
            }

            $created = \DateTime::createFromFormat(self::TIMESTAMP_FORMAT, $definition[0]);
            if ($created === false) {
                throw new RepositoryException("Invalid migration filename '{$filename}' - corrupted date format");
            }

            // Order by the stamp read as UTC, the clock it is written in. Reading it in the process
            // time zone would move a stamp that falls in a skipped DST hour an hour forward, behind
            // a later file. `created` keeps the local reading: it is what the migrations table holds.
            $order = \DateTimeImmutable::createFromFormat(
                '!' . self::TIMESTAMP_FORMAT,
                $definition[0],
                new \DateTimeZone('UTC'),
            );
            if ($order === false) {
                throw new RepositoryException("Invalid migration filename '{$filename}' - corrupted date format");
            }

            $classes = $reflection->getClasses();
            if ($classes === []) {
                throw new RepositoryException(\sprintf(
                    "Migration file '%s' must declare a named class extending %s; "
                    . 'anonymous classes (return new class ...) are not supported',
                    $filename,
                    Migration::class,
                ));
            }

            yield [
                'filename' => $filename,
                'order' => $order->getTimestamp(),
                'class' => $classes[0],
                'created' => $created,
                'chunk' => $definition[1],
                'name' => $definition[2],
            ];
        }
    }

    /**
     * Request new migration filename based on user input and the given UTC timestamp.
     */
    private function createFilename(string $name, string $timestamp): string
    {
        $name = $this->inflector->tableize($name);

        $filename = \sprintf(
            self::FILENAME_FORMAT,
            $timestamp,
            $this->chunkID++,
            $name,
        );

        return $this->files->normalizePath(
            $this->config->getDirectory() . FilesInterface::SEPARATOR . $filename,
        );
    }
}
