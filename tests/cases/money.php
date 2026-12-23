<?php

require_once dirname(__DIR__) . '/support.php';
require_once dirname(__DIR__) . '/kimai.php';

use KimaiPlugin\DrehzettelBundle\Domain\Units;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

// Currency of an engagement: its customer's, EUR as long as there is none.
$engagement = new Engagement();
check('currency without project', 'EUR', $engagement->getCurrency());
$engagement->setProject(new App\Entity\Project(null));
check('currency without customer', 'EUR', $engagement->getCurrency());
$engagement->setProject(new App\Entity\Project(new App\Entity\Customer(null)));
check('currency customer without one', 'EUR', $engagement->getCurrency());
$engagement->setProject(new App\Entity\Project(new App\Entity\Customer('')));
check('currency customer with an empty one', 'EUR', $engagement->getCurrency());
$engagement->setProject(new App\Entity\Project(new App\Entity\Customer('CHF')));
check('currency of the customer', 'CHF', $engagement->getCurrency());

// Amounts: cents in storage, currency units in forms and pages.
check('cents to amount', [1581.0, 9.5, 0.01, 0.0], array_map(Units::amount(...), [158100, 950, 1, 0]));
check('amount to cents', [158100, 950, 29, 0], array_map(Units::cents(...), [1581.0, 9.5, 0.29, null]));
check('basis points to percent', [25.0, 12.5, 0.0], array_map(Units::percent(...), [2500, 1250, 0]));
