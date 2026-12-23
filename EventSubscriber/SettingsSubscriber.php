<?php

namespace KimaiPlugin\DrehzettelBundle\EventSubscriber;

use App\Event\SystemConfigurationEvent;
use App\Form\Model\Configuration;
use App\Form\Model\SystemConfiguration;
use App\Form\Type\YesNoType;
use KimaiPlugin\DrehzettelBundle\Service\UpdateCheck;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** The plugin's section on Kimai's settings page (System > Settings). */
class SettingsSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [SystemConfigurationEvent::class => 'onSettings'];
    }

    public function onSettings(SystemConfigurationEvent $event): void
    {
        $updates = (new Configuration(UpdateCheck::SETTING))
            ->setLabel('drehzettel.settings.update_check')
            ->setOptions(['help' => 'drehzettel.settings.update_check_help'])
            ->setTranslationDomain('messages')
            ->setRequired(false)
            ->setType(YesNoType::class);

        $event->addConfiguration(
            (new SystemConfiguration('drehzettel'))
                ->setTranslation('drehzettel.permission_section')
                ->setTranslationDomain('messages')
                ->setConfiguration([$updates])
        );
    }
}
