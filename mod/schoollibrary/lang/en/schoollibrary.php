<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * English strings for School Library.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addloan'] = 'New loan';
$string['allloangroups'] = 'All groups';
$string['allloanstatuses'] = 'All statuses';
$string['applyloanfilters'] = 'Apply filters';
$string['booktitle'] = 'Book title';
$string['confirmloanlost'] = 'Mark this book as lost and close its loan?';
$string['csvambiguousemail'] = 'More than one active student in this group has this email address.';
$string['csvambiguousgroup'] = 'More than one group in this course has this exact name.';
$string['csvcomment'] = 'Comment';
$string['csvfile'] = 'CSV file';
$string['csvfiledescription'] = 'Upload a UTF-8 CSV file with fields separated by semicolons. Include the group, student_email, book and issued_on headers. The due_on and comment columns are optional. Use YYYY-MM-DD or DD.MM.YYYY for dates.';
$string['csvfixerrors'] = 'Correct these errors and upload the file again.';
$string['csvimported'] = 'Loans imported ({$a}).';
$string['csvinvalidencoding'] = 'Upload a UTF-8 text file.';
$string['csvinvalidheader'] = 'Check the CSV header for missing, unknown or repeated column names.';
$string['csvinvalidrecord'] = 'Check the field count and quotation marks in the CSV record starting on line {$a}.';
$string['csvmemorylimit'] = 'The server has insufficient memory to process this CSV. Import the loans in smaller files.';
$string['csvmissingemail'] = 'Enter the student’s email address.';
$string['csvreaderror'] = 'The file could not be read. Choose the CSV file again.';
$string['csvrowerror'] = 'Line {$a->line}, field {$a->field}. {$a->reason}';
$string['csvsaveerror'] = 'The import failed while saving. No loans were imported. Try uploading the file again.';
$string['csvunknownemail'] = 'No user enrolled in this course has this email address.';
$string['csvunknowngroup'] = 'No group in this course has this exact name.';
$string['csvwriteerror'] = 'The CSV file could not be generated. Try exporting again.';
$string['defaultduedate'] = 'Default due date —';
$string['defaultloandays'] = 'Default loan duration in days';
$string['defaultloandays_desc'] = 'Number of calendar days to add to the loan date when the due date is blank. Enter a whole number from 1 to {$a}.';
$string['duedate'] = 'Due date';
$string['duedatebeforeissue'] = 'The due date must be on or after the loan date.';
$string['editloan'] = 'Edit loan';
$string['deleteloan'] = 'Delete loan';
$string['confirmdeleteloan'] = 'Delete the loan for “{$a}”?';
$string['enablenotifications'] = 'Enable school library notifications';
$string['enablenotifications_desc'] = 'Send school library notifications to students.';
$string['eventloancreated'] = 'Book loan created';
$string['eventloanreturned'] = 'Book returned';
$string['exportloans'] = 'Export loans to CSV';
$string['importloans'] = 'Import loans from CSV';
$string['invalidduedate'] = 'Enter a valid due date.';
$string['invalidissuedate'] = 'Enter a valid loan date.';
$string['invalidloangroup'] = 'Select a group from this course.';
$string['invalidloansearch'] = 'Enter a text search query.';
$string['invalidloanstatusaction'] = 'Select a valid action for this loan.';
$string['invalidloanstatusfilter'] = 'Select a valid loan status.';
$string['invalidloanstudent'] = 'Select an active student from the chosen group.';
$string['invalidreturndate'] = 'Enter a valid return date.';
$string['issuedate'] = 'Loan date';
$string['issuedateafterreturn'] = 'The loan date must be on or before the actual return date.';
$string['librarianrole'] = 'Librarian';
$string['loanalreadyclosed'] = 'This loan is already closed.';
$string['loancomment'] = 'Comment (optional)';
$string['loancreatedbody'] = 'You borrowed “{$a}”.';
$string['loancreatedsubject'] = 'Book borrowed';
$string['loanlocktimeout'] = 'This loan is being updated. Try again.';
$string['loanmissing'] = 'This loan was not found in the register.';
$string['loanoverduebody'] = 'The return date for “{$a->booktitle}” was {$a->duedate}. Please return the book.';
$string['loanoverduesubject'] = 'Book return overdue';
$string['loanregister'] = 'Loan register';
$string['loanreminderbody'] = 'Please return “{$a->booktitle}” by {$a->duedate}.';
$string['loanremindersubject'] = 'Book return reminder';
$string['loanreturnedbody'] = 'You returned “{$a}”.';
$string['loanreturnedsubject'] = 'Book returned';
$string['manualduedate'] = 'Due date (optional)';
$string['markloanlost'] = 'Mark as lost';
$string['messageprovider:loancreated'] = 'Book loans';
$string['messageprovider:loanoverdue'] = 'Overdue book returns';
$string['messageprovider:loanreminder'] = 'Book return reminders';
$string['messageprovider:loanreturned'] = 'Book returns';
$string['missingbooktitle'] = 'Enter the book title.';
$string['modulename'] = 'School library';
$string['modulenameplural'] = 'School libraries';
$string['noavailableloanregisters'] = 'There are no loan registers you can manage in this course.';
$string['noloangroups'] = 'This course has no groups.';
$string['noloanmatches'] = 'No loans match the search and filters.';
$string['noloans'] = 'There are no loans in this register.';
$string['noloanstudents'] = 'There are no active students in this group.';
$string['pluginname'] = 'School library';
$string['privacy:export:loans'] = 'Library loans';
$string['privacy:export:role:issuer'] = 'Librarian who issued the book';
$string['privacy:export:role:receiver'] = 'Librarian who received the return';
$string['privacy:export:role:student'] = 'Student';
$string['privacy:metadata:core_message'] = 'Moodle messaging stores loan, return, reminder and overdue notifications.';
$string['privacy:metadata:schoollibrary_loan'] = 'Book loans and returns recorded in a school library activity.';
$string['privacy:metadata:schoollibrary_loan:booktitle'] = 'The title of the book.';
$string['privacy:metadata:schoollibrary_loan:comment'] = 'The comment recorded with the loan.';
$string['privacy:metadata:schoollibrary_loan:duedate'] = 'The date the book is due.';
$string['privacy:metadata:schoollibrary_loan:groupid'] = 'The course group selected for the student.';
$string['privacy:metadata:schoollibrary_loan:issuedate'] = 'The date the book was issued.';
$string['privacy:metadata:schoollibrary_loan:issuedby'] = 'The ID of the user who recorded the loan.';
$string['privacy:metadata:schoollibrary_loan:overduesent'] = 'The time the overdue notification was sent.';
$string['privacy:metadata:schoollibrary_loan:remindersent'] = 'The time the due date reminder was sent.';
$string['privacy:metadata:schoollibrary_loan:returndate'] = 'The date the book was returned.';
$string['privacy:metadata:schoollibrary_loan:returnedby'] = 'The ID of the user who recorded the return.';
$string['privacy:metadata:schoollibrary_loan:schoollibraryid'] = 'The school library activity where the loan was recorded.';
$string['privacy:metadata:schoollibrary_loan:status'] = 'The recorded status of the loan.';
$string['privacy:metadata:schoollibrary_loan:studentid'] = 'The ID of the student who borrowed the book.';
$string['reminderdays'] = 'Days before the due date to send a reminder';
$string['reminderdays_desc'] = 'Number of calendar days before the due date to remind the student. Enter 0 to send the reminder on the due date.';
$string['resetloanfilters'] = 'Reset filters';
$string['restoreloangroupmissing'] = 'School Library loan {$a} skipped because its group could not be mapped.';
$string['restoreloanstudentmissing'] = 'School Library loan {$a} skipped because its student could not be mapped.';
$string['returndate'] = 'Actual return date';
$string['returndatebeforeissue'] = 'The return date must be on or after the loan date.';
$string['returndatehint'] = 'Leave this field blank to use the current date in the site time zone when you submit the form.';
$string['returnloan'] = 'Return book';
$string['savedstudentunavailable'] = 'This loan is recorded for {$a}, who can no longer be selected in this group. Choose an active student.';
$string['schoollibrary:addinstance'] = 'Add a new school library';
$string['schoollibrary:manageloans'] = 'Manage book loans';
$string['searchloans'] = 'Search by student or book title';
$string['status'] = 'Status';
$string['statusactive'] = 'Active';
$string['statuslost'] = 'Lost';
$string['statusoverdue'] = 'Overdue';
$string['statusreturned'] = 'Returned';
$string['student'] = 'Student';
$string['studentwithid'] = '{$a->name} (user ID {$a->id})';
$string['tasksendloanreminders'] = 'Send book return reminders and overdue notifications';
