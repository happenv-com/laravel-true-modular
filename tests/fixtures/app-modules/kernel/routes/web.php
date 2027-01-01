<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Myapp\Kernel\KernelController;

Route::get('/kernel/controller', KernelController::class);
Route::get('/kernel/closure', static fn (): string => 'kernel');
