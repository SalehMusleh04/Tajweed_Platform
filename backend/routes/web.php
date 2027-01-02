<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AccountRecoveryController;

Route::get('/account/public-email/verify/{id}/{hash}', [AccountRecoveryController::class, 'verify'])
    ->whereNumber('id')->middleware('throttle:6,1,public-email-verify')->name('public.email.verify');

Route::get('/', function () {
    return view('welcome');
});
