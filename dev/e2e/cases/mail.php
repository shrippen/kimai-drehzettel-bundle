<?php

// Mail dialog of an engagement.

return [
    'mail settings announce no mail after the contract' => static function (World $world): void {
        $engagement = $world->engagement('mia');
        $world->run('INSERT INTO kimai2_ext_drehzettel_mail_recipient (engagement_id, email, rhythm, weekday, hour) VALUES (?, "office@example.test", "weekly", 1, 7)', [$engagement]);
        $mia = $world->browser('mia');
        $announces = static fn (): bool => str_contains($mia->get("/de/drehzettel/$engagement/mail/settings")['body'], 'Nächster Versand');

        same(true, $announces(), 'running contract');

        $world->change('kimai2_ext_drehzettel_engagement', $engagement, ['valid_to' => '2026-03-11']);
        same(false, $announces(), 'contract over');
    },
];
