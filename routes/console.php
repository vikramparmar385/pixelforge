<?php

use Illuminate\Support\Facades\Schedule;

// Safety net for lost webhooks. withoutOverlapping: a slow run never doubles up.
Schedule::command('generations:reconcile')->everyMinute()->withoutOverlapping();
