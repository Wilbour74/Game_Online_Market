<?php

use App\Http\Controllers\ActivationController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DisputeController as AdminDisputeController;
use App\Http\Controllers\Admin\IdentityDocumentController;
use App\Http\Controllers\Admin\KeyController as AdminKeyController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\GameAssistantController;
use App\Http\Controllers\GamesController;
use App\Http\Controllers\GuaranteeController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Profile\KeyReportController;
use App\Http\Controllers\Profile\OrderController as ProfileOrderController;
use App\Http\Controllers\Profile\SellerRatingController;
use App\Http\Controllers\Profile\SellerRequestController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Seller\DisputeController as SellerDisputeController;
use App\Http\Controllers\Seller\GameSearchController;
use App\Http\Controllers\Seller\KeyController as SellerKeyController;
use App\Http\Controllers\Seller\NotificationController;
use App\Http\Controllers\Seller\PriceSuggestionController;
use App\Http\Controllers\Seller\StatsController;
use App\Http\Controllers\SmartRecommendationController;
use App\Http\Controllers\SurpriseController;
use App\Http\Controllers\TermsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

Route::get('/', HomeController::class)->name('home');

Route::get('/dashboard', fn (Request $request) => redirect($request->user()->homeUrl()))
    ->middleware('auth')
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/notifications', [ProfileController::class, 'updateNotifications'])
        ->middleware('role:seller')
        ->name('profile.notifications.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/profile/seller-request', [SellerRequestController::class, 'create'])->name('profile.seller-request.create');
    Route::post('/profile/seller-request/etapes/{step}', [SellerRequestController::class, 'saveStep'])
        ->whereIn('step', ['1', '2', '3'])
        ->name('profile.seller-request.step');
    Route::post('/profile/seller-request', [SellerRequestController::class, 'store'])->name('profile.seller-request.store');
    Route::get('/profile/orders', [ProfileOrderController::class, 'index'])->name('profile.orders.index');
    Route::get('/profile/orders/{order}', [ProfileOrderController::class, 'show'])->name('profile.orders.show');
    Route::put('/profile/orders/{order}/ratings/{seller}', [SellerRatingController::class, 'update'])
        ->whereNumber('seller')
        ->name('profile.orders.ratings.update');
    Route::get('/profile/orders/{order}/keys/{gameKey}/report', [KeyReportController::class, 'create'])
        ->whereNumber('gameKey')
        ->name('profile.orders.keys.report.create');
    Route::post('/profile/orders/{order}/keys/{gameKey}/report', [KeyReportController::class, 'store'])
        ->whereNumber('gameKey')
        ->name('profile.orders.keys.report.store');
    Route::get('/profile/reports', [KeyReportController::class, 'index'])->name('profile.reports.index');
    Route::get('/profile/reports/{report}', [KeyReportController::class, 'show'])->name('profile.reports.show');
    // Capture : l'acheteur, le vendeur concerné et un admin (policy), jamais le disque public.
    Route::get('/reports/{report}/screenshot', [KeyReportController::class, 'screenshot'])->name('reports.screenshot');

    Route::middleware('role:seller')->prefix('seller')->name('seller.')->group(function () {
        Route::get('/keys', [SellerKeyController::class, 'index'])->name('keys.index');
        Route::post('/keys', [SellerKeyController::class, 'store'])->name('keys.store');
        Route::patch('/keys/{gameKey}', [SellerKeyController::class, 'update'])->name('keys.update');
        Route::delete('/keys/{gameKey}', [SellerKeyController::class, 'destroy'])->name('keys.destroy');
        Route::get('/games/search', GameSearchController::class)->name('games.search');
        Route::get('/games/price-suggestion', PriceSuggestionController::class)->middleware('throttle:60,1')->name('games.price-suggestion');
        Route::get('/stats', StatsController::class)->name('stats');
        Route::get('/disputes', [SellerDisputeController::class, 'index'])->name('disputes.index');
        Route::post('/disputes/{report}/replace', [SellerDisputeController::class, 'replace'])->name('disputes.replace');
        Route::post('/disputes/{report}/refund', [SellerDisputeController::class, 'refund'])->name('disputes.refund');
        Route::post('/disputes/{report}/contest', [SellerDisputeController::class, 'contest'])->name('disputes.contest');
        Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        // Un invité part vers /login (groupe `auth`), un non-admin reçoit 403.
        Route::get('/users/{user}/identity-document', IdentityDocumentController::class)
            ->whereNumber('user')
            ->name('users.identity-document');
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role');
        Route::patch('/users/{user}/suspension', [AdminUserController::class, 'updateSuspension'])->name('users.suspension');
        Route::patch('/users/{user}/seller-request', [AdminUserController::class, 'reviewSellerRequest'])->name('users.seller-request');
        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/keys', [AdminKeyController::class, 'index'])->name('keys.index');
        Route::delete('/keys/{gameKey}', [AdminKeyController::class, 'destroy'])->name('keys.destroy');
        Route::get('/disputes', [AdminDisputeController::class, 'index'])->name('disputes.index');
        Route::post('/disputes/{report}/refund', [AdminDisputeController::class, 'refund'])->name('disputes.refund');
        Route::post('/disputes/{report}/reject', [AdminDisputeController::class, 'reject'])->name('disputes.reject');
        Route::post('/disputes/{report}/replace', [AdminDisputeController::class, 'replace'])->name('disputes.replace');
        Route::post('/disputes/{report}/request-replacement', [AdminDisputeController::class, 'requestReplacement'])->name('disputes.request-replacement');
    });
});

