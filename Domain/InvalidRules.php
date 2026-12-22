<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

/**
 * Stored rules that give no hourly rate: a gage for 0 hours. The rules form
 * takes at least 1 since 0.4.0, older rules may still hold it.
 */
final class InvalidRules extends \DomainException
{
}
