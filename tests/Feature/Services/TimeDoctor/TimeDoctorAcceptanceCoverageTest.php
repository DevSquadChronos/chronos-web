<?php

declare(strict_types = 1);

const TD_AC_CONNECT    = 'tests/Feature/Services/TimeDoctor/Actions/Connection/TimeDoctorConnectTest.php';
const TD_AC_WORKLOG_EP = 'tests/Feature/Services/TimeDoctor/Endpoints/TimeDoctorWorklogsEndpointTest.php';
const TD_AC_START      = 'tests/Feature/Services/TimeDoctor/Actions/Import/TimeDoctorImportStartTest.php';
const TD_AC_USERS      = 'tests/Feature/Services/TimeDoctor/Jobs/TimeDoctorImportUsersTest.php';
const TD_AC_PROJECTS   = 'tests/Feature/Services/TimeDoctor/Jobs/TimeDoctorImportProjectsTest.php';
const TD_AC_TASKS      = 'tests/Feature/Services/TimeDoctor/Jobs/TimeDoctorImportTasksTest.php';
const TD_AC_PROGRESS   = 'tests/Feature/Services/TimeDoctor/TimeDoctorImportProgressTest.php';
const TD_AC_WORKLOGS   = 'tests/Feature/Services/TimeDoctor/Jobs/TimeDoctorImportWorklogsTest.php';
const TD_AC_WINDOWS    = 'tests/Feature/Services/TimeDoctor/Jobs/TimeDoctorImportWorklogWindowsTest.php';
const TD_AC_RUN        = 'tests/Feature/Services/TimeDoctor/Jobs/TimeDoctorImportRunTest.php';
const TD_AC_IDEMPOTENT = 'tests/Feature/Services/TimeDoctor/Actions/Import/TimeDoctorImportIdempotencyTest.php';
const TD_AC_ISOLATION  = 'tests/Feature/Services/TimeDoctor/Actions/Import/TimeDoctorImportIsolationTest.php';
const TD_AC_DISCONNECT = 'tests/Feature/Services/TimeDoctor/Actions/Connection/TimeDoctorDisconnectTest.php';
const TD_AC_API        = 'tests/Feature/Services/TimeDoctor/TimeDoctorExternalApiTest.php';

