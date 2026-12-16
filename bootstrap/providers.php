<?php

use App\Accounts\AccountsServiceProvider;
use App\Hotel\HotelServiceProvider;
use App\Monitoring\MonitoringServiceProvider;
use App\Providers\AppServiceProvider;
use App\Settings\SettingsServiceProvider;

return [
    AppServiceProvider::class,
    AccountsServiceProvider::class,
    SettingsServiceProvider::class,
    MonitoringServiceProvider::class,
    HotelServiceProvider::class,
];
