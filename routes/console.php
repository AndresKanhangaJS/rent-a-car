<?php

use Illuminate\Support\Facades\Schedule;

// ADR 009: ficheiros de importação eliminados após 30 dias.
Schedule::command('imports:prune-files')->dailyAt('02:30')->withoutOverlapping();