describe('DTT-246 acceptance criteria', function (): void {
    it('is covered by a named test', function (array $tests): void {
        foreach ($tests as [$file, $name]) {
            $source = (string) file_get_contents(base_path($file));

            expect(str_contains($source, "test('{$name}'") || str_contains($source, "it('{$name}'"))
                ->toBeTrue("{$file} has no test named \"{$name}\"");
        }
    })->with([
        '01 connect with a single company or pick among several' => [[
            [TD_AC_CONNECT, 'an owner connects with a single eligible company and credentials are stored encrypted'],
            [TD_AC_CONNECT, 'several eligible companies ask for a pick and save only after the choice'],
        ]],
        '02 credentials are stored encrypted' => [[
            [TD_AC_CONNECT, 'an owner connects with a single eligible company and credentials are stored encrypted'],
        ]],
        '03 connect refused for 2FA, not company admin or owner, wrong password' => [[
            [TD_AC_CONNECT, 'connect failures show a clear error and save nothing'],
            [TD_AC_CONNECT, 'a company the account does not administer is refused'],
        ]],
        '04 permissions: non owner or admin is denied connect and import' => [[
            [TD_AC_CONNECT, 'members without owner or admin role are forbidden'],
            [TD_AC_START, 'members without owner or admin role are forbidden'],
        ]],
        '05 users: active, archived deactivated, no email skipped and listed' => [[
            [TD_AC_USERS, 'active users are created as members and inactive or deleted ones are deactivated'],
            [TD_AC_USERS, 'a user without email is skipped and listed'],
        ]],
        '06 member match by email: reuse, new invited without email sent' => [[
            [TD_AC_USERS, 'an existing member is matched by email ignoring case and a new user is created beside them'],
            [TD_AC_USERS, 'a global user from another organization is attached, not duplicated'],
        ]],
        '07 projects: active and archived, same name reused' => [[
            [TD_AC_PROJECTS, 'active and archived projects are created with exact names'],
            [TD_AC_PROJECTS, 'an existing project with the same name is reused and linked'],
        ]],
        '08 tasks: in project, archived, no project skipped and listed' => [[
            [TD_AC_TASKS, 'tasks are created in their imported project with exact titles'],
            [TD_AC_TASKS, 'tasks without a project or with an unknown project are skipped and listed'],
            [TD_AC_API, 'imported tasks are readable with project, exact title and a real updated_at'],
        ]],
        '09 exact names' => [[
            [TD_AC_PROJECTS, 'active and archived projects are created with exact names'],
            [TD_AC_TASKS, 'tasks are created in their imported project with exact titles'],
            [TD_AC_WORKLOG_EP, 'parses worklog rows from data[0] keeping names exactly'],
            [TD_AC_API, 'imported projects are readable with archived ones and exact names'],
        ]],
        '10 membership from logged time' => [[
            [TD_AC_WORKLOGS, 'users become members of the projects they have imported time on and a re-run adds nothing'],
            [TD_AC_API, 'project members are derived from imported logged time'],
        ]],
        '11 time entries in UTC, running not imported' => [[
            [TD_AC_WORKLOGS, 'finished entries are imported in UTC linked to project and task and a running one is not'],
        ]],
        '12 entries without task or project' => [[
            [TD_AC_WORKLOGS, 'entries without a task or project are imported unlinked and a project without task keeps the project'],
        ]],
        '13 manual reason as note' => [[
            [TD_AC_WORKLOGS, 'a manual reason becomes an adjustment authored by the importing admin'],
            [TD_AC_API, 'imported time entries are readable with user, project, task, UTC times and manual note'],
        ]],
        '14 idempotent re-run' => [[
            [TD_AC_IDEMPOTENT, 'a second import over the same data creates nothing'],
            [TD_AC_WORKLOGS, 're-running creates nothing new and updates changed values'],
            [TD_AC_API, 'importing twice leaves the API output identical and creates no duplicates'],
        ]],
        '15 overlap: Chronos entry wins, TD entry listed as skipped' => [[
            [TD_AC_WORKLOGS, 'an overlap keeps the Chronos entry and lists the time doctor entry as skipped'],
        ]],
        '16 date range' => [[
            [TD_AC_WINDOWS, 'windows begin at the chosen start date'],
            [TD_AC_START, 'start date is optional and means the last year'],
        ]],
        '17 large history: per-user 7-day windows, re-runnable, progress from the batch' => [[
            [TD_AC_WINDOWS, 'a multi-week history fans out into one request per user and week and the batch total grows'],
            [TD_AC_WINDOWS, 'a rate limit is retried with a backoff and listed, and a later run imports that window'],
            [TD_AC_PROGRESS, 'a running import shows the batch progress'],
            [TD_AC_PROGRESS, 'a finished import shows the saved summary with skipped items capped and counted'],
            [TD_AC_API, 'history older than 45 days is read in sliced windows and a wider window is rejected'],
        ]],
        '19 partial failure' => [[
            [TD_AC_WINDOWS, 'one user failing does not stop the others and is listed'],
            [TD_AC_USERS, 'one failing user is listed and the import continues'],
            [TD_AC_PROGRESS, 'a partial failure shows finished with failures and lists the failed items'],
        ]],
        '20 rate limit 429 retried with backoff, then listed' => [[
            [TD_AC_RUN, 'a rate limit is retried with a backoff and then listed as failed while the batch still finishes'],
            [TD_AC_WINDOWS, 'a rate limit is retried with a backoff and listed, and a later run imports that window'],
        ]],
        '21 read through the External API' => [[
            [TD_AC_API, 'imported users are readable with deactivated ones flagged'],
            [TD_AC_API, 'imported projects are readable with archived ones and exact names'],
            [TD_AC_API, 'imported tasks are readable with project, exact title and a real updated_at'],
            [TD_AC_API, 'imported time entries are readable with user, project, task, UTC times and manual note'],
        ]],
        '22 disconnect or finish keeps data' => [[
            [TD_AC_RUN, 'an import with an empty company finishes with a summary and keeps credentials'],
            [TD_AC_DISCONNECT, 'an owner disconnects and imported data stays'],
            [TD_AC_API, 'finishing keeps stored credentials and disconnecting keeps all data readable'],
        ]],
        '23 organization scope' => [[
            [TD_AC_ISOLATION, 'two organizations import only their own company'],
            [TD_AC_ISOLATION, 'two organizations import only their own worklogs, adjustments and memberships'],
            [TD_AC_API, 'each organization key sees only its own imported data'],
        ]],
    ]);

    it('lists exactly 22 criteria', function (): void {
        $source = (string) file_get_contents(__FILE__);

        expect(preg_match_all("/^        '\d\d /m", $source))->toBe(22);
    });
});
