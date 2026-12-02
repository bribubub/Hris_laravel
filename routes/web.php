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
use App\Http\Controllers\Organization\OrganizationController;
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
    });
});
