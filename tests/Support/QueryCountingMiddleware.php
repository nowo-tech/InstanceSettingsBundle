<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Support;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use SensitiveParameter;

/**
 * DBAL middleware of the process cache tests (1.27): tells {@see QueryCounter} about every statement of the kernel's
 * connection (DBAL 3 and 4: prepare() and query()).
 */
final readonly class QueryCountingMiddleware implements Middleware
{
    public function __construct(
        private QueryCounter $counter,
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this->counter) extends AbstractDriverMiddleware {
            public function __construct(
                Driver $driver,
                private readonly QueryCounter $counter,
            ) {
                parent::__construct($driver);
            }

            public function connect(#[SensitiveParameter] array $params): Connection
            {
                return new class(parent::connect($params), $this->counter) extends AbstractConnectionMiddleware {
                    public function __construct(
                        Connection $connection,
                        private readonly QueryCounter $counter,
                    ) {
                        parent::__construct($connection);
                    }

                    public function prepare(string $sql): Statement
                    {
                        $this->counter->seen($sql);

                        return parent::prepare($sql);
                    }

                    public function query(string $sql): Result
                    {
                        $this->counter->seen($sql);

                        return parent::query($sql);
                    }
                };
            }
        };
    }
}
