<?php

use App\Accounts\AccountsServiceProvider;
use App\Hotel\HotelServiceProvider;
use App\Providers\AppServiceProvider;
use App\Settings\SettingsServiceProvider;

return [
    AppServiceProvider::class,
    AccountsServiceProvider::class,
    SettingsServiceProvider::class,
    HotelServiceProvider::class,
];
