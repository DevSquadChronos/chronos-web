<?php

declare(strict_types = 1);

const TD_AC_CONNECT    = 'tests/Feature/TimeDoctor/TimeDoctorConnectTest.php';
const TD_AC_CONNECTION = 'tests/Feature/TimeDoctor/TimeDoctorConnectionTest.php';
const TD_AC_SERVICE    = 'tests/Feature/TimeDoctor/TimeDoctorServiceTest.php';
const TD_AC_START      = 'tests/Feature/TimeDoctor/TimeDoctorImportStartTest.php';
const TD_AC_PAGE       = 'tests/Feature/TimeDoctor/TimeDoctorImportPageTest.php';
const TD_AC_USERS      = 'tests/Feature/TimeDoctor/TimeDoctorImportUsersTest.php';
const TD_AC_PROJECTS   = 'tests/Feature/TimeDoctor/TimeDoctorImportProjectsTest.php';
const TD_AC_TASKS      = 'tests/Feature/TimeDoctor/TimeDoctorImportTasksTest.php';
const TD_AC_MEMBERS    = 'tests/Feature/TimeDoctor/TimeDoctorImportMembershipsTest.php';
const TD_AC_WORKLOGS   = 'tests/Feature/TimeDoctor/TimeDoctorImportWorklogsTest.php';
const TD_AC_WINDOWS    = 'tests/Feature/TimeDoctor/TimeDoctorImportWorklogWindowsTest.php';
const TD_AC_RUN        = 'tests/Feature/TimeDoctor/TimeDoctorImportRunTest.php';
const TD_AC_IDEMPOTENT = 'tests/Feature/TimeDoctor/TimeDoctorImportIdempotencyTest.php';
const TD_AC_ISOLATION  = 'tests/Feature/TimeDoctor/TimeDoctorImportIsolationTest.php';
const TD_AC_DISCONNECT = 'tests/Feature/TimeDoctor/TimeDoctorDisconnectTest.php';
const TD_AC_API        = 'tests/Feature/TimeDoctor/TimeDoctorExternalApiTest.php';

describe('DTT-246 acceptance criteria', function () {
    it('is covered by a named test', function (array $tests) {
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
            [TD_AC_CONNECTION, 'credentials are stored encrypted and never serialized'],
        ]],
        '03 connect refused for 2FA, not company admin or owner, wrong password' => [[
            [TD_AC_CONNECT, 'connect failures show a clear error and save nothing'],
            [TD_AC_CONNECT, 'a company the account does not administer is refused'],
            [TD_AC_SERVICE, 'throws when two-factor is needed'],
            [TD_AC_SERVICE, 'throws invalid credentials on wrong password'],
        ]],
        '04 permissions: non owner or admin is denied connect and import' => [[
            [TD_AC_CONNECT, 'members without owner or admin role are forbidden'],
            [TD_AC_START, 'members without owner or admin role are forbidden'],
            [TD_AC_PAGE, 'admins can view the page and members cannot'],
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
            [TD_AC_SERVICE, 'parses worklog rows from data[0] keeping names exactly'],
            [TD_AC_API, 'imported projects are readable with archived ones and exact names'],
        ]],
        '10 membership from logged time' => [[
            [TD_AC_MEMBERS, 'users become members of the projects they have imported time on'],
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
            [TD_AC_START, 'start date is optional and means full history'],
        ]],
        '17 large history: per-user 7-day windows, resumable' => [[
            [TD_AC_WINDOWS, 'two years of fifty users fan out into one request per user and week'],
            [TD_AC_WINDOWS, 'a resumed import fetches only windows that are not done'],
            [TD_AC_API, 'history older than 45 days is read in sliced windows and a wider window is rejected'],
        ]],
        '18 progress and summary' => [[
            [TD_AC_PAGE, 'a running import exposes progress and live counters'],
            [TD_AC_PAGE, 'a completed import exposes the per entity summary in phase order with notes'],
        ]],
        '19 partial failure' => [[
            [TD_AC_WINDOWS, 'one user failing does not stop the others and is listed'],
            [TD_AC_USERS, 'one failing user is listed and the import continues'],
        ]],
        '20 rate limit 429 retry' => [[
            [TD_AC_SERVICE, 'makes a single attempt and throws a retryable exception honouring Retry-After on 429'],
            [TD_AC_RUN, 'a long rate limit releases the job with the retry delay'],
            [TD_AC_WINDOWS, 'a rate limit releases the window job and a later run imports it'],
        ]],
        '21 read through the External API' => [[
            [TD_AC_API, 'imported users are readable with deactivated ones flagged'],
            [TD_AC_API, 'imported projects are readable with archived ones and exact names'],
            [TD_AC_API, 'imported tasks are readable with project, exact title and a real updated_at'],
            [TD_AC_API, 'imported time entries are readable with user, project, task, UTC times and manual note'],
        ]],
        '22 disconnect or finish clears credentials and keeps data' => [[
            [TD_AC_RUN, 'an import with an empty company completes and clears credentials'],
            [TD_AC_DISCONNECT, 'an owner disconnects and imported data stays'],
            [TD_AC_API, 'finishing clears stored credentials and disconnecting keeps all data readable'],
        ]],
        '23 organization scope' => [[
            [TD_AC_ISOLATION, 'two organizations import only their own company'],
            [TD_AC_ISOLATION, 'two organizations import only their own worklogs, adjustments and memberships'],
            [TD_AC_API, 'each organization key sees only its own imported data'],
        ]],
    ]);

    it('lists exactly 23 criteria', function () {
        $source = (string) file_get_contents(__FILE__);

        expect(preg_match_all("/^        '\d\d /m", $source))->toBe(23);
    });
});
