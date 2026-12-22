<?php

// Every preset is offered for a new engagement and opens in the ruleset list.
return [
    'presets can be picked and viewed' => static function (World $world): void {
        $lea = $world->browser('lea');
        $form = $lea->get('/de/drehzettel/engagement/new')['body'];
        foreach (KimaiPlugin\DrehzettelBundle\Service\RulesetCatalog::PRESETS as $key) {
            same(true, str_contains($form, 'value="' . $key . '"'), "$key in the form");
            same(200, $lea->get("/de/drehzettel/ruleset/view/$key")['status'], "$key opens");
        }
    },
];
