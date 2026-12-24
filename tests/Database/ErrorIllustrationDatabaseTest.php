<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Database;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Nowo\InstanceSettingsBundle\Brand\BrandErrorIllustrationProvider;
use Nowo\InstanceSettingsBundle\File\ImageUpload;
use Nowo\InstanceSettingsBundle\Tests\Integration\Kernel\InstanceSettingsTestKernel;
use Nowo\InstanceSettingsBundle\Tests\Support\ImageFactory;
use Nowo\UiKitBundle\View\ErrorIllustration;
use Symfony\Component\Filesystem\Filesystem;

/**
 * 1.26 (Beacon spec 298, audit ZPO-2): the error illustration provider on `files.store: doctrine` against a real
 * database, while the host's transaction is aborted (PostgreSQL 25P02: every statement fails until the rollback) and
 * while the host's entity manager is closed. The error page never throws; once the host rolled back, the next request
 * resolves the upload again (nothing was memoised from the failure).
 */
final class ErrorIllustrationDatabaseTest extends DatabaseTestCase
{
    public function testAnAbortedHostTransactionAndAClosedHostManager(): void
    {
        (new Filesystem())->mkdir(InstanceSettingsTestKernel::baseDir() . '/public');
        $kernel = $this->boot([
            'web_ui' => ['enabled' => false],
            'brand'  => [
                'enabled'             => true,
                'public_dir'          => InstanceSettingsTestKernel::baseDir() . '/public',
                'defaults'            => ['name' => 'Acme'],
                'extra_images'        => ['mascot' => []],
                'error_illustrations' => ['base' => 'mascot'],
            ],
        ]);
        $settings = $this->settings($kernel);
        $settings->save('brand', ['extra_mascot' => ImageUpload::fromBytes(ImageFactory::png(48, 32))]);
        $settings->reset();
        $provider = $this->container($kernel)->get(BrandErrorIllustrationProvider::SERVICE_ID);
        self::assertInstanceOf(BrandErrorIllustrationProvider::class, $provider);
        $resolved = $provider->getIllustration(500);
        self::assertInstanceOf(ErrorIllustration::class, $resolved);
        self::assertSame([48, 32], [$resolved->width, $resolved->height]);

        // The host's transaction fails on a statement, then the error page renders (a new request: no memo).
        $settings->reset();
        $connection = $this->connection($kernel);
        $connection->beginTransaction();
        try {
            $connection->executeQuery('SELECT * FROM nowo_no_such_table');
            self::fail('Expected the statement to fail.');
        } catch (DbalException) {
        }
        $during = $provider->getIllustration(500);
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::assertNull($during, 'PostgreSQL: the aborted transaction refuses every read, UiKit\'s map');
        } else {
            self::assertSame($resolved->src, $during?->src, 'MySQL / MariaDB keep the transaction usable');
        }
        $connection->rollBack();
        $settings->reset();
        self::assertSame($resolved->src, $provider->getIllustration(500)?->src, 'after the rollback the next request resolves the upload');

        // A closed host entity manager does not reach the bundle's reads.
        $manager = $this->container($kernel)->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        $manager->close();
        $settings->reset();
        self::assertSame($resolved->src, $provider->getIllustration(404)?->src);
    }
}
