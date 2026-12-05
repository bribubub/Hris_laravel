<?php

use App\Http\Controllers\AccessControl\AccessControlController;
use App\Http\Controllers\Attendance\AttendanceController;
use App\Http\Controllers\Attendance\ScheduleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employees\EmployeeController;
use App\Http\Controllers\Employees\EmployeeLifecycleController;
use App\Http\Controllers\Employees\EmployeeProfileController;
use App\Http\Controllers\Files\PrivateFileController;
use App\Http\Controllers\MasterData\MasterDataController;
use App\Http\Controllers\Operations\OperationsController;
use App\Http\Controllers\Operations\PortalController;
use App\Http\Controllers\Organization\OrganizationController;
use App\Http\Controllers\Payroll\PayrollController;
use App\Http\Controllers\Performance\PerformanceController;
use App\Http\Controllers\Requests\RequestHubController;
use App\Http\Controllers\System\SystemHubController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active.user'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/password/change', [PasswordChangeController::class, 'edit'])
        ->name('password.change');
    Route::put('/password/change', [PasswordChangeController::class, 'update'])
        ->middleware('throttle:10,5')
        ->name('password.change.update');

    Route::middleware('password.changed')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');

        // Modul 1: Master Referensi & Lookup Data
        Route::prefix('master-data')->name('master-data.')->group(function (): void {
            Route::get('/', [MasterDataController::class, 'index'])
                ->middleware('permission:master.view')
                ->name('index');

            Route::middleware('permission:master.manage')->group(function (): void {
                Route::post('/lookups', [MasterDataController::class, 'storeLookup'])->name('lookups.store');
                Route::patch('/lookups/{lookupValue}/toggle', [MasterDataController::class, 'toggleLookup'])->name('lookups.toggle');
                Route::post('/banks', [MasterDataController::class, 'storeBank'])->name('banks.store');
                Route::patch('/banks/{bank}/toggle', [MasterDataController::class, 'toggleBank'])->name('banks.toggle');
                Route::post('/provinces', [MasterDataController::class, 'storeProvince'])->name('provinces.store');
                Route::post('/cities', [MasterDataController::class, 'storeCity'])->name('cities.store');
                Route::post('/document-types', [MasterDataController::class, 'storeDocumentType'])->name('document-types.store');
                Route::patch('/document-types/{documentType}/toggle', [MasterDataController::class, 'toggleDocumentType'])->name('document-types.toggle');
                Route::post('/asset-categories', [MasterDataController::class, 'storeAssetCategory'])->name('asset-categories.store');
                Route::patch('/asset-categories/{assetCategory}/toggle', [MasterDataController::class, 'toggleAssetCategory'])->name('asset-categories.toggle');
            });
        });

        // Modul 2: Access Control / RBAC
        Route::prefix('access-control')->name('access-control.')->group(function (): void {
            Route::get('/', [AccessControlController::class, 'index'])
                ->middleware('permission:rbac.view')
                ->name('index');

            Route::middleware('permission:rbac.manage')->group(function (): void {
                Route::post('/users', [AccessControlController::class, 'storeUser'])->name('users.store');
                Route::patch('/users/{user}/status', [AccessControlController::class, 'updateUserStatus'])->name('users.status');
                Route::post('/users/{user}/roles', [AccessControlController::class, 'assignRole'])->name('users.roles.store');
                Route::delete('/user-roles/{userRole}', [AccessControlController::class, 'revokeRole'])->name('users.roles.destroy');
                Route::post('/roles', [AccessControlController::class, 'storeRole'])->name('roles.store');
                Route::put('/roles/{role}/permissions', [AccessControlController::class, 'syncRolePermissions'])->name('roles.permissions.sync');
            });
        });

        // Modul 3: Organization (Multi-Company, Branches, GPS Office, Departments, Job Levels, Positions)
        Route::prefix('organization')->name('organization.')->group(function (): void {
            Route::get('/', [OrganizationController::class, 'index'])
                ->middleware('permission:org.view')
                ->name('index');

            Route::get('/companies/{company}/npwp', [OrganizationController::class, 'revealCompanyNpwp'])
                ->middleware('permission:employee.pii.view')
                ->name('companies.npwp');

            Route::middleware('permission:org.manage')->group(function (): void {
                Route::post('/companies', [OrganizationController::class, 'storeCompany'])->name('companies.store');
                Route::put('/companies/{company}', [OrganizationController::class, 'updateCompany'])->name('companies.update');
                Route::post('/branches', [OrganizationController::class, 'storeBranch'])->name('branches.store');
                Route::delete('/branches/{branch}', [OrganizationController::class, 'destroyBranch'])->name('branches.destroy');
                Route::post('/office-locations', [OrganizationController::class, 'storeOfficeLocation'])->name('office-locations.store');
                Route::delete('/office-locations/{officeLocation}', [OrganizationController::class, 'destroyOfficeLocation'])->name('office-locations.destroy');
                Route::post('/departments', [OrganizationController::class, 'storeDepartment'])->name('departments.store');
                Route::delete('/departments/{department}', [OrganizationController::class, 'destroyDepartment'])->name('departments.destroy');
                Route::post('/job-levels', [OrganizationController::class, 'storeJobLevel'])->name('job-levels.store');
                Route::post('/positions', [OrganizationController::class, 'storePosition'])->name('positions.store');
                Route::delete('/positions/{position}', [OrganizationController::class, 'destroyPosition'])->name('positions.destroy');
            });
        });

        // Private Storage File Downloads (UU PDP — never served from public/)
        Route::get('/files/{file}/download', [PrivateFileController::class, 'download'])
            ->middleware('permission:employee.view')
            ->name('files.download');

        // Modul 4: Core Employee, Identity & Lifecycle (Rehire, Assignments, Contracts, SP, Tax/BPJS/Bank)
        Route::prefix('employees')->name('employees.')->group(function (): void {
            Route::get('/', [EmployeeController::class, 'index'])
                ->middleware('permission:employee.view')
                ->name('index');
            Route::get('/{employee}', [EmployeeController::class, 'show'])
                ->middleware('permission:employee.view')
                ->name('show');

            Route::get('/{employee}/pii/{field}/{recordId?}', [EmployeeController::class, 'revealPii'])
                ->middleware('permission:employee.pii.view')
                ->name('pii.reveal');

            Route::middleware('permission:employee.manage')->group(function (): void {
                Route::post('/', [EmployeeController::class, 'store'])->name('store');
                Route::post('/{employee}/profile', [EmployeeController::class, 'update'])->name('update');

                // Lifecycle (employment_period_id)
                Route::post('/{employee}/rehire', [EmployeeLifecycleController::class, 'rehire'])->name('rehire');
                Route::patch('/periods/{period}/end', [EmployeeLifecycleController::class, 'endPeriod'])->name('periods.end');
                Route::post('/periods/{period}/assignments', [EmployeeLifecycleController::class, 'storeAssignment'])->name('periods.assignments.store');
                Route::post('/periods/{period}/contracts', [EmployeeLifecycleController::class, 'storeContract'])->name('periods.contracts.store');
                Route::post('/periods/{period}/disciplinary', [EmployeeLifecycleController::class, 'storeDisciplinary'])->name('periods.disciplinary.store');

                // Identity Sub-Records (employee_id)
                Route::post('/{employee}/contacts', [EmployeeProfileController::class, 'storeContact'])->name('contacts.store');
                Route::delete('/contacts/{contact}', [EmployeeProfileController::class, 'destroyContact'])->name('contacts.destroy');
                Route::post('/{employee}/addresses', [EmployeeProfileController::class, 'storeAddress'])->name('addresses.store');
                Route::delete('/addresses/{address}', [EmployeeProfileController::class, 'destroyAddress'])->name('addresses.destroy');
                Route::post('/{employee}/families', [EmployeeProfileController::class, 'storeFamily'])->name('families.store');
                Route::delete('/families/{family}', [EmployeeProfileController::class, 'destroyFamily'])->name('families.destroy');
                Route::post('/{employee}/documents', [EmployeeProfileController::class, 'storeDocument'])->name('documents.store');
                Route::patch('/documents/{document}/verify', [EmployeeProfileController::class, 'verifyDocument'])->name('documents.verify');
                Route::delete('/documents/{document}', [EmployeeProfileController::class, 'destroyDocument'])->name('documents.destroy');
                Route::post('/{employee}/education', [EmployeeProfileController::class, 'storeEducation'])->name('education.store');
                Route::delete('/education/{education}', [EmployeeProfileController::class, 'destroyEducation'])->name('education.destroy');
                Route::post('/{employee}/work-experiences', [EmployeeProfileController::class, 'storeWorkExperience'])->name('work-experiences.store');
                Route::delete('/work-experiences/{experience}', [EmployeeProfileController::class, 'destroyWorkExperience'])->name('work-experiences.destroy');
                Route::post('/{employee}/certifications', [EmployeeProfileController::class, 'storeCertification'])->name('certifications.store');
                Route::delete('/certifications/{certification}', [EmployeeProfileController::class, 'destroyCertification'])->name('certifications.destroy');
                Route::post('/{employee}/tax-profiles', [EmployeeProfileController::class, 'storeTaxProfile'])->name('tax-profiles.store');
                Route::post('/{employee}/bpjs', [EmployeeProfileController::class, 'storeBpjs'])->name('bpjs.store');
                Route::post('/{employee}/bank-accounts', [EmployeeProfileController::class, 'storeBankAccount'])->name('bank-accounts.store');
                Route::delete('/bank-accounts/{bankAccount}', [EmployeeProfileController::class, 'destroyBankAccount'])->name('bank-accounts.destroy');
            });
        });

        // Modul 5: Attendance (GPS/Selfie), Shifts, Rosters & Holidays
        Route::prefix('attendance')->name('attendance.')->group(function (): void {
            Route::get('/', [AttendanceController::class, 'index'])
                ->middleware('permission:attendance.clock')
                ->name('index');

            Route::middleware('permission:attendance.clock')->group(function (): void {
                Route::post('/clock-in', [AttendanceController::class, 'clockIn'])->name('clock-in');
                Route::post('/{attendance}/clock-out', [AttendanceController::class, 'clockOut'])->name('clock-out');
            });

            Route::middleware('permission:attendance.manage')->group(function (): void {
                Route::post('/manual', [AttendanceController::class, 'storeManual'])->name('manual.store');
                Route::patch('/{attendance}/adjust', [AttendanceController::class, 'adjust'])->name('adjust');
                Route::patch('/{attendance}/approve', [AttendanceController::class, 'approve'])->name('approve');
                Route::patch('/flags/{flag}/resolve', [AttendanceController::class, 'resolveFlag'])->name('flags.resolve');

                Route::post('/work-systems', [ScheduleController::class, 'storeWorkSystem'])->name('work-systems.store');
                Route::post('/shifts', [ScheduleController::class, 'storeShift'])->name('shifts.store');
                Route::post('/employee-shifts', [ScheduleController::class, 'assignEmployeeShift'])->name('employee-shifts.store');
                Route::post('/rosters', [ScheduleController::class, 'storeRoster'])->name('rosters.store');
                Route::delete('/rosters/{roster}', [ScheduleController::class, 'destroyRoster'])->name('rosters.destroy');
                Route::post('/holidays', [ScheduleController::class, 'storeHoliday'])->name('holidays.store');
                Route::delete('/holidays/{holiday}', [ScheduleController::class, 'destroyHoliday'])->name('holidays.destroy');
            });
        });

        // Modul 6, 7 & 8: Unified Requests, Leave/Hourly Leave FIFO, Overtime PP 35/2021, Reimbursement & Business Trips
        Route::prefix('requests')->name('requests.')->group(function (): void {
            Route::get('/', [RequestHubController::class, 'index'])
                ->middleware('permission:request.submit')
                ->name('index');

            Route::middleware('permission:request.submit')->group(function (): void {
                Route::post('/leave', [RequestHubController::class, 'storeLeave'])->name('leave.store');
                Route::post('/overtime', [RequestHubController::class, 'storeOvertime'])->name('overtime.store');
                Route::post('/attendance-correction', [RequestHubController::class, 'storeAttendanceCorrection'])->name('attendance-correction.store');
                Route::post('/wfh', [RequestHubController::class, 'storeWfh'])->name('wfh.store');
                Route::post('/shift-change', [RequestHubController::class, 'storeShiftChange'])->name('shift-change.store');
                Route::post('/reimbursement', [RequestHubController::class, 'storeReimbursement'])->name('reimbursement.store');
                Route::post('/business-trip', [RequestHubController::class, 'storeBusinessTrip'])->name('business-trip.store');
                Route::post('/{hrRequest}/comments', [RequestHubController::class, 'comment'])->name('comments.store');
            });

            Route::patch('/{hrRequest}/decide', [RequestHubController::class, 'decide'])
                ->middleware('permission:request.approve')
                ->name('decide');

            Route::post('/leave-balances', [RequestHubController::class, 'allocateLeaveBalance'])
                ->middleware('permission:leave.manage')
                ->name('leave-balances.allocate');

            Route::post('/reimbursement-balances', [RequestHubController::class, 'allocateReimbursementBalance'])
                ->middleware('permission:reimbursement.manage')
                ->name('reimbursement-balances.allocate');
        });

        // Modul 9: Payroll Multi-Batch, Salary Packages, Loans, BPJS 5-Tier, PPh 21 TER & 1721-A1, Payment Batches
        Route::prefix('payroll')->name('payroll.')->group(function (): void {
            Route::get('/', [PayrollController::class, 'index'])
                ->middleware('permission:salary.view')
                ->name('index');

            Route::middleware('permission:payroll.manage')->group(function (): void {
                Route::post('/salary-packages', [PayrollController::class, 'storeSalaryPackage'])->name('salary-packages.store');
                Route::post('/periods', [PayrollController::class, 'storePeriod'])->name('periods.store');
                Route::post('/runs', [PayrollController::class, 'storeRun'])->name('runs.store');
                Route::post('/adjustments', [PayrollController::class, 'storeAdjustment'])->name('adjustments.store');
                Route::post('/runs/{payrollRun}/calculate', [PayrollController::class, 'calculateRun'])->name('runs.calculate');
                Route::post('/runs/{payrollRun}/payment-batch', [PayrollController::class, 'generatePaymentBatch'])->name('runs.payment-batch');
                Route::post('/annual-tax', [PayrollController::class, 'generateAnnualTax'])->name('annual-tax.generate');
                Route::post('/bpjs-rates', [PayrollController::class, 'storeBpjsRate'])->name('bpjs-rates.store');
            });

            Route::get('/runs/{payrollRun}/bpjs-export', [PayrollController::class, 'exportBpjsCsv'])
                ->middleware('permission:salary.view')
                ->name('runs.bpjs-export');

            Route::post('/runs/{payrollRun}/finalize', [PayrollController::class, 'finalizeRun'])
                ->middleware('permission:payroll.finalize')
                ->name('runs.finalize');

            Route::post('/loans', [PayrollController::class, 'storeLoan'])
                ->middleware('permission:loan.manage')
                ->name('loans.store');
        });

        // Modul 10A: Company Assets, BAST, Lifecycle Checklists, Offboarding/Final Settlement & Training/Bonds
        Route::prefix('operations')->name('operations.')->group(function (): void {
            Route::get('/', [OperationsController::class, 'index'])
                ->middleware('permission:asset.view|training.view|termination.process')
                ->name('index');

            Route::middleware('permission:asset.manage')->group(function (): void {
                Route::post('/assets', [OperationsController::class, 'storeAsset'])->name('assets.store');
                Route::post('/assets/{companyAsset}/assign', [OperationsController::class, 'assignAsset'])->name('assets.assign');
                Route::post('/asset-assignments/{assetAssignment}/return', [OperationsController::class, 'returnAsset'])->name('assets.return');
            });

            Route::middleware('permission:termination.process|employee.manage')->group(function (): void {
                Route::post('/checklist-templates', [OperationsController::class, 'storeChecklistTemplate'])->name('checklist-templates.store');
                Route::post('/employee-checklists/instantiate', [OperationsController::class, 'instantiateEmployeeChecklist'])->name('employee-checklists.instantiate');
                Route::patch('/employee-checklists/{employeeChecklist}', [OperationsController::class, 'updateChecklistStatus'])->name('employee-checklists.update');
            });

            Route::middleware('permission:termination.process')->group(function (): void {
                Route::post('/terminations', [OperationsController::class, 'storeTermination'])->name('terminations.store');
                Route::patch('/terminations/{termination}/clearance', [OperationsController::class, 'finalizeClearance'])->name('terminations.clearance');
                Route::post('/terminations/{termination}/settlement', [OperationsController::class, 'calculateSettlement'])->name('terminations.settlement');
                Route::post('/final-settlements/{finalSettlement}/approve', [OperationsController::class, 'approveSettlement'])->name('final-settlements.approve');
            });

            Route::middleware('permission:training.manage')->group(function (): void {
                Route::post('/trainings', [OperationsController::class, 'storeTraining'])->name('trainings.store');
                Route::post('/trainings/{training}/enroll', [OperationsController::class, 'enrollTraining'])->name('trainings.enroll');
                Route::post('/training-enrollments/{trainingEnrollment}/result', [OperationsController::class, 'completeEnrollment'])->name('training-enrollments.result');
                Route::patch('/training-bonds/{trainingBond}/status', [OperationsController::class, 'updateBondStatus'])->name('training-bonds.status');
            });
        });

        // Modul 10B: Portal Pengumuman, Memo & Kebijakan Perusahaan (Read & Acknowledge)
        Route::prefix('portal')->name('portal.')->group(function (): void {
            Route::get('/', [PortalController::class, 'index'])
                ->middleware('permission:portal.view|announcement.manage')
                ->name('index');

            Route::post('/announcements/{announcement}/acknowledge', [PortalController::class, 'acknowledge'])
                ->middleware('permission:portal.view|announcement.manage')
                ->name('announcements.acknowledge');

            Route::get('/announcements/{announcement}/download', [PortalController::class, 'downloadAttachment'])
                ->middleware('permission:portal.view|announcement.manage')
                ->name('announcements.download');

            Route::middleware('permission:announcement.manage')->group(function (): void {
                Route::post('/announcements', [PortalController::class, 'store'])->name('announcements.store');
                Route::delete('/announcements/{announcement}', [PortalController::class, 'destroy'])->name('announcements.destroy');
            });
        });

        // Modul 11: KPI, Rating Scales, Template Bobot 100%, Target Overrides & Probation Appraisal
        Route::prefix('performance')->name('performance.')->group(function (): void {
            Route::get('/', [PerformanceController::class, 'index'])
                ->middleware('permission:kpi.view|kpi.manage|appraisal.review')
                ->name('index');

            Route::middleware('permission:kpi.manage')->group(function (): void {
                Route::post('/review-cycles', [PerformanceController::class, 'storeReviewCycle'])->name('review-cycles.store');
                Route::patch('/review-cycles/{reviewCycle}/status', [PerformanceController::class, 'updateReviewCycleStatus'])->name('review-cycles.status');
                Route::post('/rating-scales', [PerformanceController::class, 'storeRatingScale'])->name('rating-scales.store');
                Route::post('/kpi-definitions', [PerformanceController::class, 'storeKpiDefinition'])->name('kpi-definitions.store');
                Route::post('/kpi-templates', [PerformanceController::class, 'storeKpiTemplate'])->name('kpi-templates.store');
                Route::post('/kpi-templates/{kpiTemplate}/items', [PerformanceController::class, 'storeKpiTemplateItem'])->name('kpi-templates.items.store');
                Route::delete('/kpi-template-items/{kpiTemplateItem}', [PerformanceController::class, 'destroyKpiTemplateItem'])->name('kpi-template-items.destroy');
                Route::patch('/kpi-templates/{kpiTemplate}/activate', [PerformanceController::class, 'activateKpiTemplate'])->name('kpi-templates.activate');
                Route::post('/kpi-template-items/{kpiTemplateItem}/overrides', [PerformanceController::class, 'storeTargetOverride'])->name('kpi-template-items.overrides.store');
            });

            Route::middleware('permission:appraisal.review|kpi.manage')->group(function (): void {
                Route::post('/appraisals', [PerformanceController::class, 'storeAppraisal'])->name('appraisals.store');
                Route::patch('/kpis/{kpi}/score', [PerformanceController::class, 'scoreKpi'])->name('kpis.score');
                Route::patch('/appraisals/{appraisal}/finalize', [PerformanceController::class, 'finalizeAppraisal'])->name('appraisals.finalize');
            });

            Route::middleware('permission:kpi.view|kpi.manage|appraisal.review')->group(function (): void {
                Route::post('/kpis/{kpi}/progress', [PerformanceController::class, 'recordProgress'])->name('kpis.progress.store');
                Route::post('/appraisals/{appraisal}/acknowledge', [PerformanceController::class, 'acknowledgeAppraisal'])->name('appraisals.acknowledge');
                Route::get('/kpi-progress/{kpiProgress}/download', [PerformanceController::class, 'downloadEvidence'])->name('kpi-progress.download');
            });
        });

        // Modul 12: Document Automation, Bulk CSV Import, Notifications, Settings & Audit/Access/Login Log Center
        Route::prefix('system')->name('system.')->group(function (): void {
            Route::get('/', [SystemHubController::class, 'index'])->name('index');

            // Notifications (available to all authenticated users)
            Route::patch('/notifications/{notification}/read', [SystemHubController::class, 'markNotificationRead'])->name('notifications.read');
            Route::post('/notifications/read-all', [SystemHubController::class, 'markAllNotificationsRead'])->name('notifications.read-all');

            // Download generated document (owner or document.manage/employee.view)
            Route::get('/documents/{generatedDocument}/download', [SystemHubController::class, 'downloadDocument'])->name('documents.download');

            Route::middleware('permission:document.manage')->group(function (): void {
                Route::post('/document-templates', [SystemHubController::class, 'storeTemplate'])->name('document-templates.store');
                Route::post('/documents/generate', [SystemHubController::class, 'generateDocument'])->name('documents.generate');
            });

            Route::post('/imports', [SystemHubController::class, 'runImport'])
                ->middleware('permission:import.manage')
                ->name('imports.run');

            Route::middleware('permission:settings.manage')->group(function (): void {
                Route::post('/settings', [SystemHubController::class, 'upsertSetting'])->name('settings.upsert');
                Route::post('/notifications/send', [SystemHubController::class, 'sendNotification'])->name('notifications.send');
            });
        });
    });
});
