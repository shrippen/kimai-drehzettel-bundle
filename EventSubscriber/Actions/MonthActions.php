<?php

namespace KimaiPlugin\DrehzettelBundle\EventSubscriber\Actions;

use App\Event\PageActionsEvent;
use App\EventSubscriber\Actions\AbstractActionsSubscriber;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * Page header of the month: month PDF.
 */
final class MonthActions extends AbstractActionsSubscriber
{
    public static function getActionName(): string
    {
        return 'drehzettel_month';
    }

    public function onActions(PageActionsEvent $event): void
    {
        $payload = $event->getPayload();
        $engagement = $payload['engagement'] ?? null;
        $view = $payload['view'] ?? null;
        if (!$engagement instanceof Engagement || !\is_array($view)) {
            return;
        }

        $month = ['id' => $engagement->getId(), 'year' => $view['year'], 'month' => $view['month']];
        $event->addAction('pdf', ['url' => $this->path('drehzettel_month_pdf', $month), 'target' => '_blank', 'title' => 'drehzettel.action.month_pdf']);
    }
}