Route::get('/garantie', GuaranteeController::class)->name('warranty');
Route::get('/cgv', TermsController::class)->name('terms');
Route::get('/activation/{launcher}', [ActivationController::class, 'show'])->name('activation.show');

Route::get('/games', [GamesController::class, 'index'])->name('games.index');
Route::post('/games/chat', GameAssistantController::class)
    ->middleware('throttle:10,1')
    ->name('games.chat');
Route::post('/games/smart-recommendations', SmartRecommendationController::class)
    ->middleware(['auth', 'throttle:5,1'])
    ->name('games.smart-recommendations');
Route::get('/games/{game}', [GamesController::class, 'show'])->name('games.show');

Route::get('/surprise', [SurpriseController::class, 'index'])->name('surprise.index');
Route::get('/surprise/draw', [SurpriseController::class, 'draw'])
    ->middleware('throttle:30,1')
    ->name('surprise.draw');

Route::get('/cart/state', [CartController::class, 'state'])->name('cart.state');
Route::post('/cart/items', [CartController::class, 'store'])->name('cart.items.store');
Route::post('/cart/import', [CartController::class, 'import'])->name('cart.import');
Route::delete('/cart/items/{offerId}', [CartController::class, 'destroy'])
    ->whereNumber('offerId')
    ->name('cart.items.destroy');
Route::delete('/cart/items', [CartController::class, 'clear'])->name('cart.clear');
Route::get('/cart/checkout', [CartController::class, 'checkout'])->name('cart.checkout');
Route::post('/cart/resolve', [CartController::class, 'resolve'])
    ->middleware('auth')
    ->name('cart.resolve');
Route::middleware('auth')->group(function () {
    Route::post('/cart/payment', [PaymentController::class, 'start'])->name('cart.payment.start');
    Route::get('/cart/payment/success', [PaymentController::class, 'success'])->name('cart.payment.success');
    Route::get('/cart/payment/cancel', [PaymentController::class, 'cancel'])->name('cart.payment.cancel');
});
Route::post('/stripe/webhook', [PaymentController::class, 'webhook'])->name('stripe.webhook');

require __DIR__.'/auth.php';

// Passe par le groupe web pour que la page 404 connaisse la session et l'utilisateur.
Route::fallback(function (Request $request) {
    // Le chemin existe pour d'autres méthodes : 405 avec l'en-tête Allow, sinon 404.
    $allowed = [];

    foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        try {
            Route::getRoutes()->match(Request::create($request->getPathInfo(), $method));
            $allowed[] = $method;
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
        }
    }

    // Le fallback ne répond qu'en GET/HEAD : il ne compte pas comme une méthode permise.
    $allowed = array_values(array_diff($allowed, ['GET']));

    throw $allowed === [] ? new NotFoundHttpException : new MethodNotAllowedHttpException($allowed);
});
