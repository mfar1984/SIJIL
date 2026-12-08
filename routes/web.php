<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\EventManagementController;
use App\Http\Controllers\ParticipantsController;
use App\Http\Controllers\AttendanceController;
use App\Http\Middleware\CheckPermission as PermissionMiddleware;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Http\Controllers\FcmController;

Route::get('/', function () {
    return view('auth.login');
});

// Legal Pages (Public)
Route::get('/disclaimer', function () {
    return view('legal.disclaimer');
})->name('legal.disclaimer');

Route::get('/privacy-policy', function () {
    return view('legal.privacy');
})->name('legal.privacy');

Route::get('/terms-and-conditions', function () {
    return view('legal.terms');
})->name('legal.terms');

// Test route for debugging permissions
Route::get('/test-permission', function () {
    $user = auth()->user();
    return response()->json([
        'user' => $user ? $user->name : 'Not authenticated',
        'has_view_roles' => $user ? $user->hasPermissionTo('view_roles') : false,
        'has_role_administrator' => $user ? $user->hasRole('Administrator') : false,
        'permissions_count' => $user ? $user->getAllPermissions()->count() : 0,
        'all_permissions' => $user ? $user->getAllPermissions()->pluck('name')->toArray() : [],
    ]);
})->middleware(['auth', 'verified'])->name('test.permission');

// Test route for role management (guarded)
Route::get('/test-role-management', function () {
    return view('settings.role-index', [
        'roles' => \App\Models\Role::with('permissions')->paginate(10)
    ]);
})->middleware(['auth', 'verified', PermissionMiddleware::class.':view_roles'])->name('test.role.management');

Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':dashboard.read'])
    ->name('dashboard');

// FCM token register/unregister
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/fcm/register', [FcmController::class, 'register'])->name('fcm.register');
    Route::post('/fcm/unregister', [FcmController::class, 'unregister'])->name('fcm.unregister');
});

