<?php

use App\Http\Controllers\Api\LabPublicFormController;
use Illuminate\Support\Facades\Route;

Route::get('/lab-forms/{form}', [LabPublicFormController::class, 'show'])->middleware('throttle:120,1');
Route::post('/site-forms/{project:uuid}/{section}', [\App\Http\Controllers\Api\SiteFormEntryController::class, 'store'])->whereUuid('section')->middleware('throttle:site-form-submissions')->name('site-forms.store');
Route::prefix('/site-shop/{project:uuid}')->controller(\App\Http\Controllers\Api\SiteShopController::class)->group(function (): void {
    Route::get('/products', 'products')->middleware('throttle:site-booking-reads')->name('site-shop.products');
    Route::post('/orders', 'store')->middleware('throttle:site-shop-orders')->name('site-shop.orders.store');
    Route::post('/quote', 'quote')->middleware('throttle:site-shop-quotes')->name('site-shop.quote');
    Route::get('/orders/{number}', 'show')->middleware('throttle:site-booking-reads')->name('site-shop.orders.show');
    Route::post('/orders/{number}/slip', 'slip')->middleware('throttle:site-shop-orders')->name('site-shop.orders.slip');
    Route::post('/orders/{number}/stripe', 'stripe')->middleware('throttle:site-shop-orders')->name('site-shop.orders.stripe');
});
Route::post('/site-stripe/{project:uuid}/webhook', \App\Http\Controllers\Api\SiteStripeWebhookController::class)->middleware('throttle:120,1')->name('site-stripe.webhook');
Route::prefix('/site-posts/{project:uuid}')->controller(\App\Http\Controllers\Api\SitePostController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('throttle:site-booking-reads')->name('site-posts.index');
    Route::get('/{key}', 'show')->where('key', '[a-z0-9]{8}')->middleware('throttle:site-booking-reads')->name('site-posts.show');
});
Route::prefix('/site-bookings/{project:uuid}')->controller(\App\Http\Controllers\Api\SiteBookingController::class)->group(function (): void {
    Route::get('/services', 'services')->middleware('throttle:site-booking-reads')->name('site-bookings.services');
    Route::get('/slots', 'slots')->middleware('throttle:site-booking-reads')->name('site-bookings.slots');
    Route::post('/', 'store')->middleware('throttle:site-booking-writes')->name('site-bookings.store');
    Route::post('/deposit', 'deposit')->middleware('throttle:site-booking-writes')->name('site-bookings.deposit');
    Route::get('/booking', 'booking')->middleware('throttle:site-booking-reads')->name('site-bookings.booking');
});
Route::post('/lab-forms/{form}/submissions', [LabPublicFormController::class, 'store'])->middleware('throttle:lab-form-submissions');
Route::post('/lab-widgets/{module}/contact', [\App\Http\Controllers\Api\LabPublicModuleController::class, 'contact'])->middleware('throttle:lab-widget-submissions');
Route::get('/lab-widgets/{module}/news', [\App\Http\Controllers\Api\LabPublicModuleController::class, 'news'])->middleware('throttle:120,1');
Route::get('/lab-widgets/{module}/storefront', [\App\Http\Controllers\Api\LabPublicModuleController::class, 'storefront'])->middleware('throttle:120,1');
Route::post('/lab-widgets/{module}/orders', [\App\Http\Controllers\Api\LabPublicModuleController::class, 'createOrder'])->middleware('throttle:lab-widget-submissions');
Route::post('/lab-widgets/{module}/quotes', [\App\Http\Controllers\Api\LabPublicModuleController::class, 'quote'])->middleware('throttle:lab-widget-quotes');
Route::get('/lab-widgets/{module}/orders/{order}', [\App\Http\Controllers\Api\LabPublicModuleController::class, 'showOrder'])->middleware('throttle:120,1');
Route::post('/lab-widgets/{module}/orders/{order}/slips', [\App\Http\Controllers\Api\LabPublicModuleController::class, 'submitOrderSlip'])->middleware('throttle:lab-widget-slips');
