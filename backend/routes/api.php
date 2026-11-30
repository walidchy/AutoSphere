<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DocumentsController;
use App\Http\Controllers\ExpensesController;
use App\Http\Controllers\FleetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SupportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('ready', function () {
        DB::connection()->getPdo();
        return ['status' => 'ready'];
    })->middleware('throttle:ready');
    Route::middleware('throttle:catalog')->group(function () {
        Route::get('catalog', [CatalogController::class, 'index']);
        Route::get('catalog/meta', [CatalogController::class, 'metadata']);
        Route::get('catalog/vehicles/{slug}', [CatalogController::class, 'show']);
        Route::post('catalog/quote', [CatalogController::class, 'estimate'])->middleware('throttle:quote');
        Route::post('newsletter', [CustomerController::class, 'subscribe'])->middleware('throttle:newsletter');
        Route::get('offers', [PromotionController::class, 'publicIndex']);
        Route::get('content', [ContentController::class, 'published']);
        Route::get('reviews', [ReviewController::class, 'published']);
    });

    Route::middleware(['auth:sanctum', 'throttle:account'])->group(function () {
        Route::get('auth/me', fn (Request $request) => $request->user());
        Route::patch('auth/profile', [ProfileController::class, 'update']);
        Route::post('auth/password', [ProfileController::class, 'password'])->middleware('throttle:login');
        Route::prefix('customer')->group(function () {
            Route::get('bookings', [BookingController::class, 'index']);
            Route::post('bookings', [BookingController::class, 'create']);
            Route::get('bookings/{booking}', [BookingController::class, 'show']);
            Route::post('bookings/{booking}/transition', [BookingController::class, 'transition']);
            Route::get('bookings/{booking}/invoice', [BookingController::class, 'invoice']);
            Route::get('bookings/{booking}/documents', [DocumentsController::class, 'bookingIndex']);
            Route::post('bookings/{booking}/review', [ReviewController::class, 'create'])->middleware('throttle:lead');
            Route::get('documents/{document}', [DocumentsController::class, 'download'])->whereNumber('document');
            Route::post('bookings/{booking}/changes/quote', [BookingController::class, 'quoteChange']);
            Route::post('bookings/{booking}/changes', [BookingController::class, 'requestChange']);
            Route::get('sales', [SalesController::class, 'index']);
            Route::post('sales', [SalesController::class, 'create'])->middleware('throttle:lead');
            Route::get('sales/{sale}/quotations', [QuotationController::class, 'index'])->whereNumber('sale');
            Route::post('sales/{sale}/quotations/{quotation}/answer', [QuotationController::class, 'answer'])->whereNumber(['sale', 'quotation']);
            Route::get('sales/{sale}/quotations/{quotation}/pdf', [QuotationController::class, 'download'])->whereNumber(['sale', 'quotation']);
            Route::get('favorites', [CustomerController::class, 'favorites']);
            Route::put('favorites/{vehicle}', [CustomerController::class, 'addFavorite']);
            Route::delete('favorites/{vehicle}', [CustomerController::class, 'removeFavorite']);
            Route::get('support', [SupportController::class, 'index']);
            Route::post('support', [SupportController::class, 'create'])->middleware('throttle:support');
            Route::get('support/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket');
            Route::post('support/{ticket}/replies', [SupportController::class, 'reply'])->middleware('throttle:support')->whereNumber('ticket');
            Route::post('support/{ticket}/close', [SupportController::class, 'close'])->whereNumber('ticket');
        });

        Route::prefix('staff')->group(function () {
            Route::get('dashboard', [AdminController::class, 'dashboard']);
            Route::get('customers', [AdminController::class, 'customers']);
            Route::get('support', [SupportController::class, 'index']);
            Route::get('support/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket');
            Route::post('support/{ticket}/replies', [SupportController::class, 'reply'])->whereNumber('ticket');
            Route::post('support/{ticket}/close', [SupportController::class, 'close'])->whereNumber('ticket');
            Route::get('finance', [AdminController::class, 'finance']);
            Route::get('expenses', [ExpensesController::class, 'index']);
            Route::post('expenses', [ExpensesController::class, 'create']);
            Route::post('expenses/{expense}/review', [ExpensesController::class, 'review'])->whereNumber('expense');
            Route::get('promotions', [PromotionController::class, 'index']);
            Route::post('promotions/{id?}', [PromotionController::class, 'save'])->whereNumber('id');
            Route::get('configuration', [AdminController::class, 'configuration']);
            Route::post('branches/{id?}', [AdminController::class, 'branch'])->whereNumber('id');
            Route::post('categories/{id?}', [AdminController::class, 'category'])->whereNumber('id');
            Route::post('options/{id?}', [AdminController::class, 'option'])->whereNumber('id');
            Route::post('employees', [AdminController::class, 'employee']);
            Route::get('site', [AdminController::class, 'site']);
            Route::put('site', [AdminController::class, 'updateSite']);
            Route::get('content', [ContentController::class, 'index']);
            Route::post('content/{id?}', [ContentController::class, 'save'])->whereNumber('id');
            Route::get('content/{id}/revisions', [ContentController::class, 'revisions'])->whereNumber('id');
            Route::get('reviews', [ReviewController::class, 'index']);
            Route::post('reviews/{review}', [ReviewController::class, 'moderate'])->whereNumber('review');
            Route::get('vehicles', [FleetController::class, 'index']);
            Route::post('vehicles', [FleetController::class, 'save']);
            Route::put('vehicles/{vehicle}', [FleetController::class, 'save']);
            Route::get('vehicles/{vehicle}/documents', [DocumentsController::class, 'vehicleIndex']);
            Route::post('vehicles/{vehicle}/documents', [DocumentsController::class, 'vehicleUpload']);
            Route::post('vehicles/{vehicle}/status', [FleetController::class, 'status']);
            Route::post('vehicles/{vehicle}/blocks', [FleetController::class, 'block']);
            Route::delete('blocks/{allocation}', [FleetController::class, 'unblock'])->whereNumber('allocation');
            Route::get('calendar', [FleetController::class, 'calendar']);
            Route::get('bookings', [BookingController::class, 'index']);
            Route::post('bookings', [BookingController::class, 'create']);
            Route::get('bookings/{booking}', [BookingController::class, 'show']);
            Route::post('bookings/{booking}/transition', [BookingController::class, 'transition']);
            Route::post('bookings/{booking}/payments', [BookingController::class, 'payment']);
            Route::get('bookings/{booking}/invoice', [BookingController::class, 'invoice']);
            Route::get('bookings/{booking}/documents', [DocumentsController::class, 'bookingIndex']);
            Route::post('bookings/{booking}/documents', [DocumentsController::class, 'bookingUpload']);
            Route::get('documents/{document}', [DocumentsController::class, 'download'])->whereNumber('document');
            Route::post('bookings/{booking}/changes/{change}/review', [BookingController::class, 'reviewChange'])->whereNumber('change');
            Route::get('sales', [SalesController::class, 'index']);
            Route::post('sales/{sale}/transition', [SalesController::class, 'transition'])->whereNumber('sale');
            Route::get('sales/{sale}/quotations', [QuotationController::class, 'index'])->whereNumber('sale');
            Route::post('sales/{sale}/quotations', [QuotationController::class, 'issue'])->whereNumber('sale');
            Route::get('sales/{sale}/quotations/{quotation}/pdf', [QuotationController::class, 'download'])->whereNumber(['sale', 'quotation']);
        });
    });
});
