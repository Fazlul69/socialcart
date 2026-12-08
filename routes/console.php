<?php

use App\Jobs\PollCourierStatuses;
use Illuminate\Support\Facades\Schedule;

// Safety net for missed courier webhooks.
Schedule::job(new PollCourierStatuses)->everyThirtyMinutes()->withoutOverlapping();
