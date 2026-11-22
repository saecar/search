<?php

use App\Providers\AppServiceProvider;
use Dedoc\Scramble\ScrambleServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Maatwebsite\Excel\ExcelServiceProvider;

return [
    AppServiceProvider::class,
    SanctumServiceProvider::class,
    ExcelServiceProvider::class,
    ScrambleServiceProvider::class,
];
