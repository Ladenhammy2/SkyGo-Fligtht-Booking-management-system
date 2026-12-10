<?php

use App\Domain\Reporting\Services\ReportService;
use App\Http\Controllers\Api\V1\Admin\AdminBookingController;
use App\Http\Controllers\Api\V1\Admin\AdminFraudController;
use App\Http\Controllers\Api\V1\Admin\AdminLedgerController;
use App\Http\Controllers\Api\V1\Admin\AdminNotificationTemplateController;
use App\Http\Controllers\Api\V1\Admin\AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\AdminPrivacyRequestController;
use App\Http\Controllers\Api\V1\Admin\AdminReconciliationController;
use App\Http\Controllers\Api\V1\Admin\AircraftController;
use App\Http\Controllers\Api\V1\Admin\AircraftTypeController;
use App\Http\Controllers\Api\V1\Admin\AirlineController;
use App\Http\Controllers\Api\V1\Admin\AirportController;
use App\Http\Controllers\Api\V1\Admin\AncillaryController;
use App\Http\Controllers\Api\V1\Admin\BookingClassController;
use App\Http\Controllers\Api\V1\Admin\CheckinController;
use App\Http\Controllers\Api\V1\Admin\CityController;
use App\Http\Controllers\Api\V1\Admin\CmsController;
use App\Http\Controllers\Api\V1\Admin\CountryController;
use App\Http\Controllers\Api\V1\Admin\CurrencyController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\DestinationController;
use App\Http\Controllers\Api\V1\Admin\DiscountController;
use App\Http\Controllers\Api\V1\Admin\ExchangeRateController;
use App\Http\Controllers\Api\V1\Admin\FareController;
use App\Http\Controllers\Api\V1\Admin\FareFamilyController;
use App\Http\Controllers\Api\V1\Admin\FlightController;
use App\Http\Controllers\Api\V1\Admin\InventoryController;
use App\Http\Controllers\Api\V1\Admin\MediaController;
use App\Http\Controllers\Api\V1\Admin\OpsController;
use App\Http\Controllers\Api\V1\Admin\PromoCodeController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\RouteController;
use App\Http\Controllers\Api\V1\Admin\ScheduleController;
use App\Http\Controllers\Api\V1\Admin\SeatMapTemplateController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\TaxRuleController;
use App\Http\Controllers\Api\V1\AirportAutocompleteController;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\ContextController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DisplaySettingsController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ManageBookingController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PricingController;
use App\Http\Controllers\Api\V1\PublicCmsController;
use App\Http\Controllers\Api\V1\PublicDestinationController;
use App\Http\Controllers\Api\V1\PublicExtrasController;
use App\Http\Controllers\Api\V1\PublicTimetableController;
use App\Http\Controllers\Api\V1\RoleAdminController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\StaffInviteController;
use App\Http\Controllers\Api\V1\UserAdminController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/health', HealthController::class)->name('health');

    // Public: invite acceptance (findByToken bypasses company scope —
    // the token IS the authorization).
    Route::post('/staff-invites/accept', [StaffInviteController::class, 'accept'])
        ->name('staff-invites.accept');

    // Public master data (booking search + marketing site)
    // Public display settings — non-sensitive formatting prefs for the guest
    // site (default-company scoped via ResolveCompanyContext).
    Route::get('/display-settings', DisplaySettingsController::class)
        ->name('display-settings.public');

    Route::get('/airports/autocomplete', AirportAutocompleteController::class)
        ->name('airports.autocomplete');
    Route::get('/destinations', [PublicDestinationController::class, 'index'])
        ->name('destinations.public.index');
    Route::get('/destinations/{slug}', [PublicDestinationController::class, 'show'])
        ->name('destinations.public.show');
    Route::get('/timetable', PublicTimetableController::class)
        ->name('timetable.public');
    Route::get('/extras', PublicExtrasController::class)
        ->name('extras.public');
    // Public CMS — live content only; service-side versioned cache.
    Route::middleware('feature:cms')->group(function (): void {
        Route::get('/cms/{type}', [PublicCmsController::class, 'index'])
            ->whereIn('type', ['banner', 'offer', 'faq'])->name('cms.public.index');
        Route::get('/cms/pages/{slug}', [PublicCmsController::class, 'show'])
            ->name('cms.public.show');
    });
    // Search — public, rate-limited (AI_CONTEXT §10).
    Route::get('/search', SearchController::class)
        ->middleware('throttle:'.config('skygo.throttle.public'))->name('search');

    // Pricing — public, rate-limited (AI_CONTEXT §10).
    Route::middleware('throttle:'.config('skygo.throttle.public'))->group(function (): void {
        Route::post('/pricing/quote', [PricingController::class, 'quote'])
            ->name('pricing.quote');
        Route::get('/pricing/calendar', [PricingController::class, 'calendar'])
            ->name('pricing.calendar');
        Route::get('/pricing/matrix', [PricingController::class, 'matrix'])
            ->name('pricing.matrix');
    });

    // Booking engine — guest checkout; pnr + access_token authorises reads
    // and mutations. Rate-limited per AI_CONTEXT §10.
    Route::middleware('throttle:'.config('skygo.throttle.public'))->prefix('bookings')->name('bookings.')->group(function (): void {
        Route::post('/', [BookingController::class, 'store'])->name('store');
        Route::get('/{pnr}', [BookingController::class, 'show'])->name('show');
        Route::put('/{pnr}/travellers', [BookingController::class, 'travellers'])->name('travellers');
        Route::post('/{pnr}/hold', [BookingController::class, 'hold'])->name('hold');
        Route::put('/{pnr}/seats', [BookingController::class, 'seats'])->name('seats');
        Route::get('/{pnr}/seat-map', [BookingController::class, 'seatMap'])->name('seat-map');
        Route::get('/{pnr}/extras', [BookingController::class, 'extras'])->name('extras');
        Route::put('/{pnr}/ancillaries', [BookingController::class, 'ancillaries'])->name('ancillaries');
        Route::post('/{pnr}/payment', [BookingController::class, 'payment'])->name('payment');
        Route::post('/{pnr}/restart', [BookingController::class, 'restart'])->name('restart');
        Route::post('/{pnr}/cancel', [BookingController::class, 'cancel'])->name('cancel');

        // Phase 9 — payment initiation + polling + documents (token-gated)
        Route::get('/{pnr}/payment-methods', [PaymentController::class, 'methods'])->name('payment-methods');
        Route::post('/{pnr}/payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::get('/{pnr}/documents', [PaymentController::class, 'documents'])->name('documents');
        Route::get('/{pnr}/documents/{kind}', [PaymentController::class, 'document'])->name('document');
    });

    // Manage booking — pnr+surname is the knowledge credential (uniform
    // 404s); lookup/OTP are hard-throttled against enumeration. Guest
    // throttle keys are domain|ip — shared across routes WITHOUT a prefix,
    // so each sensitive route gets a dedicated bucket (a spammed lookup
    // must not starve the OTP surface, and general traffic never counts).
    Route::prefix('manage')->name('manage.')->group(function (): void {
        Route::post('/lookup', [ManageBookingController::class, 'lookup'])
            ->middleware('throttle:10,1,manage-lookup')->name('lookup');
        Route::post('/otp', [ManageBookingController::class, 'sendOtp'])
            ->middleware('throttle:5,1,manage-otp')->name('otp');
        Route::post('/verify', [ManageBookingController::class, 'verifyOtp'])
            ->middleware('throttle:10,1,manage-verify')->name('verify');

        Route::middleware('throttle:'.config('skygo.throttle.public'))->group(function (): void {
            Route::put('/{pnr}/contacts', [ManageBookingController::class, 'contacts'])->name('contacts');
            Route::put('/{pnr}/assistance', [ManageBookingController::class, 'assistance'])->name('assistance');
            Route::put('/{pnr}/seats', [ManageBookingController::class, 'seats'])->name('seats');
            Route::post('/{pnr}/ancillaries', [ManageBookingController::class, 'ancillaries'])->name('ancillaries');
            Route::get('/{pnr}/disruption', [ManageBookingController::class, 'disruption'])->name('disruption');
            Route::post('/{pnr}/disruption/rebook', [ManageBookingController::class, 'disruptionRebook'])
                ->middleware('feature:disruption_selfservice')->name('disruption.rebook');
            Route::post('/{pnr}/disruption/refund', [ManageBookingController::class, 'disruptionRefund'])
                ->middleware('feature:disruption_selfservice')->name('disruption.refund');
            Route::middleware('feature:checkin')->group(function (): void {
                Route::get('/{pnr}/checkin', [ManageBookingController::class, 'checkin'])->name('checkin');
                Route::get('/{pnr}/checkin/grid', [ManageBookingController::class, 'checkinGrid'])->name('checkin.grid');
                Route::post('/{pnr}/checkin', [ManageBookingController::class, 'checkinSubmit'])->name('checkin.submit');
                Route::get('/{pnr}/checkin/pass', [ManageBookingController::class, 'checkinPass'])->name('checkin.pass');
            });
            Route::post('/{pnr}/ancillaries/{line}/void', [ManageBookingController::class, 'ancillaryVoid'])->name('ancillaries.void');
            Route::post('/{pnr}/ancillaries/{line}/refund', [ManageBookingController::class, 'ancillaryRefund'])->name('ancillaries.refund');
            Route::post('/{pnr}/change/quote', [ManageBookingController::class, 'changeQuote'])->name('change.quote');
            Route::post('/{pnr}/change', [ManageBookingController::class, 'change'])->name('change');
            Route::get('/{pnr}/refundability', [ManageBookingController::class, 'refundability'])->name('refundability');
            Route::post('/{pnr}/cancel', [ManageBookingController::class, 'cancel'])->name('cancel');
            Route::post('/{pnr}/refund', [ManageBookingController::class, 'refund'])->name('refund');
        });
    });

    // Provider webhooks — public, signature is the auth, 200-fast.
    Route::post('/webhooks/{provider}', [WebhookController::class, 'store'])
        ->middleware('throttle:120,1')->name('webhooks.store');

    // Customer payment polling + the fake-provider simulator (token-gated).
    Route::middleware('throttle:'.config('skygo.throttle.public'))->group(function (): void {
        Route::get('/payments/{reference}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('/payments/{reference}/simulate', [PaymentController::class, 'simulate'])->name('payments.simulate');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        // Private-channel auth for Echo clients (ops board, seat feeds) —
        // bearer tokens land here since the web-group auth route is session-only.
        Broadcast::routes();

        // Self
        Route::get('/me', [MeController::class, 'show'])->name('me');
        Route::get('/me/sessions', [MeController::class, 'sessions'])->name('me.sessions');
        Route::delete('/me/sessions/{token}', [MeController::class, 'revokeSession'])
            ->name('me.sessions.revoke');
        Route::get('/me/bookings', [MeController::class, 'bookings'])->name('me.bookings');
        Route::get('/me/login-history', [MeController::class, 'loginHistory'])
            ->name('me.login-history');

        // Customer account — profile, saved travellers, prefs, privacy.
        Route::patch('/me/profile', [CustomerController::class, 'updateProfile'])
            ->name('me.profile.update');
        Route::put('/me/notification-prefs', [CustomerController::class, 'updatePrefs'])
            ->name('me.prefs.update');
        Route::get('/me/travellers', [CustomerController::class, 'travellers'])
            ->name('me.travellers.index');
        Route::post('/me/travellers', [CustomerController::class, 'storeTraveller'])
            ->name('me.travellers.store');
        Route::patch('/me/travellers/{traveller}', [CustomerController::class, 'updateTraveller'])
            ->name('me.travellers.update');
        Route::delete('/me/travellers/{traveller}', [CustomerController::class, 'destroyTraveller'])
            ->name('me.travellers.destroy');
        Route::get('/me/privacy-requests', [CustomerController::class, 'privacyRequests'])
            ->name('me.privacy.index');
        Route::post('/me/privacy-requests', [CustomerController::class, 'storePrivacyRequest'])
            ->name('me.privacy.store');

        // Context switcher (top bar)
        Route::get('/context/options', [ContextController::class, 'options'])
            ->name('context.options');
        Route::post('/context/switch', [ContextController::class, 'switch'])
            ->name('context.switch');
        Route::get('/settings/display', DisplaySettingsController::class)
            ->name('settings.display');

        // Staff invites
        Route::middleware('permission:staff.invite')->group(function (): void {
            Route::get('/staff-invites', [StaffInviteController::class, 'index'])
                ->name('staff-invites.index');
            Route::post('/staff-invites', [StaffInviteController::class, 'store'])
                ->name('staff-invites.store');
        });
        Route::delete('/staff-invites/{invite}', [StaffInviteController::class, 'destroy'])
            ->middleware('permission:staff.revoke')->name('staff-invites.destroy');
        Route::post('/staff-invites/{invite}/resend', [StaffInviteController::class, 'resend'])
            ->middleware('permission:staff.invite')->name('staff-invites.resend');

        // Users & roles
        Route::get('/users', [UserAdminController::class, 'index'])
            ->middleware('permission:users.view')->name('users.index');
        Route::patch('/users/{user}', [UserAdminController::class, 'update'])
            ->middleware('permission:users.update')->name('users.update');
        Route::put('/users/{user}/roles', [UserAdminController::class, 'syncRoles'])
            ->middleware('permission:roles.manage')->name('users.roles.sync');
        Route::get('/users/roles', [UserAdminController::class, 'rolesIndex'])
            ->middleware('permission:roles.view')->name('users.roles.index');

        // Privacy requests — erasure queue processed by staff.
        Route::get('/privacy-requests', [AdminPrivacyRequestController::class, 'index'])
            ->middleware('permission:users.view')->name('privacy-requests.index');
        Route::patch('/privacy-requests/{privacyRequest}', [AdminPrivacyRequestController::class, 'update'])
            ->middleware('permission:users.update')->name('privacy-requests.update');

        Route::get('/roles', [RoleAdminController::class, 'index'])
            ->middleware('permission:roles.view')->name('roles.index');
        Route::get('/roles/permissions', [RoleAdminController::class, 'permissions'])
            ->middleware('permission:roles.view')->name('roles.permissions');
        Route::put('/roles/{role}/permissions', [RoleAdminController::class, 'updatePermissions'])
            ->middleware('permission:roles.manage')->name('roles.permissions.update');

        // Tenancy
        Route::get('/companies', [CompanyController::class, 'index'])
            ->middleware('permission:companies.view')->name('companies.index');
        Route::post('/companies', [CompanyController::class, 'store'])
            ->middleware('permission:companies.manage')->name('companies.store');
        Route::get('/companies/{company}', [CompanyController::class, 'show'])
            ->middleware('permission:companies.view')->name('companies.show');
        Route::patch('/companies/{company}', [CompanyController::class, 'update'])
            ->middleware('permission:companies.manage')->name('companies.update');
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])
            ->middleware('permission:companies.manage')->name('companies.destroy');

        Route::get('/branches', [BranchController::class, 'index'])
            ->middleware('permission:branches.view')->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])
            ->middleware('permission:branches.manage')->name('branches.store');
        Route::patch('/branches/{branch}', [BranchController::class, 'update'])
            ->middleware('permission:branches.manage')->name('branches.update');
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])
            ->middleware('permission:branches.manage')->name('branches.destroy');

        // Audit & approvals
        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:audit.view')->name('audit-logs.index');

        Route::get('/approvals', [ApprovalController::class, 'index'])
            ->middleware('permission:approvals.view')->name('approvals.index');
        Route::post('/approvals', [ApprovalController::class, 'store'])
            ->middleware('permission:approvals.request')->name('approvals.store');
        Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve'])
            ->middleware('permission:approvals.act')->name('approvals.approve');
        Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject'])
            ->middleware('permission:approvals.act')->name('approvals.reject');
        Route::post('/approvals/{approval}/cancel', [ApprovalController::class, 'cancel'])
            ->middleware('permission:approvals.request')->name('approvals.cancel');

        // Booking engine — staff search/detail/create-on-behalf/cancel
        Route::get('/admin/bookings', [AdminBookingController::class, 'index'])
            ->middleware('permission:bookings.view')->name('admin.bookings.index');
        Route::get('/admin/bookings/{id}', [AdminBookingController::class, 'show'])
            ->middleware('permission:bookings.view')->name('admin.bookings.show');
        Route::post('/admin/bookings', [AdminBookingController::class, 'store'])
            ->middleware('permission:bookings.create')->name('admin.bookings.store');
        Route::post('/admin/bookings/{id}/cancel', [AdminBookingController::class, 'cancel'])
            ->middleware('permission:bookings.cancel')->name('admin.bookings.cancel');
        Route::get('/admin/bookings/{id}/timeline', [AdminBookingController::class, 'timeline'])
            ->middleware('permission:bookings.view')->name('admin.bookings.timeline');
        Route::post('/admin/bookings/{id}/notes', [AdminBookingController::class, 'note'])
            ->middleware('permission:bookings.update')->name('admin.bookings.notes');
        Route::put('/admin/bookings/{id}/passengers/{passenger}', [AdminBookingController::class, 'renamePassenger'])
            ->middleware('permission:bookings.update')->name('admin.bookings.passengers.update');
        Route::post('/admin/bookings/{id}/void', [AdminBookingController::class, 'void'])
            ->middleware('permission:tickets.void|payments.refund')->name('admin.bookings.void');
        Route::post('/admin/bookings/{id}/refund', [AdminBookingController::class, 'refund'])
            ->middleware('permission:refunds.process|payments.refund')->name('admin.bookings.refund');
        Route::post('/admin/bookings/{id}/resend', [AdminBookingController::class, 'resend'])
            ->middleware('permission:bookings.update')->name('admin.bookings.resend');
        Route::post('/admin/bookings/{id}/ancillaries/{line}/void', [AdminBookingController::class, 'ancillaryVoid'])
            ->middleware('permission:tickets.void|payments.refund')->name('admin.bookings.ancillaries.void');
        Route::post('/admin/bookings/{id}/ancillaries/{line}/refund', [AdminBookingController::class, 'ancillaryRefund'])
            ->middleware('permission:refunds.process|payments.refund')->name('admin.bookings.ancillaries.refund');

        // Payments — staff console, offline capture (maker-checker), refunds
        Route::get('/admin/payments', [AdminPaymentController::class, 'index'])
            ->middleware('permission:payments.view')->name('admin.payments.index');
        Route::get('/admin/payments/{payment}', [AdminPaymentController::class, 'show'])
            ->middleware('permission:payments.view')->name('admin.payments.show');
        Route::post('/admin/bookings/{booking}/payments/offline', [AdminPaymentController::class, 'captureOffline'])
            ->middleware('permission:payments.capture')->name('admin.payments.offline');
        Route::post('/admin/payments/{payment}/refund', [AdminPaymentController::class, 'refund'])
            ->middleware('permission:payments.refund')->name('admin.payments.refund');

        // Finance — ledger, daily reconciliation, fraud queue
        Route::get('/admin/ledger/accounts', [AdminLedgerController::class, 'accounts'])
            ->middleware('permission:ledger.view')->name('admin.ledger.accounts');
        Route::get('/admin/ledger/journals', [AdminLedgerController::class, 'journals'])
            ->middleware('permission:ledger.view')->name('admin.ledger.journals');
        Route::get('/admin/reconciliation', [AdminReconciliationController::class, 'index'])
            ->middleware('permission:reconciliation.manage')->name('admin.recon.index');
        Route::post('/admin/reconciliation/run', [AdminReconciliationController::class, 'run'])
            ->middleware('permission:reconciliation.manage')->name('admin.recon.run');
        Route::get('/admin/fraud', [AdminFraudController::class, 'index'])
            ->middleware('permission:payments.view')->name('admin.fraud.index');
        Route::post('/admin/fraud/{fraudReview}/resolve', [AdminFraudController::class, 'resolve'])
            ->middleware('permission:payments.capture')->name('admin.fraud.resolve');

        // Notifications — template admin
        Route::get('/admin/notification-templates', [AdminNotificationTemplateController::class, 'index'])
            ->middleware('permission:notifications.manage')->name('admin.notification-templates.index');
        Route::post('/admin/notification-templates', [AdminNotificationTemplateController::class, 'store'])
            ->middleware('permission:notifications.manage')->name('admin.notification-templates.store');
        Route::patch('/admin/notification-templates/{notificationTemplate}', [AdminNotificationTemplateController::class, 'update'])
            ->middleware('permission:notifications.manage')->name('admin.notification-templates.update');

        // Master data (global reference tables)
        Route::apiResource('admin/countries', CountryController::class)
            ->middleware('permission:countries.manage');
        Route::apiResource('admin/currencies', CurrencyController::class)
            ->middleware('permission:currencies.manage');
        Route::apiResource('admin/exchange-rates', ExchangeRateController::class)
            ->middleware('permission:exchange_rates.manage');
        Route::apiResource('admin/cities', CityController::class)
            ->middleware('permission:cities.manage');
        Route::apiResource('admin/airports', AirportController::class)
            ->middleware('permission:airports.manage');
        Route::apiResource('admin/airlines', AirlineController::class)
            ->middleware('permission:airlines.manage');
        Route::apiResource('admin/destinations', DestinationController::class)
            ->middleware('permission:destinations.manage');

        // Fleet & seat maps
        Route::apiResource('admin/aircraft-types', AircraftTypeController::class)
            ->middlewareFor(['index', 'show'], 'permission:fleet.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:fleet.manage');
        Route::apiResource('admin/aircraft', AircraftController::class)
            ->middlewareFor(['index', 'show'], 'permission:fleet.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:fleet.manage');
        Route::apiResource('admin/seat-map-templates', SeatMapTemplateController::class)
            ->middleware('permission:seatmaps.manage');
        Route::put('/admin/seat-map-templates/{seat_map_template}/seats',
            [SeatMapTemplateController::class, 'updateSeats'])
            ->middleware('permission:seatmaps.manage')->name('admin.seat-map-templates.seats.update');
        Route::post('/admin/seat-map-templates/{seat_map_template}/clone',
            [SeatMapTemplateController::class, 'clone'])
            ->middleware('permission:seatmaps.manage')->name('admin.seat-map-templates.clone');
        Route::post('/admin/seat-map-templates/{seat_map_template}/activate',
            [SeatMapTemplateController::class, 'activate'])
            ->middleware('permission:seatmaps.manage')->name('admin.seat-map-templates.activate');

        // Network: routes, schedules, flights
        Route::apiResource('admin/routes', RouteController::class)
            ->middlewareFor(['index', 'show'], 'permission:routes.view')
            ->middlewareFor(['store', 'update', 'destroy'], 'permission:routes.manage');
        Route::apiResource('admin/schedules', ScheduleController::class)
            ->middleware('permission:schedules.manage');
        Route::post('/admin/schedules/{schedule}/generate', [ScheduleController::class, 'generate'])
            ->middleware('permission:schedules.manage')->name('admin.schedules.generate');
        Route::post('/admin/schedules/{schedule}/preview-regenerate', [ScheduleController::class, 'previewRegenerate'])
            ->middleware('permission:schedules.manage')->name('admin.schedules.preview-regenerate');
        Route::post('/admin/schedules/{schedule}/regenerate', [ScheduleController::class, 'regenerate'])
            ->middleware('permission:schedules.manage')->name('admin.schedules.regenerate');
        Route::post('/admin/flights/generate', [FlightController::class, 'generateAll'])
            ->middleware('permission:flights.manage')->name('admin.flights.generate');
        Route::apiResource('admin/flights', FlightController::class)
            ->except('destroy')
            ->middleware('permission:flights.view');
        Route::post('/admin/flights/{flight}/status', [FlightController::class, 'updateStatus'])
            ->middleware('permission:flights.manage')->name('admin.flights.status');
        Route::post('/admin/flights/{flight}/publish', [FlightController::class, 'publish'])
            ->middleware('permission:flights.manage')->name('admin.flights.publish');
        Route::get('/admin/flights/{flight}/conflicts', [FlightController::class, 'conflicts'])
            ->middleware('permission:flights.view')->name('admin.flights.conflicts');
        Route::get('/admin/flights/{flight}/seats', [FlightController::class, 'seats'])
            ->middleware('permission:flights.view')->name('admin.flights.seats');

        // Operations — live board, disruption console, alerts
        Route::get('/admin/ops/board', [OpsController::class, 'board'])
            ->middleware('permission:opsboard.view')->name('admin.ops.board');
        Route::post('/admin/flights/{flight}/ops-status', [OpsController::class, 'setStatus'])
            ->middleware('permission:flights.manage')->name('admin.flights.ops-status');
        Route::get('/admin/disruptions', [OpsController::class, 'disruptions'])
            ->middleware('permission:opsboard.view')->name('admin.disruptions.index');
        Route::get('/admin/disruptions/{disruption}', [OpsController::class, 'disruption'])
            ->middleware('permission:opsboard.view')->name('admin.disruptions.show');
        Route::post('/admin/disruptions/{disruption}/notify', [OpsController::class, 'notify'])
            ->middleware('permission:disruptions.manage')->name('admin.disruptions.notify');
        Route::get('/admin/disruptions/{disruption}/bookings/{row}/options', [OpsController::class, 'options'])
            ->middleware('permission:opsboard.view')->name('admin.disruptions.options');
        Route::post('/admin/disruptions/{disruption}/bookings/{row}/rebook', [OpsController::class, 'rebook'])
            ->middleware('permission:disruptions.manage')->name('admin.disruptions.rebook');
        Route::post('/admin/disruptions/{disruption}/bookings/{row}/refund', [OpsController::class, 'refund'])
            ->middleware('permission:payments.refund')->name('admin.disruptions.refund');
        Route::get('/admin/alerts', [OpsController::class, 'alerts'])
            ->middleware('permission:opsboard.view')->name('admin.alerts.index');
        Route::post('/admin/alerts/{alert}/ack', [OpsController::class, 'ack'])
            ->middleware('permission:disruptions.manage')->name('admin.alerts.ack');

        // DCS — check-in desk, gate scanning, manifests
        Route::get('/admin/flights/{flight}/checkin', [CheckinController::class, 'desk'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.desk');
        Route::get('/admin/flights/{flight}/checkin/grid', [CheckinController::class, 'grid'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.grid');
        Route::post('/admin/flights/{flight}/checkin/open', [CheckinController::class, 'open'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.open');
        Route::post('/admin/flights/{flight}/checkin', [CheckinController::class, 'checkIn'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.pax');
        Route::post('/admin/checkins/{checkin}/seat', [CheckinController::class, 'assignSeat'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.seat');
        Route::post('/admin/checkins/{checkin}/checklist', [CheckinController::class, 'checklist'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.checklist');
        Route::post('/admin/checkins/{checkin}/issue-pass', [CheckinController::class, 'issuePass'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.issue-pass');
        Route::post('/admin/checkins/{checkin}/offload', [CheckinController::class, 'offload'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.offload');
        Route::post('/admin/checkins/{checkin}/no-show', [CheckinController::class, 'noShow'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.no-show');
        Route::get('/admin/checkins/{checkin}/pass', [CheckinController::class, 'pass'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.pass');
        Route::post('/admin/checkin-sessions/{session}/complete', [CheckinController::class, 'complete'])
            ->middleware('permission:checkin.desk')->name('admin.checkin.complete');
        Route::post('/admin/flights/{flight}/scan', [CheckinController::class, 'scan'])
            ->middleware('permission:checkin.gate')->name('admin.checkin.scan');
        Route::post('/admin/flights/{flight}/scan-batch', [CheckinController::class, 'scanBatch'])
            ->middleware('permission:checkin.gate')->name('admin.checkin.scan-batch');
        Route::get('/admin/flights/{flight}/manifest', [CheckinController::class, 'manifest'])
            ->middleware('permission:manifests.view')->name('admin.checkin.manifest');

        // Phase 14 — dashboard KPIs, reporting, CMS, settings
        Route::get('/admin/dashboard', DashboardController::class)
            ->middleware('permission:dashboard.view')->name('admin.dashboard');
        Route::get('/admin/reports', [ReportController::class, 'index'])
            ->middleware('permission:reports.view')->name('admin.reports.index');
        Route::get('/admin/reports/{kind}', [ReportController::class, 'show'])
            ->middleware('permission:reports.view')
            ->whereIn('kind', ReportService::KINDS)
            ->name('admin.reports.show');
        Route::apiResource('admin/cms-contents', CmsController::class)
            ->middleware('permission:cms.manage')->names('admin.cms');
        Route::post('/admin/cms-contents/{cmsContent}/publish', [CmsController::class, 'publish'])
            ->middleware('permission:cms.manage')->name('admin.cms.publish');
        Route::post('/admin/cms-contents/{cmsContent}/unpublish', [CmsController::class, 'unpublish'])
            ->middleware('permission:cms.manage')->name('admin.cms.unpublish');
        Route::post('/admin/cms-contents/{cmsContent}/revert/{revision}', [CmsController::class, 'revert'])
            ->middleware('permission:cms.manage')->name('admin.cms.revert');
        Route::get('/admin/settings', [SettingsController::class, 'index'])
            ->middleware('permission:settings.view')->name('admin.settings.index');
        Route::put('/admin/settings', [SettingsController::class, 'update'])
            ->middleware('permission:settings.manage')->name('admin.settings.update');

        // Inventory & holds
        Route::apiResource('admin/booking-classes', BookingClassController::class)
            ->middleware('permission:inventory.manage');
        Route::get('/admin/flights/{flight}/inventory', [InventoryController::class, 'inventory'])
            ->middleware('permission:inventory.view')->name('admin.flights.inventory');
        Route::get('/admin/flights/{flight}/availability', [InventoryController::class, 'availability'])
            ->middleware('permission:inventory.view')->name('admin.flights.availability');
        Route::post('/admin/flights/{flight}/holds', [InventoryController::class, 'storeHold'])
            ->middleware('permission:inventory.manage')->name('admin.flights.holds.store');
        Route::get('/admin/flights/{flight}/holds', [InventoryController::class, 'holds'])
            ->middleware('permission:inventory.view')->name('admin.flights.holds');
        Route::post('/admin/holds/{hold}/confirm', [InventoryController::class, 'confirmHold'])
            ->middleware('permission:inventory.manage')->name('admin.holds.confirm');
        Route::post('/admin/holds/{hold}/release', [InventoryController::class, 'releaseHold'])
            ->middleware('permission:inventory.manage')->name('admin.holds.release');
        Route::post('/admin/holds/{hold}/payment-received', [InventoryController::class, 'paymentReceived'])
            ->middleware('permission:inventory.manage')->name('admin.holds.payment-received');
        Route::patch('/admin/flight-inventory/{flightInventory}/adjust', [InventoryController::class, 'adjust'])
            ->middleware('permission:inventory.manage')->name('admin.inventory.adjust');
        Route::get('/admin/flight-inventory/{flightInventory}/adjustments', [InventoryController::class, 'adjustments'])
            ->middleware('permission:inventory.view')->name('admin.inventory.adjustments');
        Route::post('/admin/flight-seats/{flightSeat}/toggle-block', [InventoryController::class, 'toggleSeatBlock'])
            ->middleware('permission:inventory.manage')->name('admin.flight-seats.toggle-block');

        // Pricing — reads view-gated; writes stage ApprovalRequests (202).
        Route::get('/admin/ancillaries/revenue', [AncillaryController::class, 'revenue'])
            ->middleware('permission:ancillaries.view')->name('admin.ancillaries.revenue');
        foreach ([
            ['fare-families', FareFamilyController::class, 'fareFamily', 'fares.view', 'fares.manage'],
            ['fares', FareController::class, 'fare', 'fares.view', 'fares.manage'],
            ['tax-rules', TaxRuleController::class, 'taxRule', 'fares.view', 'taxes.manage'],
            ['discounts', DiscountController::class, 'discount', 'fares.view', 'promos.manage'],
            ['promo-codes', PromoCodeController::class, 'promoCode', 'fares.view', 'promos.manage'],
            ['ancillaries', AncillaryController::class, 'ancillary', 'ancillaries.view', 'ancillaries.manage'],
        ] as [$path, $ctrl, $param, $viewPerm, $managePerm]) {
            Route::apiResource("admin/{$path}", $ctrl)
                ->only(['index', 'show'])
                ->middleware("permission:{$viewPerm}");
            Route::apiResource("admin/{$path}", $ctrl)
                ->only(['store', 'update', 'destroy'])
                ->middleware("permission:{$managePerm}");
        }
        Route::post('/admin/fares/bulk', [FareController::class, 'bulk'])
            ->middleware('permission:fares.manage')->name('admin.fares.bulk');
        Route::post('/admin/inventory/expire-holds', [InventoryController::class, 'expireNow'])
            ->middleware('permission:inventory.manage')->name('admin.inventory.expire');
        Route::get('/admin/payment-exceptions', [InventoryController::class, 'exceptions'])
            ->middleware('permission:inventory.view')->name('admin.payment-exceptions');
        Route::post('/admin/payment-exceptions/{paymentException}/resolve', [InventoryController::class, 'resolveException'])
            ->middleware('permission:inventory.manage')->name('admin.payment-exceptions.resolve');

        // Media library
        Route::post('/admin/media', [MediaController::class, 'store'])
            ->middleware('permission:media.upload')->name('admin.media.store');
        Route::get('/admin/media/{mediaFile}', [MediaController::class, 'show'])
            ->middleware('permission:media.upload')->name('admin.media.show');
        Route::delete('/admin/media/{mediaFile}', [MediaController::class, 'destroy'])
            ->middleware('permission:media.upload')->name('admin.media.destroy');
    });
});
