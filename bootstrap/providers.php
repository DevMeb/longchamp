<?php

use App\Accounts\AccountsServiceProvider;
use App\Hotel\HotelServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    AccountsServiceProvider::class,
    HotelServiceProvider::class,
];
