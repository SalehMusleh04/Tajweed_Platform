<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\ParentVerificationController;
use App\Http\Controllers\Api\Auth\ChildTransitionController;
use App\Http\Controllers\Api\Auth\AccountRecoveryController;

Route::get('/account/public-email/verify/{id}/{hash}', [AccountRecoveryController::class, 'verify'])
    ->whereNumber('id')->middleware('throttle:6,1,public-email-verify')->name('public.email.verify');

Route::match(['get', 'post'], '/account/child-transition/{child}/{token}', [ChildTransitionController::class, 'confirm'])
    ->whereNumber('child')->middleware(['signed', 'throttle:10,1,child-transition-confirm'])->name('family.transition.confirm');

Route::get('/account/email/verify/{id}/{hash}', [ParentVerificationController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1,parent-verify'])->name('verification.verify');

Route::get('/', function () {
    return view('welcome');
});
