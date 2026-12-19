<?php

use App\Providers\AppServiceProvider;
use App\Providers\LifecycleServiceProvider;
use App\Providers\NotificationServiceProvider;

return [
    AppServiceProvider::class,
    NotificationServiceProvider::class,
    LifecycleServiceProvider::class,
];
