<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DepartmentReportController;
use App\Http\Controllers\LostBreakageReportController; // [LOST-BREAKAGE]
use App\Http\Controllers\PmsReportController; // [DATA-HUB]
use App\Http\Controllers\PomecController;
use App\Http\Controllers\PowerProImportController; // [POWERPRO-IMPORT]
use App\Http\Controllers\ReceivingController; // [RECEIVING-ANALYSIS]
use App\Http\Controllers\ReportDataController; // [DATA-HUB]
use App\Http\Controllers\TopologyController;
use App\Http\Controllers\WastageReportController; // [WASTAGE-REPORT]
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/locale/{locale}', [AuthController::class, 'switchLocale'])->name('locale.switch');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
    Route::post('/login-as', [AuthController::class, 'loginAs'])->name('login.as');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/profile/password', [AuthController::class, 'changePassword'])->name('profile.password');

    Route::get('/', [WorkspaceController::class, 'index'])->name('workspace.index');

    // Departmental Reports (Dynamic Per-Department Table Templates + Workflow)
    Route::post('/reports', [DepartmentReportController::class, 'store'])->name('reports.store');
    Route::post('/reports/{report}', [DepartmentReportController::class, 'update'])->name('reports.update');
    Route::post('/reports/{report}/submit', [DepartmentReportController::class, 'submit'])->name('reports.submit');
    Route::post('/reports/{report}/review', [DepartmentReportController::class, 'review'])->name('reports.review');
    Route::post('/reports/{report}/approve', [DepartmentReportController::class, 'approve'])->name('reports.approve');
    Route::delete('/reports/{report}', [DepartmentReportController::class, 'destroy'])->name('reports.destroy');
    Route::get('/reports/{report}/export/excel', [DepartmentReportController::class, 'exportExcel'])->name('reports.export.excel');
    Route::get('/reports/{report}/export/pdf', [DepartmentReportController::class, 'exportPdf'])->name('reports.export.pdf');
    Route::get('/reports/{report}/attachment', [DepartmentReportController::class, 'downloadAttachment'])->name('reports.attachment');

    // POMEC Utility Management (Excel Import + SHA-256 Preview + Commit + Export)
    Route::post('/pomec/preview', [PomecController::class, 'preview'])->name('pomec.preview');
    Route::post('/pomec/commit', [PomecController::class, 'commit'])->name('pomec.commit');
    Route::post('/pomec/manual', [PomecController::class, 'manual'])->name('pomec.manual');
    Route::delete('/pomec/imports/{import}', [PomecController::class, 'destroy'])->name('pomec.imports.destroy');
    Route::get('/pomec/export/{utilityType}/excel', [PomecController::class, 'exportExcel'])->name('pomec.export.excel');
    Route::get('/pomec/export/{utilityType}/pdf', [PomecController::class, 'exportPdf'])->name('pomec.export.pdf');

    // [WASTAGE-REPORT] START: Wastage Report Management (Excel Import + Daily Input + Dashboard)
    Route::post('/wastage/preview', [WastageReportController::class, 'preview'])->name('wastage.preview');
    Route::post('/wastage/commit', [WastageReportController::class, 'commit'])->name('wastage.commit');
    Route::post('/wastage/daily', [WastageReportController::class, 'storeDaily'])->name('wastage.daily');
    Route::get('/wastage/template', [WastageReportController::class, 'template'])->name('wastage.template');
    Route::get('/wastage/export/monthly/pdf', [WastageReportController::class, 'exportMonthlyPdf'])->name('wastage.export.monthly.pdf');
    Route::get('/wastage/records/{record}/pdf', [WastageReportController::class, 'exportRecordPdf'])->name('wastage.records.pdf');
    Route::get('/wastage/export/excel', [WastageReportController::class, 'exportExcel'])->name('wastage.export.excel');
    // Persetujuan Wastage lewat alur laporan bersama (/reports/{id}/submit|review|approve); hapus batch untuk HOD F&B dan IT.
    Route::delete('/wastage/{report}', [WastageReportController::class, 'destroy'])->name('wastage.destroy');
    // [WASTAGE-REPORT] END

    // [RECEIVING-ANALYSIS] Alur batch penerimaan Finance (Ajukan -> Review HOD -> Approve GM).
    Route::post('/receiving/import/preview', [ReceivingController::class, 'previewImport'])->name('receiving.import.preview');
    Route::post('/receiving/import/commit', [ReceivingController::class, 'commitImport'])->name('receiving.import.commit');
    Route::post('/receiving/{batch}/submit', [ReceivingController::class, 'submit'])->name('receiving.submit');
    Route::post('/receiving/{batch}/review', [ReceivingController::class, 'review'])->name('receiving.review');
    Route::post('/receiving/{batch}/approve', [ReceivingController::class, 'approve'])->name('receiving.approve');

    // [DATA-HUB] Import terpusat laporan Power Pro; siapa yang mengimpor tiap laporan diatur di Import Access.
    Route::put('/data-hub/import-access/{reportType}', [PowerProImportController::class, 'updateImportAccess'])->name('data-hub.import-access.update');
    Route::post('/data-hub/period-locks', [PowerProImportController::class, 'lockPeriod'])->name('data-hub.period-locks.lock');
    Route::delete('/data-hub/period-locks/{month}', [PowerProImportController::class, 'unlockPeriod'])->name('data-hub.period-locks.unlock');
    Route::get('/report-data/metrics', [ReportDataController::class, 'metrics'])->name('report-data.metrics');
    Route::get('/report-data/explore', [ReportDataController::class, 'explore'])->name('report-data.explore');
    Route::get('/data-explorer', [ReportDataController::class, 'page'])->name('data-explorer');
    Route::put('/report-data/executive-figures', [ReportDataController::class, 'updateExecutiveFigures'])->name('report-data.executive-figures');
    Route::get('/powerpro/uploads', [PowerProImportController::class, 'index'])->name('powerpro.uploads.index');
    Route::post('/powerpro/preview', [PowerProImportController::class, 'preview'])->name('powerpro.preview');
    Route::post('/powerpro/commit', [PowerProImportController::class, 'commit'])->name('powerpro.commit');
    Route::post('/powerpro/uploads/bulk-delete', [PowerProImportController::class, 'bulkDestroy'])->name('powerpro.uploads.bulk_destroy');
    Route::get('/pms-report/latest/{reportType}', [PmsReportController::class, 'latest'])->name('pms-report.latest');
    Route::get('/pms-report/{upload}', [PmsReportController::class, 'show'])->name('pms-report.show');
    Route::get('/pms-report/{upload}/excel', [PmsReportController::class, 'excel'])->name('pms-report.excel');
    Route::get('/pms-report/{upload}/pdf', [PmsReportController::class, 'pdf'])->name('pms-report.pdf');
    Route::post('/powerpro/uploads/{upload}/submit', [PowerProImportController::class, 'submit'])->name('powerpro.uploads.submit');
    Route::post('/powerpro/uploads/{upload}/approve', [PowerProImportController::class, 'approve'])->name('powerpro.uploads.approve');
    Route::post('/powerpro/uploads/{upload}/request-revision', [PowerProImportController::class, 'requestRevision'])->name('powerpro.uploads.request_revision');
    Route::delete('/powerpro/uploads/{upload}', [PowerProImportController::class, 'destroy'])->name('powerpro.uploads.destroy');

    // [LOST-BREAKAGE] START: Lost & Breakage Management (Excel Import + Manual Entry)
    Route::post('/lost-breakage/preview', [LostBreakageReportController::class, 'preview'])->name('lost_breakage.preview');
    Route::post('/lost-breakage/commit', [LostBreakageReportController::class, 'commit'])->name('lost_breakage.commit');
    Route::post('/lost-breakage/daily', [LostBreakageReportController::class, 'storeDaily'])->name('lost_breakage.daily');
    Route::get('/lost-breakage/template', [LostBreakageReportController::class, 'template'])->name('lost_breakage.template');
    Route::get('/lost-breakage/export/excel', [LostBreakageReportController::class, 'exportExcel'])->name('lost_breakage.export.excel');
    Route::get('/lost-breakage/export/pdf', [LostBreakageReportController::class, 'exportPdf'])->name('lost_breakage.export.pdf');
    Route::get('/lost-breakage/records/{record}/pdf', [LostBreakageReportController::class, 'exportRecordPdf'])->name('lost_breakage.records.pdf');
    Route::delete('/lost-breakage/{report}', [LostBreakageReportController::class, 'destroy'])->name('lost_breakage.destroy');
    // [LOST-BREAKAGE] END

    // System Topology (GM Read-Only & IT Admin Edit/Healthcheck)
    Route::post('/topology/healthcheck', [TopologyController::class, 'runHealthCheck'])->name('topology.healthcheck');
    Route::put('/topology/{component}', [TopologyController::class, 'update'])->name('topology.update');

    // IT Admin User, RBAC & Template Management
    Route::post('/admin/users', [AdminController::class, 'storeUser'])->name('admin.users.store');
    Route::put('/admin/users/{managedUser}', [AdminController::class, 'updateUser'])->name('admin.users.update');
    Route::post('/admin/users/{managedUser}/toggle-status', [AdminController::class, 'toggleUserStatus'])->name('admin.users.toggle_status');
    Route::post('/admin/users/{managedUser}/reset-password', [AdminController::class, 'resetUserPassword'])->name('admin.users.reset_password');
    Route::post('/admin/users/{managedUser}/revoke-sessions', [AdminController::class, 'revokeSessions'])->name('admin.users.revoke_sessions');
    Route::delete('/admin/users/{managedUser}', [AdminController::class, 'destroyUser'])->name('admin.users.destroy');
    Route::post('/admin/templates/{template}/toggle', [AdminController::class, 'toggleTemplate'])->name('admin.templates.toggle');
    Route::post('/admin/backups', [AdminController::class, 'createBackup'])->name('admin.backups.store');
    Route::get('/admin/backups/{filename}/download', [AdminController::class, 'downloadBackup'])->name('admin.backups.download');
    Route::delete('/admin/backups/{filename}', [AdminController::class, 'deleteBackup'])->name('admin.backups.destroy');

    // Chatbot knowledge base (IT Admin; spec 17)
    Route::post('/admin/chatbot-knowledge', [AdminController::class, 'storeKnowledge'])->name('admin.chatbot_knowledge.store');
    Route::post('/admin/chatbot-knowledge/match', [AdminController::class, 'matchKnowledge'])->name('admin.chatbot_knowledge.match');
    Route::put('/admin/chatbot-knowledge/{knowledge}', [AdminController::class, 'updateKnowledge'])->name('admin.chatbot_knowledge.update');
    Route::delete('/admin/chatbot-knowledge/{knowledge}', [AdminController::class, 'destroyKnowledge'])->name('admin.chatbot_knowledge.destroy');
    Route::post('/admin/chatbot/test', [ChatbotController::class, 'adminTest'])->middleware('throttle:chatbot')->name('admin.chatbot.test');
    Route::post('/admin/chatbot/check-ai', [ChatbotController::class, 'adminCheckAi'])->name('admin.chatbot.check_ai');
    Route::post('/admin/chatbot/toggle', [ChatbotController::class, 'adminToggle'])->name('admin.chatbot.toggle');

    // AI Chatbot Assistant (Read-Only, RBAC-Scoped, Rate-Limited)
    Route::post('/chatbot/ask', [ChatbotController::class, 'ask'])->middleware('throttle:chatbot')->name('chatbot.ask');
    Route::post('/chatbot/reset', [ChatbotController::class, 'reset'])->name('chatbot.reset');
    Route::post('/chatbot/feedback', [ChatbotController::class, 'feedback'])->middleware('throttle:chatbot')->name('chatbot.feedback');
});
