<?php

// A customer without a currency: money is shown in EUR everywhere, also in the engagement form.

return [
    'engagement form shows EUR without a customer currency' => static function (World $world): void {
        $world->run('UPDATE kimai2_customers c JOIN kimai2_projects p ON p.customer_id = c.id SET c.currency = "" WHERE p.id = ?', [$world->projectId()]);
        $form = $world->browser('lea')->get('/de/drehzettel/engagement/' . $world->engagement('mia') . '/edit')['body'];

        $gage = substr($form, (int) strpos($form, 'engagement[gage]') - 600, 1200);
        same(true, str_contains($gage, '€'), 'currency next to the gage');
    },
];
