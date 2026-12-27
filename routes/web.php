<?php

use App\Http\Controllers\AudioLessonController;
use App\Http\Controllers\AutomatedEmailController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanySignupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailLogController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LearningPathController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\LessonFeedbackController;
use App\Http\Controllers\LessonMarkController;
use App\Http\Controllers\MessagesController;
use App\Http\Controllers\PathCertificateController;
use App\Http\Controllers\PersonAdminController;
use App\Http\Controllers\PlatformOverviewController;
use App\Http\Controllers\PolicyLessonController;
use App\Http\Controllers\ProgressResetController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\QuizLessonController;
use App\Http\Controllers\RecordsController;
use App\Http\Controllers\ScormController;
use App\Http\Controllers\StarterAudioController;
use App\Http\Controllers\StarterLessonController;
use App\Http\Controllers\StarterPathController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\TextsController;
use App\Support\PublicPageSeo;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return inertia('welcome', [
        'showIncludedTraining' => (bool) config('site.show_included_training'),
    ])->withViewData(PublicPageSeo::home());
})->name('home');
Route::get('/ontario-employers', [PublicPageController::class, 'ontarioEmployers'])
    ->name('ontario-employers');
Route::get('/privacy', [PublicPageController::class, 'privacy'])
    ->name('privacy');
Route::get('/terms', [PublicPageController::class, 'terms'])
    ->name('terms');
Route::get('/training/{course}', [PublicPageController::class, 'trainingOutline'])
    ->name('training.outline');
Route::get('/training/{course}/samples/{sample}', [PublicPageController::class, 'trainingSample'])
    ->name('training.sample');
Route::get('/sitemap.xml', [PublicPageController::class, 'sitemap'])
    ->name('sitemap');
Route::get('/signup', [CompanySignupController::class, 'create'])
    ->middleware('guest')
    ->name('signup.create');
