<?php

define('CLI_SCRIPT', true);

require_once('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/group/lib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/mod/schoollibrary/locallib.php');

\core\session\manager::set_user(get_admin());

$lockfactory = \core\lock\lock_config::get_lock_factory('mod_schoollibrary');
$lock = $lockfactory->get_lock('demo_seed', 60);
if (!$lock) {
    throw new RuntimeException('Could not acquire the School Library demo data lock.');
}

try {
    $transaction = $DB->start_delegated_transaction();
    try {
        [$courseid, $cmid] = schoollibrary_seed_demo();
    } catch (Throwable $error) {
        $transaction->rollback($error);
    }
    $transaction->allow_commit();
} finally {
    $lock->release();
}

echo "School Library demo course: {$CFG->wwwroot}/course/view.php?id={$courseid}\n";
echo "School Library loan register: {$CFG->wwwroot}/mod/schoollibrary/view.php?id={$cmid}\n";

/**
 * Create the missing parts of the demo course and its loans.
 *
 * @return array Course and activity IDs.
 */
function schoollibrary_seed_demo(): array {
    global $CFG, $DB;

    $coursekey = 'schoollibrary-demo';
    $coursename = 'Школьная библиотека — демо-курс';
    $courseshortname = 'Демо-библиотека';
    $courseid = (int)get_config('mod_schoollibrary', 'democourseid');
    $course = $courseid && $courseid != SITEID ? $DB->get_record('course', ['id' => $courseid]) : false;
    if (!$course) {
        $course = $DB->get_record('course', ['idnumber' => $coursekey]);
    }
    if (!$course) {
        $course = create_course((object)[
            'category' => core_course_category::get_default()->id,
            'idnumber' => $coursekey,
            'shortname' => $courseshortname,
            'fullname' => $coursename,
            'format' => 'topics',
            'visible' => 1,
        ]);
    } else {
        $names = ['id' => $course->id];
        if ($course->fullname === 'School Library Demo') {
            $names['fullname'] = $coursename;
        }
        if ($course->shortname === 'SCHOOLLIBRARY-DEMO') {
            $names['shortname'] = $courseshortname;
        }
        if (count($names) > 1) {
            update_course((object)$names);
        }
    }
    if ($courseid !== (int)$course->id) {
        set_config('democourseid', $course->id, 'mod_schoollibrary');
    }
    $context = context_course::instance($course->id);

    $rolekey = 'schoollibrary_librarian';
    $roleid = $DB->get_field('role', 'id', ['shortname' => $rolekey]);
    if (!$roleid) {
        $roleid = create_role(get_string('librarianrole', 'mod_schoollibrary'), $rolekey, '');
        set_role_contextlevels($roleid, [CONTEXT_COURSE]);
        assign_capability('mod/schoollibrary:manageloans', CAP_ALLOW, $roleid, context_system::instance()->id);
    }

    $manual = enrol_get_plugin('manual');
    $manualconditions = ['courseid' => $course->id, 'enrol' => 'manual'];
    $enrolment = $DB->get_record('enrol', $manualconditions);
    if (!$enrolment) {
        $manual->add_instance($course);
        $enrolment = $DB->get_record('enrol', $manualconditions, '*', MUST_EXIST);
    }
    $accounts = [
        'demo_librarian' => ['Librarian', $roleid, ENROL_USER_ACTIVE],
        'demo_manager' => ['Manager', $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST), ENROL_USER_ACTIVE],
        'demo_teacher' => ['Teacher', $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST), ENROL_USER_ACTIVE],
    ];
    $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    $accounts['demo_student_a'] = ['Student A', $studentrole, ENROL_USER_ACTIVE];
    $accounts['demo_student_b'] = ['Student B', $studentrole, ENROL_USER_ACTIVE];
    $accounts['demo_student_suspended'] = ['Student C', $studentrole, ENROL_USER_SUSPENDED];

    $userids = [];
    foreach ($accounts as $username => [$lastname, $accountrole, $status]) {
        $userid = $DB->get_field('user', 'id', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0]);
        if (!$userid) {
            $userid = user_create_user((object)[
                'username' => $username,
                'auth' => 'manual',
                'password' => 'DemoLibrary1!',
                'firstname' => 'Demo',
                'lastname' => $lastname,
                'email' => $username . '@example.test',
                'confirmed' => 1,
                'mnethostid' => $CFG->mnet_localhost_id,
                'lang' => 'ru',
            ]);
        }
        if (!$DB->record_exists('user_enrolments', ['enrolid' => $enrolment->id, 'userid' => $userid])) {
            $manual->enrol_user($enrolment, $userid, $accountrole, 0, 0, $status);
        }
        $userids[$username] = $userid;
    }

    if (!get_config('mod_schoollibrary', 'demolangconfigured')) {
        set_config('lang', 'ru');
        set_config('autolang', 0);
        $localuserids = [...array_values($userids), get_admin()->id, $CFG->siteguest];
        foreach ($localuserids as $userid) {
            user_update_user((object)['id' => $userid, 'lang' => 'ru'], false);
        }
        set_config('demolangconfigured', 1, 'mod_schoollibrary');
    }

    $groups = [
        'schoollibrary-a' => ['Группа А', 'Demo Group A', 'demo_student_a'],
        'schoollibrary-b' => ['Группа Б', 'Demo Group B', 'demo_student_b'],
        'schoollibrary-c' => ['Группа В', 'Demo Group C', 'demo_student_suspended'],
    ];
    $groupids = [];
    foreach ($groups as $groupkey => [$name, $legacyname, $username]) {
        $group = $DB->get_record('groups', ['courseid' => $course->id, 'idnumber' => $groupkey], 'id, name');
        if ($group) {
            $groupid = $group->id;
            if ($group->name === $legacyname) {
                groups_update_group((object)['id' => $groupid, 'courseid' => $course->id, 'name' => $name]);
            }
        } else {
            $groupid = groups_create_group((object)['courseid' => $course->id, 'idnumber' => $groupkey, 'name' => $name]);
        }
        if (!groups_add_member($groupid, $userids[$username])) {
            throw new RuntimeException("Could not add {$username} to {$name}.");
        }
        $groupids[$groupkey] = $groupid;
    }

    $moduleid = $DB->get_field('modules', 'id', ['name' => 'schoollibrary'], MUST_EXIST);
    $registername = 'Журнал выдач';
    $cmconditions = ['course' => $course->id, 'module' => $moduleid, 'deletioninprogress' => 0];
    $cmid = (int)get_config('mod_schoollibrary', 'democmid');
    $cm = $cmid ? $DB->get_record('course_modules', $cmconditions + ['id' => $cmid]) : false;
    if (!$cm) {
        $cm = $DB->get_record('course_modules', $cmconditions + ['idnumber' => $coursekey]);
    }
    if (!$cm) {
        $moduleinfo = add_moduleinfo((object)[
            'modulename' => 'schoollibrary',
            'module' => $moduleid,
            'cmidnumber' => $coursekey,
            'name' => $registername,
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'section' => 0,
            'visible' => 1,
        ], $course);
        $cm = $DB->get_record('course_modules', ['id' => $moduleinfo->coursemodule], '*', MUST_EXIST);
    } else if ($DB->get_field('schoollibrary', 'name', ['id' => $cm->instance], MUST_EXIST) === 'School Library Register') {
        set_coursemodule_name($cm->id, $registername);
    }
    if ($cmid !== (int)$cm->id) {
        set_config('democmid', $cm->id, 'mod_schoollibrary');
    }

    $timezone = core_date::get_server_timezone_object();
    $now = (new DateTimeImmutable(getenv('SCHOOLLIBRARY_SEED_INSTANT') ?: 'now', $timezone))->setTimezone($timezone);
    $today = $now->setTime(0, 0);
    $latestdue = new DateTimeImmutable('9999-12-31', $now->getTimezone());
    $demoloans = [
        'demoloanid' => [
            'schoollibrary-a', 'demo_student_a', 'The Wonderful Wizard of Oz', 'active', $now, null,
        ],
        'demoreturnedloanid' => [
            'schoollibrary-b', 'demo_student_b', 'The Secret Garden', 'returned', $today->modify('-7 days'), null,
        ],
        'demolostloanid' => [
            'schoollibrary-a', 'demo_student_a', 'Treasure Island', 'lost', $today->modify('-21 days'), null,
        ],
        'demooverdueloanid' => [
            'schoollibrary-b', 'demo_student_b', 'Alice in Wonderland', 'active',
            $today->modify('-21 days'), $today->modify('-1 day'),
        ],
    ];
    foreach ($demoloans as $configkey => [$groupkey, $username, $title, $status, $issue, $due]) {
        $loanid = get_config('mod_schoollibrary', $configkey);
        if ($loanid && $DB->record_exists('schoollibrary_loan', ['id' => $loanid, 'schoollibraryid' => $cm->instance])) {
            continue;
        }
        $studentid = $userids[$username];
        if (!is_enrolled($context, $studentid, '', true)) {
            throw new RuntimeException('An active enrolment is required for the demo loan.');
        }
        $librarianid = $userids['demo_librarian'];
        $loanid = $DB->insert_record('schoollibrary_loan', (object)[
            'schoollibraryid' => $cm->instance,
            'groupid' => $groupids[$groupkey],
            'studentid' => $studentid,
            'booktitle' => $title,
            'issuedate' => $issue->getTimestamp(),
            'duedate' => ($due ?? min(schoollibrary_default_due_date($issue), $latestdue))->getTimestamp(),
            'status' => $status,
            'issuedby' => $librarianid,
            'returndate' => $status === 'returned' ? $today->getTimestamp() : null,
            'returnedby' => $status === 'returned' ? $librarianid : null,
        ]);
        set_config($configkey, $loanid, 'mod_schoollibrary');
    }

    return [$course->id, $cm->id];
}
