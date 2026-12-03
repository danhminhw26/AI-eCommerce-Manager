<?php

use Illuminate\Support\Facades\Schedule;

// Cần cron: * * * * * cd /duong-dan && php artisan schedule:run >> /dev/null 2>&1
// và một worker hàng đợi: php artisan queue:work --tries=3
Schedule::command('integrations:refresh-tokens')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('integrations:sync')->everyTenMinutes()->withoutOverlapping();