Route::post('/signup', [CompanySignupController::class, 'store'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('signup.store');
Route::post('/enquiries', [EnquiryController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('enquiries.store');

Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle'])
    ->name('stripe.webhook');

Route::get('/invitations/{token}', [InvitationController::class, 'show'])
    ->name('invitations.show');
Route::post('/invitations/{token}', [InvitationController::class, 'accept'])
    ->middleware('throttle:5,1')
    ->name('invitations.accept');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('feedback', [LessonFeedbackController::class, 'index'])
        ->middleware('platform.owner')
        ->name('feedback.index');
    Route::get('overview', [PlatformOverviewController::class, 'show'])
        ->middleware('platform.owner')
        ->name('overview.show');
    Route::get('automated-emails', [AutomatedEmailController::class, 'index'])
        ->middleware('platform.owner')
        ->name('automated-emails.index');
    Route::get('automated-emails/{kind}', [AutomatedEmailController::class, 'template'])
        ->middleware('platform.owner')
        ->where('kind', '[a-z0-9-]+')
        ->name('automated-emails.template');
    Route::get('overview/download', [PlatformOverviewController::class, 'download'])
        ->middleware('platform.owner')
        ->name('overview.download');
    Route::post('companies', [CompanyController::class, 'store'])
        ->middleware('platform.owner')
        ->name('companies.store');

    Route::middleware('platform.owner')->group(function () {
        Route::get('starter-path', [StarterPathController::class, 'show'])->name('starter-path.show');
        Route::post('starter-path/modules', [StarterPathController::class, 'storeModule'])->name('starter-path.modules.store');
        Route::post('starter-path/modules/reorder', [StarterPathController::class, 'reorderModules'])->name('starter-path.modules.reorder');
        Route::post('starter-path/modules/{starter_path_module}', [StarterPathController::class, 'updateModule'])->name('starter-path.modules.update');
        Route::delete('starter-path/modules/{starter_path_module}', [StarterPathController::class, 'destroyModule'])->name('starter-path.modules.destroy');
        Route::post('starter-path/modules/{starter_path_module}/parts', [StarterPathController::class, 'storePart'])->name('starter-path.parts.store');
        Route::post('starter-path/modules/{starter_path_module}/parts/reorder', [StarterPathController::class, 'reorderParts'])->name('starter-path.parts.reorder');
        Route::post('starter-path/parts/{starter_path_part}', [StarterPathController::class, 'updatePart'])->name('starter-path.parts.update');
        Route::delete('starter-path/parts/{starter_path_part}', [StarterPathController::class, 'destroyPart'])->name('starter-path.parts.destroy');
        Route::post('starter-path/lessons', [StarterPathController::class, 'storeLesson'])->name('starter-path.lessons.store');
        Route::post('starter-path/modules/{starter_path_module}/reference', [StarterPathController::class, 'storeReference'])->name('starter-path.modules.reference');
        Route::post('starter-path/items/reorder', [StarterPathController::class, 'reorder'])->name('starter-path.items.reorder');
        Route::post('starter-path/items/move', [StarterPathController::class, 'move'])->name('starter-path.items.move');
        Route::delete('starter-path/items/{starter_path_item}', [StarterPathController::class, 'destroyItem'])->name('starter-path.items.destroy');
        Route::post('starter-path/send', [StarterPathController::class, 'send'])->name('starter-path.send');
        Route::get('starter-path/lessons/{starter_lesson}', [StarterLessonController::class, 'show'])->name('starter-path.lessons.show');
        Route::post('starter-path/lessons/{starter_lesson}/body', [StarterLessonController::class, 'updateBody'])->name('starter-path.lessons.body');
        Route::post('starter-path/lessons/{starter_lesson}/title', [StarterLessonController::class, 'updateTitle'])->name('starter-path.lessons.title');
        Route::post('starter-path/lessons/{starter_lesson}/link', [StarterLessonController::class, 'updateLink'])->name('starter-path.lessons.link');
        Route::post('starter-path/lessons/{starter_lesson}/quiz', [StarterLessonController::class, 'saveQuiz'])->name('starter-path.lessons.quiz');
        Route::get('starter-path/lessons/{starter_lesson}/quiz/questions/{question}/image', [StarterLessonController::class, 'quizImage'])
            ->name('starter-path.lessons.quiz.image');
        Route::post('starter-path/lessons/{starter_lesson}/scorm-package', [StarterLessonController::class, 'replaceScorm'])->name('starter-path.lessons.scorm');
        Route::get('starter-path/lessons/{starter_lesson}/scorm/{path}', [StarterLessonController::class, 'scormFile'])
            ->where('path', '.*')
            ->name('starter-path.lessons.scorm.file');
        Route::post('starter-path/lessons/{starter_lesson}/audio/sections', [StarterAudioController::class, 'storeSection'])->name('starter-path.lessons.audio.sections.store');
        Route::post('starter-path/lessons/{starter_lesson}/audio/sections/{starter_audio_section}', [StarterAudioController::class, 'updateSection'])->name('starter-path.lessons.audio.sections.update');
        Route::delete('starter-path/lessons/{starter_lesson}/audio/sections/{starter_audio_section}', [StarterAudioController::class, 'destroySection'])->name('starter-path.lessons.audio.sections.destroy');
        Route::post('starter-path/lessons/{starter_lesson}/audio/sections/{starter_audio_section}/files', [StarterAudioController::class, 'upload'])->name('starter-path.lessons.audio.sections.files');
        Route::post('starter-path/lessons/{starter_lesson}/audio/sections/{starter_audio_section}/cues', [StarterAudioController::class, 'saveCues'])->name('starter-path.lessons.audio.sections.cues');
        Route::get('starter-path/lessons/{starter_lesson}/audio/sections/{starter_audio_section}/{kind}', [StarterAudioController::class, 'file'])
            ->whereIn('kind', ['audio', 'cover', 'background'])
            ->name('starter-path.lessons.audio.file');
    });

    Route::middleware('company.access')->group(function () {
        Route::get('companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
        Route::get('companies/{company}/subscription', [BillingController::class, 'show'])
            ->name('companies.subscription.show');
        Route::post('companies/{company}/subscription/yearly', [BillingController::class, 'yearly'])
            ->name('companies.subscription.yearly');
        Route::post('companies/{company}/subscription/seats', [BillingController::class, 'seats'])
            ->name('companies.subscription.seats');
        Route::post('companies/{company}/subscription/seats/reduce', [BillingController::class, 'reduceSeats'])
            ->name('companies.subscription.seats.reduce');
        Route::post('companies/{company}/subscription/portal', [BillingController::class, 'portal'])
            ->name('companies.subscription.portal');
        Route::post('companies/{company}/billing/plan', [BillingController::class, 'updatePlan'])
            ->middleware('platform.owner')
            ->name('companies.billing.plan');
        Route::post('companies/{company}/billing/seats', [BillingController::class, 'grantSeats'])
            ->middleware('platform.owner')
            ->name('companies.billing.seats');
        Route::get('companies/{company}/branding', [BrandingController::class, 'edit'])
            ->name('companies.branding.edit');
        Route::post('companies/{company}/branding', [BrandingController::class, 'update'])
            ->name('companies.branding.update');
        Route::post('companies/{company}/contact', [BrandingController::class, 'updateContact'])
            ->name('companies.contact.update');
        Route::post('companies/{company}/workplace', [BrandingController::class, 'updateWorkplace'])
            ->name('companies.workplace.update');
        Route::post('companies/{company}/policy-details', [BrandingController::class, 'updatePolicyDetails'])
            ->name('companies.policy-details.update');
        Route::get('companies/{company}/logo', [BrandingController::class, 'logo'])
            ->name('companies.logo');
        Route::post('companies/{company}/invitations', [InvitationController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('companies.invitations.store');
        Route::get('companies/{company}/people', [CompanyController::class, 'people'])
            ->name('companies.people.index');
        Route::get('companies/{company}/people/{membership}', [CompanyController::class, 'person'])
            ->scopeBindings()
            ->name('companies.people.show');
        Route::post('companies/{company}/people/{membership}/deactivate', [CompanyController::class, 'deactivate'])
            ->scopeBindings()
            ->name('companies.people.deactivate');
        Route::post('companies/{company}/people/{membership}/reactivate', [CompanyController::class, 'reactivate'])
            ->scopeBindings()
            ->name('companies.people.reactivate');
        Route::post('companies/{company}/people/{membership}/email', [EmailLogController::class, 'update'])
            ->scopeBindings()
            ->name('companies.people.email.update');
        Route::post('companies/{company}/people/{membership}', [PersonAdminController::class, 'update'])
            ->scopeBindings()
            ->name('companies.people.update');
        Route::post('companies/{company}/people/{membership}/password', [PersonAdminController::class, 'setPassword'])
            ->scopeBindings()
            ->name('companies.people.password');
        Route::post('companies/{company}/people/{membership}/password-reset', [PersonAdminController::class, 'sendPasswordReset'])
            ->middleware('throttle:5,1')
            ->scopeBindings()
            ->name('companies.people.password-reset');
        Route::post('companies/{company}/people/{membership}/archive', [PersonAdminController::class, 'archive'])
            ->scopeBindings()
            ->name('companies.people.archive');
        Route::post('companies/{company}/people/{membership}/restore', [PersonAdminController::class, 'restore'])
            ->scopeBindings()
            ->name('companies.people.restore');
        Route::post('companies/{company}/people/{membership}/remove', [PersonAdminController::class, 'remove'])
            ->scopeBindings()
            ->name('companies.people.remove');
        Route::post('companies/{company}/people/{membership}/reset-progress', [ProgressResetController::class, 'resetPerson'])
            ->scopeBindings()
            ->name('companies.people.reset-progress');
        Route::post('companies/{company}/people/{membership}/assignments', [CompanyController::class, 'enrol'])
            ->scopeBindings()
            ->name('companies.people.assignments.store');
        Route::post('companies/{company}/assignments/{assignment}/reset-progress', [ProgressResetController::class, 'resetAssignment'])
            ->scopeBindings()
            ->name('companies.assignments.reset-progress');
        Route::post('companies/{company}/assignments/{assignment}/lessons/{lesson}/reset-progress', [ProgressResetController::class, 'resetLesson'])
            ->name('companies.assignments.lessons.reset-progress');
        Route::post('companies/{company}/assignments/{assignment}/lessons/{lesson}/mark-progress', [LessonMarkController::class, 'markLesson'])
            ->name('companies.assignments.lessons.mark-progress');
        Route::get('companies/{company}/email-log', [EmailLogController::class, 'index'])
            ->name('companies.email-log.index');

        Route::get('companies/{company}/lessons', [LessonController::class, 'index'])
            ->name('companies.lessons.index');
        Route::post('companies/{company}/lessons', [LessonController::class, 'store'])
            ->name('companies.lessons.store');
        Route::get('companies/{company}/lessons/{lesson}', [LessonController::class, 'show'])
            ->scopeBindings()
            ->name('companies.lessons.show');
        Route::post('companies/{company}/lessons/{lesson}/complete', [LessonController::class, 'complete'])
            ->scopeBindings()
            ->name('companies.lessons.complete');
        Route::post('companies/{company}/lessons/{lesson}/feedback', [LessonFeedbackController::class, 'store'])
            ->scopeBindings()
            ->name('companies.lessons.feedback.store');
        Route::post('companies/{company}/lessons/{lesson}/feedback/skip', [LessonFeedbackController::class, 'skip'])
            ->scopeBindings()
            ->name('companies.lessons.feedback.skip');
        Route::post('companies/{company}/lessons/{lesson}/body', [LessonController::class, 'updateBody'])
            ->scopeBindings()
            ->name('companies.lessons.body.update');
        Route::post('companies/{company}/lessons/{lesson}/quiz', [QuizLessonController::class, 'save'])
            ->scopeBindings()
            ->name('companies.lessons.quiz.save');
        Route::get('companies/{company}/lessons/{lesson}/quiz/questions/{question}/image', [QuizLessonController::class, 'image'])
            ->name('companies.lessons.quiz.image');
        Route::post('companies/{company}/lessons/{lesson}/quiz/submit', [QuizLessonController::class, 'submit'])
            ->scopeBindings()
            ->name('companies.lessons.quiz.submit');
        Route::post('companies/{company}/lessons/{lesson}/policy/read', [PolicyLessonController::class, 'reachedEnd'])
            ->scopeBindings()
            ->name('companies.lessons.policy.read');
        Route::post('companies/{company}/lessons/{lesson}/policy/sign', [PolicyLessonController::class, 'sign'])
            ->scopeBindings()
            ->name('companies.lessons.policy.sign');
        Route::get('companies/{company}/policy-signoffs/{policy_signoff}/signature', [PolicyLessonController::class, 'signature'])
            ->scopeBindings()
            ->name('companies.policy-signoffs.signature');
        Route::post('companies/{company}/lessons/{lesson}/scorm', [ScormController::class, 'commit'])
            ->scopeBindings()
            ->name('companies.lessons.scorm.commit');
        Route::get('companies/{company}/lessons/{lesson}/scorm/{path}', [ScormController::class, 'file'])
            ->where('path', '.*')
            ->scopeBindings()
            ->name('companies.lessons.scorm.file');
        Route::post('companies/{company}/lessons/{lesson}/audio/sections', [AudioLessonController::class, 'storeSection'])
            ->scopeBindings()
            ->name('companies.lessons.audio.sections.store');
        Route::post('companies/{company}/lessons/{lesson}/audio/sections/{section}', [AudioLessonController::class, 'updateSection'])
            ->scopeBindings()
            ->name('companies.lessons.audio.sections.update');
        Route::delete('companies/{company}/lessons/{lesson}/audio/sections/{section}', [AudioLessonController::class, 'destroySection'])
            ->scopeBindings()
            ->name('companies.lessons.audio.sections.destroy');
        Route::post('companies/{company}/lessons/{lesson}/audio/sections/{section}/files', [AudioLessonController::class, 'upload'])
            ->scopeBindings()
            ->name('companies.lessons.audio.sections.files');
        Route::post('companies/{company}/lessons/{lesson}/audio/sections/{section}/cues', [AudioLessonController::class, 'saveCues'])
            ->scopeBindings()
            ->name('companies.lessons.audio.sections.cues');
        Route::get('companies/{company}/lessons/{lesson}/audio/sections/{section}/{kind}', [AudioLessonController::class, 'file'])
            ->whereIn('kind', ['audio', 'cover', 'background'])
            ->scopeBindings()
            ->name('companies.lessons.audio.file');
        Route::post('companies/{company}/lessons/{lesson}/audio/progress', [AudioLessonController::class, 'sync'])
            ->scopeBindings()
            ->name('companies.lessons.audio.progress');
        Route::post('companies/{company}/lessons/{lesson}/audio/transcript', [AudioLessonController::class, 'transcript'])
            ->scopeBindings()
            ->name('companies.lessons.audio.transcript');
        Route::post('companies/{company}/lessons/{lesson}/audio/viewed', [AudioLessonController::class, 'viewed'])
            ->scopeBindings()
            ->name('companies.lessons.audio.viewed');
        Route::post('companies/{company}/lessons/{lesson}/certificate', [CertificateController::class, 'store'])
            ->scopeBindings()
            ->name('companies.lessons.certificate.store');
        Route::get('companies/{company}/certificates/{certificate}', [CertificateController::class, 'show'])
            ->scopeBindings()
            ->name('companies.certificates.show');

        Route::get('companies/{company}/records', [RecordsController::class, 'index'])
            ->name('companies.records.index');
        Route::get('companies/{company}/records/export', [RecordsController::class, 'export'])
            ->name('companies.records.export');
        Route::get('companies/{company}/records/certificates', [RecordsController::class, 'certificates'])
            ->name('companies.records.certificates');
        Route::get('companies/{company}/records/proof', [RecordsController::class, 'proof'])
            ->name('companies.records.proof');

        Route::get('companies/{company}/messages', [MessagesController::class, 'index'])
            ->name('companies.messages.index');
        Route::get('companies/{company}/texts', [TextsController::class, 'show'])
            ->name('companies.texts.show');
        Route::post('companies/{company}/texts/agree', [TextsController::class, 'agree'])
            ->name('companies.texts.agree');
        Route::post('companies/{company}/texts/stop', [TextsController::class, 'stop'])
            ->name('companies.texts.stop');

        Route::get('companies/{company}/paths', [LearningPathController::class, 'index'])
            ->name('companies.paths.index');
        Route::post('companies/{company}/paths', [LearningPathController::class, 'store'])
            ->name('companies.paths.store');
        Route::get('companies/{company}/paths/{learning_path}', [LearningPathController::class, 'show'])
            ->scopeBindings()
            ->name('companies.paths.show');
        Route::post('companies/{company}/paths/{learning_path}/lessons', [LearningPathController::class, 'addLesson'])
            ->scopeBindings()
            ->name('companies.paths.lessons.store');
        Route::post('companies/{company}/paths/{learning_path}/lessons/reorder', [LearningPathController::class, 'reorderLessons'])
            ->scopeBindings()
            ->name('companies.paths.lessons.reorder');
        Route::delete('companies/{company}/paths/{learning_path}/lessons/{path_lesson}', [LearningPathController::class, 'removeLesson'])
            ->scopeBindings()
            ->name('companies.paths.lessons.destroy');
        Route::post('companies/{company}/paths/{learning_path}/markers', [LearningPathController::class, 'addMarker'])
            ->scopeBindings()
            ->name('companies.paths.markers.store');
        Route::post('companies/{company}/paths/{learning_path}/markers/{path_lesson}', [LearningPathController::class, 'updateHeading'])
            ->scopeBindings()
            ->name('companies.paths.markers.update');
        Route::delete('companies/{company}/paths/{learning_path}/markers/{path_lesson}', [LearningPathController::class, 'removeMarker'])
            ->scopeBindings()
            ->name('companies.paths.markers.destroy');
        Route::post('companies/{company}/paths/{learning_path}/assignments', [LearningPathController::class, 'assign'])
            ->scopeBindings()
            ->name('companies.paths.assignments.store');
        Route::post('companies/{company}/paths/{learning_path}/terms', [LearningPathController::class, 'updateTerms'])
            ->scopeBindings()
            ->name('companies.paths.terms.update');
        Route::get('companies/{company}/paths/{learning_path}/sign', [PathCertificateController::class, 'create'])
            ->scopeBindings()
            ->name('companies.paths.sign');
        Route::post('companies/{company}/paths/{learning_path}/sign', [PathCertificateController::class, 'store'])
            ->scopeBindings()
            ->name('companies.paths.sign.store');
        Route::get('companies/{company}/path-certificates/{path_certificate}', [PathCertificateController::class, 'show'])
            ->scopeBindings()
            ->name('companies.path-certificates.show');
        Route::get('companies/{company}/path-certificates/{path_certificate}/download', [PathCertificateController::class, 'download'])
            ->scopeBindings()
            ->name('companies.path-certificates.download');
    });
});

require __DIR__.'/settings.php';
