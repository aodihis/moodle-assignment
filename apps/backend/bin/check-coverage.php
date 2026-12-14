<?php

/** Fails when the line coverage in a Clover report is below a minimum percentage. */

declare(strict_types=1);

[, $report, $minimum] = $argv;

$metrics = new SimpleXMLElement($report, dataIsURL: true)->project->metrics;

$percent = (100 * (int) $metrics['coveredstatements']) / (int) $metrics['statements'];

printf("Line coverage: %.2f%%, minimum %d%%\n", $percent, $minimum);

exit($percent >= (int) $minimum ? 0 : 1);
