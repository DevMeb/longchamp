<?php

use App\Admin\AdminServiceProvider; // @admin
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    AdminServiceProvider::class, // @admin
];
