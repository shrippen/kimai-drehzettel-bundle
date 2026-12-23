<?php

namespace KimaiPlugin\DrehzettelBundle\EventSubscriber;

use KimaiPlugin\DrehzettelBundle\Domain\ApiError;
use KimaiPlugin\DrehzettelBundle\Domain\InvalidRules;
use KimaiPlugin\DrehzettelBundle\Service\EngagementAccess;
use KimaiPlugin\DrehzettelBundle\Service\PageSetups;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

/**
 * An engagement whose rules cannot be calculated: week, month and PDF name the
 * cause and link to its rules instead of a 500. The API answers by itself.
 */
final class InvalidRulesSubscriber implements EventSubscriberInterface
{
    private const ACTION = 'drehzettel_invalid_rules';

    public function __construct(
        private readonly EngagementAccess $access,
        private readonly PageSetups $pages,
        private readonly Environment $twig,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onException'];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getThrowable() instanceof InvalidRules) {
            return;
        }

        $html = $this->twig->render('@Drehzettel/drehzettel/invalid_rules.html.twig', [
            'page_setup' => $this->pages->create(self::ACTION),
            'engagement_id' => $this->access->canManage() ? $event->getRequest()->attributes->get('id') : null,
        ]);
        $event->setResponse(new Response($html, ApiError::HTTP_CONFLICT));
    }
}
