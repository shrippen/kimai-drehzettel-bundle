<?php

require_once dirname(__DIR__) . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\FilmDayDraftReader;
use KimaiPlugin\DrehzettelBundle\Domain\RulesetCodec;
use KimaiPlugin\DrehzettelBundle\Domain\RulesetFormMapper;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Enum\Catering;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;

// Ruleset -> form -> ruleset changes nothing, for both presets.
foreach ([Rulesets::tvFfs2024(), Rulesets::tvFfs2024Reduced(), Rulesets::quarterHour()] as $rules) {
    $form = RulesetFormMapper::toForm($rules);
    $back = RulesetFormMapper::fromForm($form);
    check("form round trip {$rules->name}", RulesetCodec::toArray($rules), RulesetCodec::toArray($back));
}

$form = RulesetFormMapper::toForm(Rulesets::tvFfs2024());
check('form shows hours and percent', [10.0, 25.0, 11.0, 50.0, null], [$form['dailyTier1After'], $form['dailyTier1Percent'], $form['dailyTier2After'], $form['dailyTier2Percent'], $form['dailyTier3After']]);
check('form clock', ['22:00', '06:00'], [$form['nightFrom'], $form['nightTo']]);
check('form no fixed 6th day', null, $form['sixthDayPercent']);

// Emptying a tier slot removes the tier, clearing a category removes its surcharge.
$form['dailyTier2After'] = null;
$form['dailyTier2Percent'] = null;
$form['sundayPercent'] = '';
$edited = RulesetFormMapper::fromForm($form);
check('form removes a tier', 1, count($edited->dailyTiers));
check('form removes a category', null, $edited->surchargeFor(DayCategory::SUNDAY));
check('form keeps saturday', 2500, $edited->surchargeFor(DayCategory::SATURDAY)?->basisPoints);

// Hours with decimals: 10.5 h -> 630 min, 12.5 % -> 1250 bp.
$form['dailyTier1After'] = '10.5';
$form['dailyTier1Percent'] = '12.5';
$fine = RulesetFormMapper::fromForm($form);
check('form decimal hours and percent', [630, 1250], [$fine->dailyTiers[0]->afterMinutes, $fine->dailyTiers[0]->basisPoints]);

// Day form reader: bad input never breaks anything.
$day = FilmDayDraftReader::read(['break' => '60', 'catering' => 'on', 'category' => 'sunday', 'type' => 'travel', 'production_day' => '6', 'note' => '  Nachtdreh  ']);
check('draft reads values', [60, Catering::YES, DayCategory::SUNDAY, DayType::TRAVEL, 6, 'Nachtdreh'], [$day->breakMinutes, $day->catering, $day->category, $day->type, $day->productionDay, $day->note]);
$blank = FilmDayDraftReader::read([]);
check('draft defaults', [null, Catering::NO, null, DayType::WORKDAY, null, null], [$blank->breakMinutes, $blank->catering, $blank->category, $blank->type, $blank->productionDay, $blank->note]);
$bad = FilmDayDraftReader::read(['break' => '99999', 'category' => 'bogus', 'type' => 'nope', 'production_day' => '42', 'note' => str_repeat('x', 900)]);
// The note stays whole until it is stored, see DayNote::assign().
check('draft clamps and ignores junk', [720, null, DayType::WORKDAY, 7, 900], [$bad->breakMinutes, $bad->category, $bad->type, $bad->productionDay, mb_strlen($bad->note)]);
$neg = FilmDayDraftReader::read(['break' => '-5', 'production_day' => 'abc']);
check('draft negative and non numeric', [0, null], [$neg->breakMinutes, $neg->productionDay]);

// Extra pay is typed in currency units: comma or dot, clamped to 0..100,000.00.
check('draft extra pay comma', 1250, FilmDayDraftReader::read(['extra_pay' => '12,50'])->extraPayCents);
check('draft extra pay dot', 5000, FilmDayDraftReader::read(['extra_pay' => ' 50.00 '])->extraPayCents);
check('draft extra pay blank', 0, FilmDayDraftReader::read(['extra_pay' => ''])->extraPayCents);
check('draft extra pay junk', 0, FilmDayDraftReader::read(['extra_pay' => '12€'])->extraPayCents);
check('draft extra pay clamp', [0, 10000000], [FilmDayDraftReader::read(['extra_pay' => '-3'])->extraPayCents, FilmDayDraftReader::read(['extra_pay' => '999999'])->extraPayCents]);

// Shooting day of the production: 1..999, blank or junk is none.
check('draft shooting day', 37, FilmDayDraftReader::read(['shooting_day' => '37'])->shootingDayNumber);
check('draft shooting day blank', [null, null], [FilmDayDraftReader::read(['shooting_day' => ''])->shootingDayNumber, FilmDayDraftReader::read(['shooting_day' => 'x'])->shootingDayNumber]);
check('draft shooting day clamp', [1, 999], [FilmDayDraftReader::read(['shooting_day' => '0'])->shootingDayNumber, FilmDayDraftReader::read(['shooting_day' => '5000'])->shootingDayNumber]);

// Regression: saving the week grid reset productionDay (no input). Missing keys keep the stored value,
// a sent empty value clears it.
$stored = new KimaiPlugin\DrehzettelBundle\Entity\FilmDay();
$stored->setBreakMinutes(30);
$stored->setCatering(Catering::YES);
$stored->setCategory(DayCategory::HOLIDAY);
$stored->setDayType(DayType::TRAVEL);
$stored->setProductionDay(6);
$stored->setExtraPayCents(5000);
$stored->setShootingDayNumber(37);
$kept = FilmDayDraftReader::read(['break' => '15'], $stored, 'Reise');
check('draft keeps unsent fields', [15, Catering::YES, DayCategory::HOLIDAY, DayType::TRAVEL, 6, 'Reise', 5000, 37], [$kept->breakMinutes, $kept->catering, $kept->category, $kept->type, $kept->productionDay, $kept->note, $kept->extraPayCents, $kept->shootingDayNumber]);
$cleared = FilmDayDraftReader::read(['break' => '', 'catering' => '0', 'category' => '', 'type' => '', 'production_day' => '', 'note' => '', 'extra_pay' => '', 'shooting_day' => ''], $stored, 'Reise');
check('draft sent empty clears', [null, Catering::NO, null, DayType::WORKDAY, null, null, 0, null], [$cleared->breakMinutes, $cleared->catering, $cleared->category, $cleared->type, $cleared->productionDay, $cleared->note, $cleared->extraPayCents, $cleared->shootingDayNumber]);
check('draft production day sent', 7, FilmDayDraftReader::read(['production_day' => '7'], $stored)->productionDay);

// Travel days option on the rules form.
$travelForm = RulesetFormMapper::toForm(Rulesets::tvFfs2024());
check('form travel days default', 'excluded', $travelForm['travelDays']);
$travelForm['travelDays'] = 'counted';
check('form travel days counted', KimaiPlugin\DrehzettelBundle\Enum\TravelDays::COUNTED, RulesetFormMapper::fromForm($travelForm)->travelDays);

// Short days option on the rules form.
$shortForm = RulesetFormMapper::toForm(Rulesets::tvFfs2024());
check('form short days default', 'minimum', $shortForm['shortDays']);
$shortForm['shortDays'] = 'worked';
check('form short days worked', KimaiPlugin\DrehzettelBundle\Enum\ShortDays::WORKED, RulesetFormMapper::fromForm($shortForm)->shortDays);
