<?php

namespace KimaiPlugin\DrehzettelBundle\EventSubscriber;

use App\Event\ThemeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Twig\Environment;

/**
 * Two small, sitewide additions via Kimai's own theme extension points
 * (App\Event\ThemeEvent - see base.html.twig's "trigger()" calls), requested
 * 2026-09-23:
 *
 * 1. The kit CSS (kpu- classes only, inert elsewhere), so Kimai's own pages
 *    can use the kit markers: the Drehzettel fields TimesheetFormExtension
 *    adds to the timesheet form are wrapped in one kit field group (form
 *    concept A, https://claude.ai/artifact/CB2kY9aB66GbHzLTVnTZjS), and the
 *    film days ContractSubscriber marks on /contract become kit calendar
 *    days of kind "entity" (both purple with Knust, Kante's entity colour).
 *    Plus (2026-09-24) ".dz-hidden" for the fields TimesheetFormExtension
 *    renders but starts collapsed on a brand-new entry.
 * 2. JS (views/theme/timesheet_form.html.twig) that calls the plugin's own API (research/api-external-clients.md)
 *    when the project *or activity* field changes on a timesheet form, so
 *    picking a project(+activity) with an active engagement gives immediate
 *    visual feedback (an info alert) and, since 2026-09-24, actually
 *    reveals TimesheetFormExtension's five fields live - they used to only
 *    appear after saving and reopening the entry, since that class only
 *    decided once, at the form's initial build time (see that class's own
 *    doc comment). An engagement may also restrict itself to specific
 *    activities (Entity\Engagement::activityIds) - e.g. excluding a private
 *    "Anfahrt"/commute activity from the same project - so both fields are
 *    read and sent, not just the project. URL and both texts (shown vs.
 *    after-save) come as data attributes of the script tag, translated for
 *    the current user.
 *
 * Both are inert on every other page: the CSS only styles classes/selectors
 * that no other page uses, and the JS no-ops unless a "*_project" select is
 * actually present.
 */
class ThemeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Environment $twig,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ThemeEvent::STYLESHEET => 'onStylesheet',
            ThemeEvent::JAVASCRIPT => 'onJavascript',
        ];
    }

    public function onStylesheet(ThemeEvent $event): void
    {
        $event->addContent($this->twig->render('@Drehzettel/_kit/assets.html.twig', ['kpu_part' => 'css']));
        $event->addContent(<<<'HTML'
            <style>
                .dz-hidden{display:none!important;}
            </style>
            HTML);
    }

    // The API URL comes from the router, so Kimai under a sub path (/kimai/api/...) works too.
    public function onJavascript(ThemeEvent $event): void
    {
        $event->addContent($this->twig->render('@Drehzettel/theme/timesheet_form.html.twig'));
    }
}
