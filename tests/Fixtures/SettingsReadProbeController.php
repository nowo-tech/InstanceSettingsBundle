<?php

declare(strict_types=1);

namespace Nowo\InstanceSettingsBundle\Tests\Fixtures;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * 1.27: a host page reading one plain setting (`?key=`) or one secret (`?secret=`), as a worker request does.
 */
#[AsController]
final readonly class SettingsReadProbeController
{
    public function __construct(
        private InstanceSettingsInterface $settings,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $secret = $request->query->getString('secret');

        return new Response($secret !== '' ? (string) $this->settings->getSecret($secret) : (string) $this->settings->getString($request->query->getString('key')));
    }
}