// Notification Routes
Route::middleware(['auth', 'verified'])->prefix('notifications')->name('notifications.')->group(function () {
    // The page a person lands on from "View all notifications", which previously
    // had nowhere to go and pointed at the helpdesk instead.
    Route::get('/', [App\Http\Controllers\NotificationController::class, 'page'])->name('index');

    // The JSON the bell polls. Separated from the page so neither has to guess
    // which one the caller wanted from its Accept header.
    Route::get('/feed', [App\Http\Controllers\NotificationController::class, 'feed'])->name('feed');

    Route::post('/mark-all-read', [App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('mark-all-read');
    Route::post('/{id}/mark-read', [App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('mark-read');
    Route::delete('/{id}', [App\Http\Controllers\NotificationController::class, 'destroy'])->name('destroy');
});

// Role Management Routes with permission middleware
Route::get('/role-management', [App\Http\Controllers\RoleManagementController::class, 'index'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':roles.read'])
    ->name('role.management');

Route::get('/role-management/create', [App\Http\Controllers\RoleManagementController::class, 'create'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':roles.create'])
    ->name('role.create');

Route::post('/role-management', [App\Http\Controllers\RoleManagementController::class, 'store'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':roles.create'])
    ->name('role.store');

Route::get('/role-management/{role}/edit', [App\Http\Controllers\RoleManagementController::class, 'edit'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':roles.update'])
    ->name('role.edit');

Route::put('/role-management/{role}', [App\Http\Controllers\RoleManagementController::class, 'update'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':roles.update'])
    ->name('role.update');

Route::get('/role-management/{role}', [App\Http\Controllers\RoleManagementController::class, 'show'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':roles.read'])
    ->name('role.show');

Route::delete('/role-management/{role}', [App\Http\Controllers\RoleManagementController::class, 'destroy'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':roles.delete'])
    ->name('role.destroy');

// Role Check Route
Route::get('/role-check', [App\Http\Controllers\RoleCheckController::class, 'index'])->middleware(['auth', 'verified'])->name('role.check');

// User Management Routes
Route::get('/user-management', [App\Http\Controllers\UserManagementController::class, 'index'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.read'])
    ->name('user.management');

Route::get('/user-management/create', [App\Http\Controllers\UserManagementController::class, 'create'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.create'])
    ->name('user.create');

Route::post('/user-management', [App\Http\Controllers\UserManagementController::class, 'store'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.create'])
    ->name('user.store');

Route::get('/user-management/{user}/edit', [App\Http\Controllers\UserManagementController::class, 'edit'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.update'])
    ->name('user.edit');

Route::put('/user-management/{user}', [App\Http\Controllers\UserManagementController::class, 'update'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.update'])
    ->name('user.update');

// Personal Organizer guide (account details + the Organizer manual), and the
// Sub Admin certificate pool transfer. Access to the account is checked in the
// controller (App\Support\AccountScope).
Route::get('/user-management/{user}/guide', [App\Http\Controllers\UserManagementController::class, 'guide'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.read'])
    ->name('user.guide');

Route::post('/user-management/{user}/guide', [App\Http\Controllers\UserManagementController::class, 'guideReset'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.update'])
    ->name('user.guide.reset');

Route::post('/user-management/{user}/quota-transfer', [App\Http\Controllers\UserManagementController::class, 'transfer'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.update'])
    ->name('user.quota.transfer');

Route::get('/user-management/{user}', [App\Http\Controllers\UserManagementController::class, 'show'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.read'])
    ->name('user.show');

Route::delete('/user-management/{user}', [App\Http\Controllers\UserManagementController::class, 'destroy'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.delete'])
    ->name('user.destroy');

Route::patch('/user-management/{user}/status/{status}', [App\Http\Controllers\UserManagementController::class, 'toggleStatus'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':users.update'])
    ->name('user.status');

// Event Management Routes
Route::get('/event-management', [App\Http\Controllers\EventManagementController::class, 'index'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.read'])
    ->name('event.management');

Route::get('/event-management/create', [App\Http\Controllers\EventManagementController::class, 'create'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.create'])
    ->name('event.create');

Route::post('/event-management', [App\Http\Controllers\EventManagementController::class, 'store'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.create'])
    ->name('event.store');

Route::get('/event-management/{event}/edit', [App\Http\Controllers\EventManagementController::class, 'edit'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.update'])
    ->name('event.edit');

Route::put('/event-management/{event}', [App\Http\Controllers\EventManagementController::class, 'update'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.update'])
    ->name('event.update');

Route::get('/event-management/{event}', [App\Http\Controllers\EventManagementController::class, 'show'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.read'])
    ->name('event.show');

Route::delete('/event-management/{event}', [App\Http\Controllers\EventManagementController::class, 'destroy'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.delete'])
    ->name('event.destroy');

// QR Code and Registration Routes
Route::get('/event-management/{event}/qrcode', [App\Http\Controllers\EventManagementController::class, 'generateQrCode'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.read'])
    ->name('event.qrcode');

// Download QR code image only (PNG)
Route::get('/event-management/{event}/qrcode-image', [App\Http\Controllers\EventManagementController::class, 'downloadQrCodeImage'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':events.read'])
    ->name('event.qrcode-image');

// Public route for registration (no auth required)
Route::get('/event/register/{token}', [App\Http\Controllers\EventManagementController::class, 'register'])
    ->name('event.register');

Route::post('/event/register/{token}', [App\Http\Controllers\EventManagementController::class, 'registerSubmit'])
    ->name('event.register.submit');

// Public registration thank you page
Route::get('/event/register/{token}/thankyou', [App\Http\Controllers\EventManagementController::class, 'registerThankYou'])
    ->name('event.register.thankyou');

// TinyMCE image upload (auth required to prevent abuse)
Route::post('/upload/tinymce-image', [App\Http\Controllers\UploadController::class, 'tinymceImage'])
    ->middleware(['auth', 'verified'])
    ->name('upload.tinymce.image');

// Participants
Route::get('/participants', [App\Http\Controllers\ParticipantsController::class, 'index'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.read'])
    ->name('participants');

Route::get('/participants/export', [App\Http\Controllers\ParticipantsController::class, 'export'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.read'])
    ->name('participants.export');
    
Route::get('/participants/create', [App\Http\Controllers\ParticipantsController::class, 'create'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.create'])
    ->name('participants.create');

Route::post('/participants', [App\Http\Controllers\ParticipantsController::class, 'store'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.create'])
    ->name('participants.store');

Route::get('/participants/{participant}/edit', [App\Http\Controllers\ParticipantsController::class, 'edit'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.update'])
    ->name('participants.edit');

Route::put('/participants/{participant}', [App\Http\Controllers\ParticipantsController::class, 'update'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.update'])
    ->name('participants.update');

Route::get('/participants/{participant}', [App\Http\Controllers\ParticipantsController::class, 'show'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.read'])
    ->name('participants.show');

Route::delete('/participants/{participant}', [App\Http\Controllers\ParticipantsController::class, 'destroy'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':participants.delete'])
    ->name('participants.destroy');

// Attendance Management
Route::get('/attendance', [AttendanceController::class, 'index'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance_management.read'])
    ->name('attendance.index');
Route::get('/attendance/create', [AttendanceController::class, 'create'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.create'])
    ->name('attendance.create');
Route::post('/attendance', [AttendanceController::class, 'store'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.create'])
    ->name('attendance.store');

// Move archive route here before the dynamic {attendance} route
Route::get('/attendance/archive', [AttendanceController::class, 'archive'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':archives.read'])
    ->name('attendance.archive');

Route::post('/attendance/{attendance}/archive', [AttendanceController::class, 'archiveAction'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.update'])
    ->name('attendance.archive-action');

Route::post('/attendance/{attendance}/unarchive', [AttendanceController::class, 'unarchiveAction'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.update'])
    ->name('attendance.unarchive-action');

Route::get('/attendance/{attendance}', [AttendanceController::class, 'show'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.read'])
    ->name('attendance.show');
Route::get('/attendance/{attendance}/edit', [AttendanceController::class, 'edit'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.update'])
    ->name('attendance.edit');
Route::put('/attendance/{attendance}', [AttendanceController::class, 'update'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.update'])
    ->name('attendance.update');
Route::delete('/attendance/{attendance}', [AttendanceController::class, 'destroy'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.delete'])
    ->name('attendance.destroy');
// Dedicated delete route for archive page with archives.delete
Route::delete('/attendance/archive/{attendance}', [AttendanceController::class, 'destroy'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':archives.delete'])
    ->name('attendance.archive.destroy');
Route::get('/attendance/{attendance}/qrcode', [AttendanceController::class, 'qrcode'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.read'])
    ->name('attendance.qrcode');
Route::get('/attendance/{attendance}/search-participant', [AttendanceController::class, 'searchParticipant'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.read']);
Route::post('/attendance/{attendance}/checkin-manual', [AttendanceController::class, 'checkinManual'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.update']);

Route::get('/attendance-list', [AttendanceController::class, 'list'])
    ->middleware(['auth', 'verified', PermissionMiddleware::class.':attendance.read'])
    ->name('attendance.list');

/*
| API endpoints for the dynamic attendance list.
|
| These had no middleware at all. /api/attendance-participants answered any
| session id with participant names, check-in and check-out times, and its search
| matched on IC, so it could be used to confirm whether a given person attended a
| given session. /api/attendance-sessions listed session windows for any event id.
| Both are called only from the attendance list page, which itself requires
| attendance.read, so that is what they ask for now.
*/
Route::get('/api/attendance-sessions', [AttendanceController::class, 'apiSessions'])
    ->middleware(['auth', 'verified', 'throttle:api', PermissionMiddleware::class.':attendance.read'])
    ->name('api.attendance.sessions');
Route::get('/api/attendance-participants', [AttendanceController::class, 'apiParticipants'])
    ->middleware(['auth', 'verified', 'throttle:api', PermissionMiddleware::class.':attendance.read'])
    ->name('api.attendance.participants');

// Profile routes
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/image', [ProfileController::class, 'destroyImage'])->name('profile.image.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    
    // Template Designer Routes
    Route::get('/template-designer', [App\Http\Controllers\TemplateDesignerController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':templates.read')
        ->name('template.designer');
    Route::get('/template-designer/create', [App\Http\Controllers\TemplateDesignerController::class, 'create'])
        ->middleware(PermissionMiddleware::class.':templates.create')
        ->name('template.create');
    Route::post('/template-designer', [App\Http\Controllers\TemplateDesignerController::class, 'store'])
        ->middleware(PermissionMiddleware::class.':templates.create')
        ->name('template.store');
    Route::get('/template-designer/{id}/edit', [App\Http\Controllers\TemplateDesignerController::class, 'edit'])
        ->middleware(PermissionMiddleware::class.':templates.update')
        ->name('template.edit');
    Route::put('/template-designer/{id}', [App\Http\Controllers\TemplateDesignerController::class, 'update'])
        ->middleware(PermissionMiddleware::class.':templates.update')
        ->name('template.update');
    Route::delete('/template-designer/{id}', [App\Http\Controllers\TemplateDesignerController::class, 'destroy'])
        ->middleware(PermissionMiddleware::class.':templates.delete')
        ->name('template.destroy');
    Route::get('/template-designer/designer/{id?}', [App\Http\Controllers\TemplateDesignerController::class, 'designer'])
        ->middleware(PermissionMiddleware::class.':templates.update')
        ->name('template.designer.create');
    Route::post('/template-designer/{id}/duplicate', [App\Http\Controllers\TemplateDesignerController::class, 'duplicate'])
        ->middleware(PermissionMiddleware::class.':templates.create')
        ->name('template.duplicate');
    Route::post('/template-designer/upload-background', [App\Http\Controllers\TemplateDesignerController::class, 'uploadBackground'])
        ->middleware(PermissionMiddleware::class.':templates.update')
        ->name('template.upload-background');
    Route::get('/template-designer/{id}/show', [App\Http\Controllers\TemplateDesignerController::class, 'show'])
        ->middleware(PermissionMiddleware::class.':templates.read')
        ->name('template.show');
    Route::get('/template-designer/{id}/preview-pdf', [App\Http\Controllers\TemplateDesignerController::class, 'generatePreview'])
        ->middleware(PermissionMiddleware::class.':templates.read')
        ->name('template.preview.pdf');
});

// Certificate Routes
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/certificates', [App\Http\Controllers\CertificateController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':certificates.read')
        ->name('certificates.index');
    Route::get('/certificates/create', [App\Http\Controllers\CertificateController::class, 'create'])
        ->middleware(PermissionMiddleware::class.':certificates.create')
        ->name('certificates.create');
    Route::post('/certificates', [App\Http\Controllers\CertificateController::class, 'store'])
        ->middleware(PermissionMiddleware::class.':certificates.create')
        ->name('certificates.store');
    Route::post('/certificates/preview', [App\Http\Controllers\CertificateController::class, 'preview'])
        ->middleware(PermissionMiddleware::class.':certificates.create')
        ->name('certificates.preview');
    Route::get('/api/certificates/participants', [App\Http\Controllers\CertificateController::class, 'getParticipants'])
        ->middleware(['throttle:api', PermissionMiddleware::class.':certificates.create'])
        ->name('api.certificates.participants');
    Route::delete('/certificates/pending/{pending}', [App\Http\Controllers\CertificateController::class, 'cancelPending'])
        ->middleware(PermissionMiddleware::class.':certificates.delete')
        ->name('certificates.pending.cancel');
    Route::delete('/certificates/{certificate}', [App\Http\Controllers\CertificateController::class, 'destroy'])
        ->middleware(PermissionMiddleware::class.':certificates.delete')
        ->name('certificates.destroy');
});

/*
| Public certificate verification.
|
| Open by design: a holder shares the link and the recipient confirms the award
| without needing an account, the same way a diploma number is checked. It answers
| with a page either way rather than a 404, so a mistyped number reads as "cannot
| verify" instead of a broken link.
|
| Rate limited because the only thing an attacker could do here is walk the number
| space looking for hits. Numbers carry a random suffix, so that is already slow, and
| the page never returns contact details or the PDF.
*/
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/verify', [App\Http\Controllers\CertificateVerifyController::class, 'form'])
        ->name('certificate.verify.form');

    Route::post('/verify', [App\Http\Controllers\CertificateVerifyController::class, 'lookup'])
        ->name('certificate.verify.lookup');

    Route::get('/verify/{number}', [App\Http\Controllers\CertificateVerifyController::class, 'show'])
        ->name('certificate.verify');
});

// Public certificate download for simplified participants (signed URL, valid 30 days)
Route::get('/certificates/{certificate}/download-simplified', [App\Http\Controllers\CertificateController::class, 'downloadSimplified'])
    ->middleware('signed')
    ->name('certificates.download.simplified');

/*
| BILLING > Payment: transactions, subscriptions, packages and webhook logs.
| Administrator only by default (granted by the add_payment_permissions
| migration); other roles can be given these permissions in Role Management.
*/
Route::middleware(['auth', 'verified'])->prefix('payments')->name('payments.')->group(function () {
    Route::get('/transactions', [App\Http\Controllers\Payments\TransactionController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':payment_transactions.read')
        ->name('transactions.index');
    Route::get('/transactions/{order:reference}', [App\Http\Controllers\Payments\TransactionController::class, 'show'])
        ->middleware(PermissionMiddleware::class.':payment_transactions.read')
        ->name('transactions.show');
    Route::post('/transactions/{order:reference}/recheck', [App\Http\Controllers\Payments\TransactionController::class, 'recheck'])
        ->middleware([PermissionMiddleware::class.':payment_transactions.update', 'throttle:10,1'])
        ->name('transactions.recheck');
    Route::post('/transactions/{order:reference}/cancel', [App\Http\Controllers\Payments\TransactionController::class, 'cancel'])
        ->middleware([PermissionMiddleware::class.':payment_transactions.update', 'throttle:10,1'])
        ->name('transactions.cancel');
    Route::post('/transactions/{order:reference}/resend-set-password', [App\Http\Controllers\Payments\TransactionController::class, 'resendSetPassword'])
        ->middleware([PermissionMiddleware::class.':payment_transactions.update', 'throttle:6,1'])
        ->name('transactions.resend');

    Route::get('/subscriptions', [App\Http\Controllers\Payments\SubscriptionController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':payment_subscriptions.read')
        ->name('subscriptions.index');

    Route::get('/packages', [App\Http\Controllers\Payments\PackageController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':payment_packages.read')
        ->name('packages.index');
    Route::put('/packages/{package}', [App\Http\Controllers\Payments\PackageController::class, 'update'])
        ->middleware(PermissionMiddleware::class.':payment_packages.update')
        ->name('packages.update');

    Route::get('/webhook-logs', [App\Http\Controllers\Payments\WebhookLogController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':payment_webhook_logs.read')
        ->name('webhook-logs.index');
    Route::get('/webhook-logs/{event}', [App\Http\Controllers\Payments\WebhookLogController::class, 'show'])
        ->middleware(PermissionMiddleware::class.':payment_webhook_logs.read')
        ->name('webhook-logs.show');
});

require __DIR__.'/auth.php';

/*
| Participant search for the PWA account form.
|
| Deliberately declared here rather than in routes/api.php. The controller filters
| by the signed-in organizer, and that filter only works where a session exists;
| in the API group it silently matched nothing and the endpoint was open to anyone.
| The path keeps the /api prefix so the form's fetch call is unchanged.
*/
Route::get('/api/participants/search', [App\Http\Controllers\Api\ParticipantSearchController::class, 'search'])
    ->middleware(['auth', 'verified', 'throttle:api', PermissionMiddleware::class.':pwa_participants.create'])
    ->name('api.participants.search');

// Reports Routes (permission-gated)
Route::prefix('reports')->middleware(['auth', 'verified'])->group(function () {
    Route::get('/attendance', [App\Http\Controllers\ReportsController::class, 'attendanceIndex'])
        ->middleware(PermissionMiddleware::class.':attendance_reports.read')
        ->name('reports.attendance.index');
    
    Route::get('/attendance/{id}', [App\Http\Controllers\ReportsController::class, 'attendanceShow'])
        ->middleware(PermissionMiddleware::class.':attendance_reports.read')
        ->name('reports.attendance.show');
    
    Route::delete('/attendance/{id}', [App\Http\Controllers\ReportsController::class, 'attendanceDelete'])
        ->middleware(PermissionMiddleware::class.':attendance_reports.delete')
        ->name('reports.attendance.delete');
    
    Route::post('/attendance/export', [App\Http\Controllers\ReportsController::class, 'attendanceExport'])
        ->middleware(PermissionMiddleware::class.':attendance_reports.export')
        ->name('reports.attendance.export');
    
    Route::get('/statistics', [App\Http\Controllers\ReportsStatisticsController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':event_statistics.read')
        ->name('reports.statistics');
    Route::post('/statistics/export', [App\Http\Controllers\ReportsStatisticsController::class, 'export'])
        ->middleware(PermissionMiddleware::class.':event_statistics.export')
        ->name('reports.statistics.export');
    
    Route::get('/certificates', [App\Http\Controllers\ReportsCertificateController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':certificate_reports.read')
        ->name('reports.certificates');
    
    Route::get('/certificates/{id}', [App\Http\Controllers\ReportsCertificateController::class, 'show'])
        ->middleware(PermissionMiddleware::class.':certificate_reports.read')
        ->name('reports.certificates.show');
    
    Route::get('/certificates/{id}/download', [App\Http\Controllers\ReportsCertificateController::class, 'download'])
        ->middleware(PermissionMiddleware::class.':certificate_reports.read')
        ->name('reports.certificates.download');
    
    Route::post('/certificates/export', [App\Http\Controllers\ReportsCertificateController::class, 'export'])
        ->middleware(PermissionMiddleware::class.':certificate_reports.export')
        ->name('reports.certificates.export');

    // Deleting a certificate asked only for read. The button in the view was gated
    // on certificate_reports.delete, which was never seeded, so the control was
    // invisible to everyone while the route stayed open to any reader.
    Route::delete('/certificates/{id}', [App\Http\Controllers\ReportsCertificateController::class, 'destroy'])
        ->middleware(PermissionMiddleware::class.':certificate_reports.delete')
        ->name('reports.certificates.delete');

    Route::post('/certificates/{id}/send-email', [App\Http\Controllers\ReportsCertificateController::class, 'sendEmail'])
        ->middleware(PermissionMiddleware::class.':certificate_reports.send')
        ->name('reports.certificates.sendEmail');
});

// Campaign Routes
Route::prefix('campaign')->group(function () {
    Route::get('/', [App\Http\Controllers\CampaignController::class, 'index'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.read'])
        ->name('campaign.index');
    
    Route::get('/create', [App\Http\Controllers\CampaignController::class, 'create'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.create'])
        ->name('campaign.create');
    
    Route::post('/', [App\Http\Controllers\CampaignController::class, 'store'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.create'])
        ->name('campaign.store');
    
    Route::get('/{campaign}', [App\Http\Controllers\CampaignController::class, 'show'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.read'])
        ->name('campaign.show');
    
    Route::get('/{campaign}/edit', [App\Http\Controllers\CampaignController::class, 'edit'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.update'])
        ->name('campaign.edit');
    
    Route::put('/{campaign}', [App\Http\Controllers\CampaignController::class, 'update'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.update'])
        ->name('campaign.update');
    
    Route::delete('/{campaign}', [App\Http\Controllers\CampaignController::class, 'destroy'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.delete'])
        ->name('campaign.destroy');
    
    Route::post('/{campaign}/process', [App\Http\Controllers\CampaignController::class, 'process'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':campaigns.update'])
        ->name('campaign.process');
});

// Campaign tracking routes (no authentication required)
Route::get('/track/open/{campaign}/{recipient}', [App\Http\Controllers\CampaignController::class, 'trackOpen'])
    ->name('track.open');
Route::get('/track/click/{campaign}/{recipient}/{url}', [App\Http\Controllers\CampaignController::class, 'trackClick'])
    ->name('track.click');

// Config Routes
Route::prefix('config')->group(function () {
    Route::get('/deliver', [App\Http\Controllers\DeliveryConfigController::class, 'index'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':delivery.read'])
        ->name('config.deliver');
        
    Route::post('/deliver/email', [App\Http\Controllers\DeliveryConfigController::class, 'saveEmailConfig'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':delivery.update'])
        ->name('config.deliver.email');
        
    Route::post('/deliver/sms', [App\Http\Controllers\DeliveryConfigController::class, 'saveSmsConfig'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':delivery.update'])
        ->name('config.deliver.sms');
        
    Route::post('/deliver/test-email', [App\Http\Controllers\DeliveryConfigController::class, 'sendTestEmail'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':delivery.update'])
        ->name('config.deliver.test-email');
        
    Route::post('/deliver/test-email-to-address', [App\Http\Controllers\DeliveryConfigController::class, 'sendTestEmailToAddress'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':delivery.update'])
        ->name('config.deliver.test-email-to-address');
        
    Route::post('/deliver/test-sms', [App\Http\Controllers\DeliveryConfigController::class, 'sendTestSms'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':delivery.update'])
        ->name('config.deliver.test-sms');
});

// Helpdesk Routes
Route::middleware(['auth'])->prefix('helpdesk')->name('helpdesk.')->group(function () {
    Route::get('/', [App\Http\Controllers\HelpdeskController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':helpdesk.read')
        ->name('index');
    Route::post('/', [App\Http\Controllers\HelpdeskController::class, 'store'])
        ->middleware(PermissionMiddleware::class.':helpdesk.create')
        ->name('store');

    // Notification Routes (must come BEFORE dynamic {id} routes)
    Route::get('/notifications', [App\Http\Controllers\HelpdeskController::class, 'getNotifications'])
        ->middleware(PermissionMiddleware::class.':helpdesk.read')
        ->name('notifications');
    Route::post('/notifications/mark-read', [App\Http\Controllers\HelpdeskController::class, 'markNotificationsAsRead'])
        ->middleware(PermissionMiddleware::class.':helpdesk.update')
        ->name('notifications.mark-read');
    Route::get('{id}', [App\Http\Controllers\HelpdeskController::class, 'show'])
        ->middleware(PermissionMiddleware::class.':helpdesk.read')
        ->name('show');
    Route::post('{id}/reply', [App\Http\Controllers\HelpdeskController::class, 'reply'])
        ->middleware(PermissionMiddleware::class.':helpdesk.update')
        ->name('reply');
    Route::post('{id}/status', [App\Http\Controllers\HelpdeskController::class, 'updateStatus'])
        ->middleware(PermissionMiddleware::class.':helpdesk.update')
        ->name('status');
    Route::get('message/{messageId}/attachment/{attachmentIndex}', [App\Http\Controllers\HelpdeskController::class, 'downloadAttachment'])
        ->middleware(PermissionMiddleware::class.':helpdesk.read')
        ->name('attachment');
    
    Route::delete('/{id}', [App\Http\Controllers\HelpdeskController::class, 'destroy'])
        ->middleware(PermissionMiddleware::class.':helpdesk.delete')
        ->name('delete');
});

// Settings Routes
Route::prefix('settings')->group(function () {
               Route::get('/log-activity', [App\Http\Controllers\Settings\LogActivityController::class, 'index'])
               ->middleware(['auth', 'verified', PermissionMiddleware::class.':log_activity.read'])
               ->name('settings.log-activity');
           
           Route::get('/log-activity/{activity}/details', [App\Http\Controllers\Settings\LogActivityController::class, 'showDetails'])
               ->middleware(['auth', 'verified', PermissionMiddleware::class.':log_activity.read'])
               ->name('settings.log-activity.details');
           
           Route::delete('/log-activity/clear', [App\Http\Controllers\Settings\LogActivityController::class, 'clearLogs'])
               ->middleware(['auth', 'verified', PermissionMiddleware::class.':log_activity.delete'])
               ->name('settings.log-activity.clear');
    
               Route::get('/security-audit', [App\Http\Controllers\Settings\SecurityAuditController::class, 'index'])
               ->middleware(['auth', 'verified', PermissionMiddleware::class.':security_audit.read'])
               ->name('settings.security-audit');
           
           Route::get('/security-audit/{activity}/details', [App\Http\Controllers\Settings\SecurityAuditController::class, 'showDetails'])
               ->middleware(['auth', 'verified', PermissionMiddleware::class.':security_audit.read'])
               ->name('settings.security-audit.details');
           
           Route::delete('/security-audit/clear', [App\Http\Controllers\Settings\SecurityAuditController::class, 'clearSecurityLogs'])
               ->middleware(['auth', 'verified', PermissionMiddleware::class.':security_audit.delete'])
               ->name('settings.security-audit.clear');
    
    Route::get('/global-config', [App\Http\Controllers\GlobalConfigController::class, 'index'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':global_config.read'])
        ->name('settings.global-config');
        
    Route::post('/global-config', [App\Http\Controllers\GlobalConfigController::class, 'update'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':global_config.update'])
        ->name('settings.global-config.update');
        
    Route::post('/global-config/regenerate-webhook-secret', [App\Http\Controllers\GlobalConfigController::class, 'regenerateWebhookSecret'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':global_config.update'])
        ->name('settings.global-config.regenerate-webhook');
        
    Route::post('/global-config/reset', [App\Http\Controllers\GlobalConfigController::class, 'reset'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':global_config.update'])
        ->name('settings.global-config.reset');
        
    // Recycle Bin lives inside the Global Config page as its own tab.
    Route::post('/recycle-bin/{type}/{id}/restore', [App\Http\Controllers\RecycleBinController::class, 'restore'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':recycle_bin.restore'])
        ->name('settings.recycle-bin.restore');

    Route::delete('/recycle-bin/{type}/{id}', [App\Http\Controllers\RecycleBinController::class, 'destroy'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':recycle_bin.delete'])
        ->name('settings.recycle-bin.destroy');

    Route::post('/recycle-bin/empty', [App\Http\Controllers\RecycleBinController::class, 'empty'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':recycle_bin.delete'])
        ->name('settings.recycle-bin.empty');

    Route::get('/global-config/api', [App\Http\Controllers\GlobalConfigController::class, 'getConfig'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':global_config.read'])
        ->name('settings.global-config.api');

    /*
    | Global Config > Payment (CHIP Collect). It holds the CHIP secret key, so
    | besides the permission every route requires the Administrator role itself:
    | payment_settings.* cannot be granted to another role, and this holds even
    | if a permission row were attached to one.
    */
    Route::post('/payment', [App\Http\Controllers\Settings\PaymentSettingsController::class, 'update'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':payment_settings.update', 'administrator'])
        ->name('settings.payment.update');

    Route::post('/payment/test', [App\Http\Controllers\Settings\PaymentSettingsController::class, 'testConnection'])
        ->middleware(['auth', 'verified', PermissionMiddleware::class.':payment_settings.update', 'administrator', 'throttle:6,1'])
        ->name('settings.payment.test');

    /*
    | API keys and webhook endpoints, managed from the API & Integrations tab of
    | the Global Config page. They reuse that page's own permissions rather than
    | introducing new ones, because they are part of the same screen and a
    | separate permission would have to be seeded and added to the role matrix
    | before anyone could use it.
    */
    Route::middleware(['auth', 'verified', PermissionMiddleware::class.':global_config.update'])
        ->prefix('api-integrations')
        ->name('settings.api.')
        ->group(function () {
            Route::post('/keys', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'storeKey'])
                ->name('keys.store');
            Route::post('/keys/{apiKey}/regenerate', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'regenerateKey'])
                ->name('keys.regenerate');
            Route::post('/keys/{apiKey}/revoke', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'revokeKey'])
                ->name('keys.revoke');

            Route::post('/webhooks', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'storeWebhook'])
                ->name('webhooks.store');
            Route::put('/webhooks/{webhookEndpoint}', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'updateWebhook'])
                ->name('webhooks.update');
            Route::post('/webhooks/{webhookEndpoint}/rotate-secret', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'rotateWebhookSecret'])
                ->name('webhooks.rotate');
            Route::post('/webhooks/{webhookEndpoint}/test', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'testWebhook'])
                ->name('webhooks.test');
            Route::delete('/webhooks/{webhookEndpoint}', [App\Http\Controllers\Settings\ApiIntegrationController::class, 'destroyWebhook'])
                ->name('webhooks.destroy');
        });
});

/*
| The attendance report routes were declared a second time here, outside the
| reports group above. Laravel keeps the last registration for a given URI and
| method, so this block was the one in effect - and its DELETE guard asked for
| attendance_reports.read instead of .delete. Anyone who could view a report could
| delete a session. Removed; the group above is authoritative.
*/

// Survey Routes - Admin
Route::middleware(['auth'])->prefix('survey')->name('survey.')->group(function () {
    Route::get('/', [App\Http\Controllers\SurveyController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':surveys.read')
        ->name('index');
        
    Route::get('/create', [App\Http\Controllers\SurveyController::class, 'create'])
        ->middleware(PermissionMiddleware::class.':surveys.create')
        ->name('create');
        
    Route::post('/', [App\Http\Controllers\SurveyController::class, 'store'])
        ->middleware(PermissionMiddleware::class.':surveys.create')
        ->name('store');
        
    Route::get('/{survey}', [App\Http\Controllers\SurveyController::class, 'show'])
        ->middleware(PermissionMiddleware::class.':surveys.read')
        ->name('show');
        
    Route::get('/{survey}/edit', [App\Http\Controllers\SurveyController::class, 'edit'])
        ->middleware(PermissionMiddleware::class.':surveys.update')
        ->name('edit');
        
    Route::put('/{survey}', [App\Http\Controllers\SurveyController::class, 'update'])
        ->middleware(PermissionMiddleware::class.':surveys.update')
        ->name('update');
        
    Route::delete('/{survey}', [App\Http\Controllers\SurveyController::class, 'destroy'])
        ->middleware(PermissionMiddleware::class.':surveys.delete')
        ->name('destroy');
        
    Route::post('/{survey}/publish', [App\Http\Controllers\SurveyController::class, 'togglePublish'])
        ->middleware(PermissionMiddleware::class.':surveys.publish')
        ->name('toggle-publish');
    
    // Question management
    Route::post('/{survey}/questions', [App\Http\Controllers\SurveyController::class, 'storeQuestion'])
        ->middleware(PermissionMiddleware::class.':survey_questions.manage')
        ->name('questions.store');
        
    Route::put('/{survey}/questions/order', [App\Http\Controllers\SurveyController::class, 'updateQuestionOrder'])
        ->middleware(PermissionMiddleware::class.':survey_questions.manage')
        ->name('questions.order');
        
    Route::put('/{survey}/questions/{question}', [App\Http\Controllers\SurveyController::class, 'updateQuestion'])
        ->middleware(PermissionMiddleware::class.':survey_questions.manage')
        ->name('questions.update');
        
    Route::delete('/{survey}/questions/{question}', [App\Http\Controllers\SurveyController::class, 'destroyQuestion'])
        ->middleware(PermissionMiddleware::class.':survey_questions.manage')
        ->name('questions.destroy');
    
    // Responses and analytics
    Route::get('/{survey}/responses', [App\Http\Controllers\SurveyController::class, 'showResponses'])
        ->middleware(PermissionMiddleware::class.':survey_responses.read')
        ->name('responses');
        
    // Export responses route (harus sebelum route dengan parameter)
    Route::get('/{survey}/responses/export', [App\Http\Controllers\SurveyController::class, 'exportResponses'])
        ->middleware(PermissionMiddleware::class.':survey_responses.export')
        ->name('responses.export');
        
    // Route for AJAX view response detail
    Route::get('/{survey}/responses/{response}', [App\Http\Controllers\SurveyController::class, 'viewResponse'])
        ->middleware(PermissionMiddleware::class.':survey_responses.read')
        ->name('responses.view');
        
    Route::delete('/{survey}/responses/{response}', [App\Http\Controllers\SurveyController::class, 'destroyResponse'])
        ->middleware(PermissionMiddleware::class.':survey_responses.read')
        ->name('responses.destroy');
        
    Route::get('/{survey}/analytics', [App\Http\Controllers\SurveyController::class, 'showAnalytics'])
        ->middleware(PermissionMiddleware::class.':survey_responses.read')
        ->name('analytics');
        
    Route::get('/{survey}/qrcode-image', [App\Http\Controllers\SurveyController::class, 'downloadQrCodeImage'])
        ->middleware(PermissionMiddleware::class.':surveys.read')
        ->name('qrcode-image');
});

// Public Survey Routes
Route::prefix('s')->name('public.survey.')->group(function () {
    Route::get('/{slug}', [App\Http\Controllers\PublicSurveyController::class, 'show'])->name('show');
    Route::post('/{slug}/identify', [App\Http\Controllers\PublicSurveyController::class, 'identify'])->name('identify');
    Route::post('/{slug}/submit', [App\Http\Controllers\PublicSurveyController::class, 'submit'])->name('submit');
    Route::get('/{slug}/thankyou', [App\Http\Controllers\PublicSurveyController::class, 'thankYou'])->name('thankyou');
    Route::get('/{slug}/expired', [App\Http\Controllers\PublicSurveyController::class, 'expired'])->name('expired');
});

// PWA Management Routes (Multi-Tenant)
Route::middleware(['auth', 'verified'])->prefix('pwa')->name('pwa.')->group(function () {
    Route::get('/settings', [App\Http\Controllers\Pwa\PwaSettingsController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':pwa_settings.read')
        ->name('settings');
    
    Route::post('/settings', [App\Http\Controllers\Pwa\PwaSettingsController::class, 'update'])
        ->middleware(PermissionMiddleware::class.':pwa_settings.update')
        ->name('settings.update');
    Route::post('/settings/reset', [App\Http\Controllers\Pwa\PwaSettingsController::class, 'resetToDefaults'])
        ->middleware(PermissionMiddleware::class.':pwa_settings.update')
        ->name('settings.reset');
    
    Route::get('/participants', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.read')
        ->name('participants');
    
    Route::get('/participants/create', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'create'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.create')
        ->name('participants.create');
    
    Route::post('/participants', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'store'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.create')
        ->name('participants.store');
    
    Route::get('/participants/{participant}/edit', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'edit'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.update')
        ->name('participants.edit');
    
    Route::put('/participants/{participant}', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'update'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.update')
        ->name('participants.update');
    
    Route::delete('/participants/{participant}', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'destroy'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.delete')
        ->name('participants.destroy');
    
    Route::get('/participants/{participant}', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'show'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.read')
        ->name('participants.show');
    
    // Its own permission rather than piggybacking on update: handing out a new
    // password is a different kind of act from editing a name.
    Route::post('/participants/{participant}/reset-password', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'resetPassword'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.reset_password')
        ->name('participants.reset-password');

    Route::post('/participants/{participant}/ban', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'ban'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.ban')
        ->name('participants.ban');

    Route::post('/participants/{participant}/unban', [App\Http\Controllers\Pwa\PwaParticipantsController::class, 'unban'])
        ->middleware(PermissionMiddleware::class.':pwa_participants.ban')
        ->name('participants.unban');
    
    Route::get('/templates', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.read')
        ->name('templates');
    Route::get('/templates/create', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'create'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.create')
        ->name('templates.create');
    Route::post('/templates', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'store'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.create')
        ->name('templates.store');
    
    Route::get('/templates/{template}/edit', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'edit'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.update')
        ->name('templates.edit');
    
    Route::put('/templates/{template}', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'update'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.update')
        ->name('templates.update');
    
    Route::delete('/templates/{template}', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'destroy'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.delete')
        ->name('templates.destroy');
    
    Route::post('/templates/{template}/preview', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'preview'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.read')
        ->name('templates.preview');
    
    Route::get('/templates-export', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'export'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.export')
        ->name('templates.export');
    Route::post('/templates-bulk-email', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'bulkEmail'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.update')
        ->name('templates.bulk-email');
    Route::post('/templates/{template}/reset-default', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'resetDefault'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.update')
        ->name('templates.reset-default');
    Route::post('/templates/{template}/send-test', [App\Http\Controllers\Pwa\PwaTemplatesController::class, 'sendTest'])
        ->middleware(PermissionMiddleware::class.':pwa_templates.update')
        ->name('templates.send-test');
    
    Route::get('/analytics', [App\Http\Controllers\Pwa\PwaAnalyticsController::class, 'index'])
        ->middleware(PermissionMiddleware::class.':pwa_analytics.read')
        ->name('analytics');
    
    Route::get('/analytics/export', [App\Http\Controllers\Pwa\PwaAnalyticsController::class, 'export'])
        ->middleware(PermissionMiddleware::class.':pwa_analytics.export')
        ->name('analytics.export');
});
