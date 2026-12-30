<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Integration\Kernel;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Replaces `services_resetter` in the worker kernels: FrankenPHP worker mode with kernel reset false, so nothing tagged
 * `kernel.reset` is reset between requests. A no-op and not a removal: since Symfony 7.4.28 / 8.1.16 / 8.2.3 the
 * framework's own `console.command.error_dumper` needs the service.
 */
final class NoopServicesResetter implements ResetInterface
{
    public function reset(): void
    {
    }
}
