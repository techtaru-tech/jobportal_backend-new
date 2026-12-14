<?php

use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CandidateProfileController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ConfigController;
use App\Http\Controllers\Api\ContentController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\EducationController;
use App\Http\Controllers\Api\JobAlertController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\Recruiter;
use App\Http\Controllers\Api\SavedJobController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\WorkExperienceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inthes API v1
|--------------------------------------------------------------------------
|
| Section numbers refer to API_REQUIREMENTS.md. Everything is served under
| /api/v1 — see API_NOTES.md for the base-URL note.
|
*/

Route::prefix('v1')->group(function () {

    /* §2 Authentication ---------------------------------------------------- */
    // Razorpay webhooks — public, authenticated by the X-Razorpay-Signature HMAC.
    Route::post('payments/razorpay/webhook', \App\Http\Controllers\Api\RazorpayWebhookController::class)->middleware('throttle:300,1');

    Route::prefix('auth')->group(function () {
        // The real guard is per-phone (3 per 10 minutes, §2.1). These per-IP
        // caps are only an abuse backstop and are deliberately loose — mobile
        // users share carrier NAT addresses, so a tight IP limit would lock out
        // legitimate traffic long before it stopped anyone.
        Route::post('otp/send', [AuthController::class, 'send'])->middleware('throttle:60,1');
        Route::post('otp/verify', [AuthController::class, 'verify'])->middleware('throttle:60,1');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('refresh', [AuthController::class, 'refresh']);
            Route::post('logout', [AuthController::class, 'logout']);
            Route::delete('account', [AuthController::class, 'destroy']);
        });
    });

    /* §10 Reference data ---------------------------------------------------- */
    Route::get('config/options', ConfigController::class);

    // Terms, Privacy, About Us, Contact Us, and the Help & Support FAQ list —
    // admin-editable, see Admin\ContentController. Public/unauthenticated:
    // legal copy is shown to guests too, and none of it is personal.
    Route::get('content', ContentController::class);

    // The listed state / district for a map pick or GPS fix (PlaceController).
    Route::get('places/resolve', \App\Http\Controllers\Api\PlaceController::class)->middleware('throttle:60,1');

    /* §4 Public job browse — readable by guests --------------------------- */
    Route::middleware('guest.token')->group(function () {
        Route::get('jobs', [JobController::class, 'index']);
        Route::get('jobs/coverage', [JobController::class, 'coverage']);
        Route::get('jobs/categories', [JobController::class, 'categories']);
        Route::get('jobs/search/suggestions', [JobController::class, 'suggestions']);
        Route::get('jobs/search/trending', [JobController::class, 'trending']);
        Route::get('jobs/{jobId}', [JobController::class, 'show']);
    });

    Route::middleware('auth:sanctum')->group(function () {

        /* §3, §5, §6 Job-seeking side --------------------------------------
        |
        | Job seeker accounts only. One account, one job (2026_11_02
        | migration): a job seeker applies, an employer posts, and the same
        | phone may hold one of each as separate accounts. An employer account
        | calling these gets 403 `wrong_account_role`.
        */
        Route::middleware('role:candidate')->group(function () {

            Route::prefix('candidate/profile')->group(function () {
                Route::get('/', [CandidateProfileController::class, 'show']);
                Route::patch('/', [CandidateProfileController::class, 'update']);
                Route::patch('preferences', [CandidateProfileController::class, 'updatePreferences']);
                Route::put('languages', [CandidateProfileController::class, 'updateLanguages']);
                Route::patch('about', [CandidateProfileController::class, 'updateAbout']);
                Route::patch('availability', [CandidateProfileController::class, 'updateAvailability']);

                Route::post('resume/generate', [CandidateProfileController::class, 'generateResume']);

                // AI Resume Builder (ResumeWriter): drafts only, nothing is
                // saved. Each call is a paid Gemini request — 30 an hour each.
                Route::middleware('throttle:30,60')->group(function () {
                    Route::post('ai/about', [CandidateProfileController::class, 'writeAbout']);
                    Route::post('ai/experience', [CandidateProfileController::class, 'writeExperience']);
                });
                Route::post('photo', [CandidateProfileController::class, 'uploadPhoto']);
                Route::delete('photo', [CandidateProfileController::class, 'deletePhoto']);
                Route::post('intro-video', [CandidateProfileController::class, 'uploadIntroVideo']);
                Route::delete('intro-video', [CandidateProfileController::class, 'deleteIntroVideo']);

                Route::post('educations', [EducationController::class, 'store']);
                Route::patch('educations/{educationId}', [EducationController::class, 'update']);
                Route::delete('educations/{educationId}', [EducationController::class, 'destroy']);

                Route::post('experiences', [WorkExperienceController::class, 'store']);
                Route::patch('experiences/{experienceId}', [WorkExperienceController::class, 'update']);
                Route::delete('experiences/{experienceId}', [WorkExperienceController::class, 'destroy']);
            });

            Route::get('candidate/saved-jobs', [SavedJobController::class, 'index']);
            Route::post('candidate/saved-jobs', [SavedJobController::class, 'store']);
            Route::delete('candidate/saved-jobs/{jobId}', [SavedJobController::class, 'destroy']);

            /* §14 Job alerts — standing searches, fired when a posting is
               approved (see Notifier::jobAlertsMatching). ------------------ */
            Route::get('candidate/job-alerts', [JobAlertController::class, 'index']);
            Route::post('candidate/job-alerts', [JobAlertController::class, 'store']);
            Route::patch('candidate/job-alerts/{alert}', [JobAlertController::class, 'update']);
            Route::delete('candidate/job-alerts/{alert}', [JobAlertController::class, 'destroy']);

            Route::get('applications', [ApplicationController::class, 'index']);
            Route::post('applications', [ApplicationController::class, 'store']);
            Route::get('applications/requirements/{jobId}', [ApplicationController::class, 'requirements']);
            Route::get('applications/{applicationId}', [ApplicationController::class, 'show']);
        });

        /* §7, §8, §9 Hiring side — same account, see the note above -------- */
        // Employer accounts only — see the job-seeking group above.
        Route::prefix('recruiter')->middleware('role:recruiter')->group(function () {
            Route::get('profile', [Recruiter\RecruiterProfileController::class, 'show']);
            Route::patch('profile', [Recruiter\RecruiterProfileController::class, 'update']);

            Route::get('organisations', [Recruiter\OrganisationController::class, 'index']);
            Route::post('organisations', [Recruiter\OrganisationController::class, 'store']);
            Route::patch('organisations/{organisationId}', [Recruiter\OrganisationController::class, 'update']);
            Route::delete('organisations/{organisationId}', [Recruiter\OrganisationController::class, 'destroy']);
            Route::post('organisations/{organisationId}/document', [Recruiter\OrganisationController::class, 'uploadDocument']);
            Route::post('organisations/{organisationId}/logo', [Recruiter\OrganisationController::class, 'uploadLogo']);

            Route::post('jobs', [Recruiter\JobController::class, 'store']);
            Route::get('jobs/mine', [Recruiter\JobController::class, 'mine']);
            Route::patch('jobs/{jobId}', [Recruiter\JobController::class, 'update']);
            Route::patch('jobs/{jobId}/status', [Recruiter\JobController::class, 'updateStatus']);
            Route::get('jobs/{jobId}/stats', [Recruiter\JobController::class, 'stats']);

            // Post a Job ▸ Choose plan: the price grid and any postings left
            // from an earlier pack, then either spend one of those on a saved
            // posting or open an order that pays for it.
            Route::get('job-plans', [Recruiter\JobController::class, 'plans']);
            Route::post('jobs/{jobId}/use-credit', [Recruiter\JobController::class, 'useCredit']);
            Route::post('jobs/{jobId}/orders', [Recruiter\JobController::class, 'openOrder']);

            Route::get('jobs/{jobId}/applicants', [Recruiter\ApplicantController::class, 'index']);
            Route::get('jobs/{jobId}/applicants/facets', [Recruiter\ApplicantController::class, 'facets']);
            Route::get('jobs/{jobId}/applicants/{applicationId}', [Recruiter\ApplicantController::class, 'show']);
            // Minted per tap. The link on the applicant payload is signed and
            // short-lived, and the app opens it from a cache that may be an
            // hour old — see the controller method.
            Route::get('jobs/{jobId}/applicants/{applicationId}/resume', [Recruiter\ApplicantController::class, 'resume']);
            // Same reason, same shape — the intro video's link expires just as
            // the resume's does, and playing a stale one simply did nothing.
            Route::get('jobs/{jobId}/applicants/{applicationId}/intro-video', [Recruiter\ApplicantController::class, 'introVideo']);
            Route::patch('jobs/{jobId}/applicants/{applicationId}/status', [Recruiter\ApplicantController::class, 'updateStatus']);
            Route::post('jobs/{jobId}/applicants/{applicationId}/interview', [Recruiter\ApplicantController::class, 'scheduleInterview']);
        });

        /* §13 Subscriptions — one plan per side, both returned together ---- */
        Route::get('subscription', [SubscriptionController::class, 'show']);
        Route::post('subscription', [SubscriptionController::class, 'store']);

        /* §13.1 Payments — a paid plan activates only when its order is
           captured, so these two calls sit between picking a plan and having
           one. Free plans skip them entirely. -------------------------------- */
        Route::get('payments/methods', [PaymentController::class, 'methods']);
        Route::get('payments/one-off', [PaymentController::class, 'oneOff']);
        Route::get('payments/orders', [PaymentController::class, 'index']);
        Route::post('payments/orders', [PaymentController::class, 'store']);
        Route::post('payments/orders/{order}/confirm', [PaymentController::class, 'confirm']);
        Route::post('payments/orders/{order}/sync', [PaymentController::class, 'sync'])->middleware('throttle:30,1');

        /* §11 Push registration — one account, so one set of device tokens -- */
        Route::post('device-tokens', [DeviceTokenController::class, 'store']);
        Route::delete('device-tokens', [DeviceTokenController::class, 'destroy']);

        /* §11 Notifications — both roles, each scoped to its own audience -- */
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'read']);

        /* §12 Chat — both parties to an application ------------------------ */
        Route::get('conversations', [ChatController::class, 'conversations']);
        Route::get('conversations/{applicationId}/messages', [ChatController::class, 'index']);
        Route::post('conversations/{applicationId}/messages', [ChatController::class, 'store']);
        Route::match(['get', 'post'], 'conversations/{applicationId}/typing', [ChatController::class, 'typing']);
        Route::post('conversations/{applicationId}/viewing', [ChatController::class, 'viewing']);
    });

    /*
    |----------------------------------------------------------------------
    | Admin panel
    |----------------------------------------------------------------------
    |
    | Serves the operator panel at /admin — a Blade shell booting the Alpine
    | app in public/js/admin.js, on this same origin (see routes/web.php). The
    | separate ../admin_panel React project this used to name is gone. Not part
    | of the mobile app's contract: nothing in the Flutter client calls
    | anything below.
    |
    | Two layers of protection, because one is not enough here: `auth:sanctum`
    | resolves the bearer token, and `admin` then checks that the token's owner
    | is really an `Admin` and that the token carries the admin ability. That
    | second check is what stops an ordinary app user's token — every one of
    | which is minted with abilities `['*']` — from satisfying these routes.
    |
    | Each route then names the section permission it needs (`admin:jobs.view`,
    | `admin:jobs.approve`), checked against the operator's role — see
    | App\Support\AdminPermissions and the Team page.
    */
    Route::prefix('admin')->group(function () {
        // Tighter than the app's OTP endpoints: this one takes a password, and
        // there is no legitimate reason to attempt it dozens of times a minute.
        Route::post('auth/login', [Admin\AuthController::class, 'login'])
            ->middleware('throttle:10,1');

        Route::middleware(['auth:sanctum', 'admin'])->group(function () {
            Route::get('auth/me', [Admin\AuthController::class, 'me']);
            Route::post('auth/logout', [Admin\AuthController::class, 'logout']);
            Route::post('auth/password', [Admin\AuthController::class, 'changePassword']);

            /*
             * Role-based: every route names the section permission it needs
             * (App\Support\AdminPermissions): `x.view` to see a section, a
             * named action (`jobs.approve`, `billing.refund`) to change things.
             * Roles are made on the Team page from these.
             */
            Route::get('dashboard', Admin\DashboardController::class)->middleware('admin:dashboard.view');

            /* Accounts — one list for both sides; see the controller docblock. */
            Route::middleware('admin:users.view')->group(function () {
                Route::get('users', [Admin\UserController::class, 'index']);
                Route::get('users/app-stats', [Admin\UserController::class, 'appStats']);
                Route::get('places', [Admin\UserController::class, 'places']);
                Route::get('users/{userId}', [Admin\UserController::class, 'show']);
            });
            Route::post('users/{userId}/revoke-tokens', [Admin\UserController::class, 'revokeTokens'])
                ->middleware('admin:users.signout');

            Route::middleware('admin:jobs.view')->group(function () {
                Route::get('jobs', [Admin\JobPostingController::class, 'index']);
                Route::get('jobs/stages', [Admin\JobPostingController::class, 'stages']);
                Route::get('jobs/{jobId}', [Admin\JobPostingController::class, 'show']);
            });
            Route::middleware('admin:jobs.edit')->group(function () {
                Route::patch('jobs/{jobId}/status', [Admin\JobPostingController::class, 'updateStatus']);
                Route::patch('jobs/{jobId}/expiry', [Admin\JobPostingController::class, 'updateExpiry']);
            });
            Route::middleware('admin:jobs.approve')->group(function () {
                // The review queue. Every posting is created `pending_approval`
                // and reaches candidates only through `approve`.
                Route::post('jobs/{jobId}/approve', [Admin\JobPostingController::class, 'approve']);
                Route::post('jobs/{jobId}/reject', [Admin\JobPostingController::class, 'reject']);
            });

            Route::middleware('admin:applications.view')->group(function () {
                Route::get('applications', [Admin\ApplicationController::class, 'index']);
                Route::get('applications/{reference}', [Admin\ApplicationController::class, 'show']);
            });
            Route::patch('applications/{reference}/status', [Admin\ApplicationController::class, 'updateStatus'])
                ->middleware('admin:applications.status');

            Route::middleware('admin:organisations.view')->group(function () {
                Route::get('organisations', [Admin\OrganisationController::class, 'index']);
                Route::get('organisations/{organisationId}', [Admin\OrganisationController::class, 'show']);
            });
            Route::middleware('admin:organisations.documents')->group(function () {
                Route::post('organisations/remind-documents', [Admin\OrganisationController::class, 'remindDocuments']);
                Route::post('organisations/{organisationId}/document', [Admin\OrganisationController::class, 'uploadDocument']);
            });
            Route::middleware('admin:organisations.verify')->group(function () {
                Route::post('organisations/{organisationId}/verify', [Admin\OrganisationController::class, 'verify']);
                Route::post('organisations/{organisationId}/unverify', [Admin\OrganisationController::class, 'unverify']);
                Route::post('organisations/{organisationId}/approve-jobs', [Admin\OrganisationController::class, 'approveJobs']);
            });

            /*
             * What has happened on the platform — registrations, new
             * employers, new postings — plus aggregate push-delivery health.
             * No per-user inbox and no conversation list: see
             * `NotificationController` and `AdminPanelTest`.
             */
            Route::get('notifications', Admin\NotificationController::class)->middleware('admin:activity.view');

            Route::middleware('admin:billing.view')->group(function () {
                Route::get('subscriptions', [Admin\SubscriptionController::class, 'index']);
                Route::get('subscriptions/plans', [Admin\SubscriptionController::class, 'plans']);
                // Post a Job ▸ Choose plan — the price grid.
                Route::get('plans', [Admin\PlanController::class, 'index']);
                Route::get('price-zones', [Admin\PriceZoneController::class, 'index']);
                Route::get('price-zones/check', [Admin\PriceZoneController::class, 'check']);
                Route::get('price-locations', [Admin\PriceZoneController::class, 'locations']);
                Route::get('payments', [Admin\PaymentController::class, 'index']);
                Route::get('payments/settings', [Admin\PaymentController::class, 'settings']);
            });
            Route::middleware('admin:billing.plans')->group(function () {
                Route::put('plans', [Admin\PlanController::class, 'update']);
                Route::post('plans/items', [Admin\PlanController::class, 'store']);
                Route::put('plans/order', [Admin\PlanController::class, 'reorder']);
                Route::patch('plans/items/{plan}', [Admin\PlanController::class, 'updatePlan'])->whereNumber('plan');
                Route::delete('plans/items/{plan}', [Admin\PlanController::class, 'destroy'])->whereNumber('plan');
                Route::put('price-zones', [Admin\PriceZoneController::class, 'update']);
                Route::put('price-locations/{location}', [Admin\PriceZoneController::class, 'fixLocation'])->whereNumber('location');
            });
            Route::middleware('admin:billing.refund')->group(function () {
                Route::post('payments/settings/test', [Admin\PaymentController::class, 'testConnection']);
                Route::post('payments/{order}/refund', [Admin\PaymentController::class, 'refund'])->whereNumber('order');
            });

            Route::middleware('admin:catalog.view')->group(function () {
                Route::get('option-lists', [Admin\OptionListController::class, 'index']);
                Route::get('option-lists/{list}', [Admin\OptionListController::class, 'show']);
                // The filter sheet the app draws, as data — groups, not values.
                Route::get('job-filters', [Admin\JobFilterController::class, 'index']);
            });
            Route::middleware('admin:catalog.manage')->group(function () {
                Route::post('option-lists/{list}/items', [Admin\OptionListController::class, 'store']);
                Route::patch('option-lists/{list}/items/{itemId}', [Admin\OptionListController::class, 'update']);
                Route::delete('option-lists/{list}/items/{itemId}', [Admin\OptionListController::class, 'destroy']);
                Route::put('option-lists/{list}/reorder', [Admin\OptionListController::class, 'reorder']);
                Route::delete('option-lists/{list}/override', [Admin\OptionListController::class, 'resetToDefault']);

                // `override` before `{id}`, or the literal would be read as an
                // id and the reset would 404.
                Route::post('job-filters', [Admin\JobFilterController::class, 'store']);
                Route::put('job-filters/order', [Admin\JobFilterController::class, 'reorder']);
                Route::delete('job-filters/override', [Admin\JobFilterController::class, 'resetToDefault']);
                Route::patch('job-filters/{id}', [Admin\JobFilterController::class, 'update']);
                Route::delete('job-filters/{id}', [Admin\JobFilterController::class, 'destroy']);
            });

            Route::middleware('admin:content.view')->group(function () {
                Route::get('content/pages', [Admin\ContentController::class, 'pages']);
                Route::get('content/pages/{slug}', [Admin\ContentController::class, 'showPage']);
                Route::get('content/faqs', [Admin\ContentController::class, 'faqs']);
            });
            Route::middleware('admin:content.manage')->group(function () {
                Route::patch('content/pages/{slug}', [Admin\ContentController::class, 'updatePage']);
                Route::post('content/faqs', [Admin\ContentController::class, 'storeFaq']);
                Route::put('content/faqs/reorder', [Admin\ContentController::class, 'reorderFaqs']);
                Route::patch('content/faqs/{faqId}', [Admin\ContentController::class, 'updateFaq']);
                Route::delete('content/faqs/{faqId}', [Admin\ContentController::class, 'destroyFaq']);
            });

            Route::middleware('admin:audit.view')->group(function () {
                Route::get('audit-logs', [Admin\AuditLogController::class, 'index']);
                Route::get('audit-logs/actions', [Admin\AuditLogController::class, 'actions']);
            });

            /* The admin team: who can sign in to this panel, and as what. */
            Route::middleware('admin:team.view')->group(function () {
                Route::get('team/admins', [Admin\TeamController::class, 'admins']);
                Route::get('team/roles', [Admin\TeamController::class, 'roles']);
            });
            Route::middleware('admin:team.manage')->group(function () {
                Route::post('team/admins', [Admin\TeamController::class, 'storeAdmin']);
                Route::patch('team/admins/{admin}', [Admin\TeamController::class, 'updateAdmin'])->whereNumber('admin');
                Route::delete('team/admins/{admin}', [Admin\TeamController::class, 'destroyAdmin'])->whereNumber('admin');
                Route::post('team/roles', [Admin\TeamController::class, 'storeRole']);
                Route::patch('team/roles/{role}', [Admin\TeamController::class, 'updateRole'])->whereNumber('role');
                Route::delete('team/roles/{role}', [Admin\TeamController::class, 'destroyRole'])->whereNumber('role');
            });
        });
    });
});
