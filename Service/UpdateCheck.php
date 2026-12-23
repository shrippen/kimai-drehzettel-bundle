<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use App\Configuration\SystemConfiguration;
use App\Plugin\PluginManager;

/**
 * The hint on a newer release: the installed version, and whether administrators want it.
 * The request itself runs in the browser (kit.update_hint), never on the server.
 */
class UpdateCheck
{
    // System setting, on by default (DrehzettelExtension).
    public const SETTING = 'drehzettel.update_check';

    private const PLUGIN = 'DrehzettelBundle';

    public function __construct(
        private readonly SystemConfiguration $settings,
        private readonly PluginManager $plugins,
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->find(self::SETTING);
    }

    public function version(): string
    {
        return $this->plugins->getPlugin(self::PLUGIN)?->getMetadata()->getVersion() ?? '';
    }
}
