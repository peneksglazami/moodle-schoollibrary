<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Russian strings for School Library.
 *
 * @package    mod_schoollibrary
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addloan'] = 'Новая выдача';
$string['allloangroups'] = 'Все группы';
$string['allloanstatuses'] = 'Все статусы';
$string['applyloanfilters'] = 'Применить фильтры';
$string['booktitle'] = 'Название книги';
$string['confirmloanlost'] = 'Отметить книгу как утерянную и закрыть выдачу?';
$string['csvambiguousemail'] = 'Этот email указан у нескольких активных учеников выбранной группы.';
$string['csvambiguousgroup'] = 'В этом курсе несколько групп с таким точным названием.';
$string['csvcomment'] = 'Комментарий';
$string['csvfile'] = 'Файл CSV';
$string['csvfiledescription'] = 'Загрузите файл CSV в UTF-8 с разделителем «точка с запятой». Добавьте заголовки group, student_email, book и issued_on. Столбцы due_on и comment необязательны. Укажите даты в формате ГГГГ-ММ-ДД или ДД.ММ.ГГГГ.';
$string['csvfixerrors'] = 'Исправьте ошибки и загрузите файл снова.';
$string['csvimported'] = 'Количество импортированных выдач — {$a}.';
$string['csvinvalidencoding'] = 'Загрузите текстовый файл в кодировке UTF-8.';
$string['csvinvalidheader'] = 'Проверьте заголовок CSV. Обязательные названия столбцов должны быть указаны, а неизвестные и повторяющиеся названия нужно удалить.';
$string['csvinvalidrecord'] = 'Проверьте количество полей и кавычки в записи CSV, которая начинается на строке {$a}.';
$string['csvmemorylimit'] = 'Серверу не хватает памяти для обработки этого CSV. Импортируйте выдачи несколькими файлами меньшего размера.';
$string['csvmissingemail'] = 'Укажите email ученика.';
$string['csvreaderror'] = 'Не удалось прочитать файл. Выберите файл CSV снова.';
$string['csvrowerror'] = 'Строка {$a->line}, поле {$a->field}. {$a->reason}';
$string['csvsaveerror'] = 'Не удалось сохранить выдачи. Импорт отменён. Попробуйте загрузить файл снова.';
$string['csvunknownemail'] = 'В этом курсе нет зачисленного пользователя с таким email.';
$string['csvunknowngroup'] = 'В этом курсе нет группы с таким точным названием.';
$string['csvwriteerror'] = 'Не удалось сформировать файл CSV. Повторите экспорт.';
$string['defaultduedate'] = 'Срок по умолчанию —';
$string['defaultloandays'] = 'Срок выдачи по умолчанию в днях';
$string['defaultloandays_desc'] = 'На столько календарных дней увеличивается дата выдачи, если плановая дата возврата пуста. Введите целое число от 1 до {$a}.';
$string['duedate'] = 'Плановая дата возврата';
$string['duedatebeforeissue'] = 'Плановая дата возврата должна совпадать с датой выдачи или быть позже.';
$string['editloan'] = 'Редактировать выдачу';
$string['deleteloan'] = 'Удалить выдачу';
$string['confirmdeleteloan'] = 'Удалить выдачу книги «{$a}»?';
$string['enablenotifications'] = 'Включить уведомления школьной библиотеки';
$string['enablenotifications_desc'] = 'Отправлять ученикам уведомления школьной библиотеки.';
$string['eventloancreated'] = 'Создана выдача книги';
$string['eventloanreturned'] = 'Книга возвращена';
$string['exportloans'] = 'Экспортировать выдачи в CSV';
$string['importloans'] = 'Импортировать выдачи из CSV';
$string['invalidduedate'] = 'Укажите корректную плановую дату возврата.';
$string['invalidissuedate'] = 'Укажите корректную дату выдачи.';
$string['invalidloangroup'] = 'Выберите группу текущего курса.';
$string['invalidloansearch'] = 'Введите текст для поиска выдач.';
$string['invalidloanstatusaction'] = 'Выберите допустимое действие с выдачей.';
$string['invalidloanstatusfilter'] = 'Выберите допустимый статус выдачи.';
$string['invalidloanstudent'] = 'Выберите активного ученика из выбранной группы.';
$string['invalidreturndate'] = 'Укажите корректную дату возврата.';
$string['issuedate'] = 'Дата выдачи';
$string['issuedateafterreturn'] = 'Дата выдачи должна совпадать с фактической датой возврата или быть раньше.';
$string['librarianrole'] = 'Библиотекарь';
$string['loanalreadyclosed'] = 'Эта выдача уже закрыта.';
$string['loancomment'] = 'Комментарий (необязательно)';
$string['loancreatedbody'] = 'Вам выдали книгу «{$a}».';
$string['loancreatedsubject'] = 'Книга выдана';
$string['loanlocktimeout'] = 'Эту выдачу сейчас обновляют. Повторите попытку.';
$string['loanmissing'] = 'Выдача отсутствует в этом журнале.';
$string['loanoverduebody'] = 'Срок возврата книги «{$a->booktitle}» истёк {$a->duedate}. Пожалуйста, верните книгу.';
$string['loanoverduesubject'] = 'Просрочен возврат книги';
$string['loanregister'] = 'Журнал выдач';
$string['loanreminderbody'] = 'Пожалуйста, верните книгу «{$a->booktitle}» до конца дня {$a->duedate}.';
$string['loanremindersubject'] = 'Напоминание о возврате книги';
$string['loanreturnedbody'] = 'Вы вернули книгу «{$a}».';
$string['loanreturnedsubject'] = 'Книга возвращена';
$string['manualduedate'] = 'Плановая дата возврата (необязательно)';
$string['markloanlost'] = 'Отметить утерю';
$string['messageprovider:loancreated'] = 'Выдача книг';
$string['messageprovider:loanoverdue'] = 'Просроченные возвраты книг';
$string['messageprovider:loanreminder'] = 'Напоминания о возврате книг';
$string['messageprovider:loanreturned'] = 'Возврат книг';
$string['missingbooktitle'] = 'Укажите название книги.';
$string['modulename'] = 'Школьная библиотека';
$string['modulenameplural'] = 'Школьные библиотеки';
$string['noavailableloanregisters'] = 'В этом курсе нет доступных вам журналов выдач.';
$string['noloangroups'] = 'В этом курсе пока нет групп.';
$string['noloanmatches'] = 'Нет выдач, соответствующих поиску и фильтрам.';
$string['noloans'] = 'В журнале пока нет выдач.';
$string['noloanstudents'] = 'В этой группе нет активных учеников.';
$string['pluginname'] = 'Школьная библиотека';
$string['privacy:export:loans'] = 'Библиотечные выдачи';
$string['privacy:export:role:issuer'] = 'Библиотекарь, оформивший выдачу';
$string['privacy:export:role:receiver'] = 'Библиотекарь, оформивший возврат';
$string['privacy:export:role:student'] = 'Ученик';
$string['privacy:metadata:core_message'] = 'Система сообщений Moodle хранит уведомления о выдаче и возврате, напоминания и уведомления о просрочке.';
$string['privacy:metadata:schoollibrary_loan'] = 'Выдачи и возвраты книг, зарегистрированные в школьной библиотеке.';
$string['privacy:metadata:schoollibrary_loan:booktitle'] = 'Название книги.';
$string['privacy:metadata:schoollibrary_loan:comment'] = 'Комментарий к выдаче.';
$string['privacy:metadata:schoollibrary_loan:duedate'] = 'Плановая дата возврата книги.';
$string['privacy:metadata:schoollibrary_loan:groupid'] = 'Группа курса, выбранная для ученика.';
$string['privacy:metadata:schoollibrary_loan:issuedate'] = 'Дата выдачи книги.';
$string['privacy:metadata:schoollibrary_loan:issuedby'] = 'Идентификатор пользователя, оформившего выдачу.';
$string['privacy:metadata:schoollibrary_loan:overduesent'] = 'Время отправки уведомления о просрочке.';
$string['privacy:metadata:schoollibrary_loan:remindersent'] = 'Время отправки напоминания о плановой дате возврата.';
$string['privacy:metadata:schoollibrary_loan:returndate'] = 'Дата возврата книги.';
$string['privacy:metadata:schoollibrary_loan:returnedby'] = 'Идентификатор пользователя, оформившего возврат.';
$string['privacy:metadata:schoollibrary_loan:schoollibraryid'] = 'Экземпляр школьной библиотеки, в котором зарегистрирована выдача.';
$string['privacy:metadata:schoollibrary_loan:status'] = 'Зарегистрированный статус выдачи.';
$string['privacy:metadata:schoollibrary_loan:studentid'] = 'Идентификатор ученика, получившего книгу.';
$string['reminderdays'] = 'Срок напоминания до плановой даты возврата в днях';
$string['reminderdays_desc'] = 'За столько календарных дней до плановой даты возврата ученик получит напоминание. Укажите 0, чтобы отправлять напоминание в день планового возврата.';
$string['resetloanfilters'] = 'Сбросить фильтры';
$string['restoreloangroupmissing'] = 'Выдача школьной библиотеки {$a} пропущена, потому что не удалось сопоставить группу.';
$string['restoreloanstudentmissing'] = 'Выдача школьной библиотеки {$a} пропущена, потому что не удалось сопоставить ученика.';
$string['returndate'] = 'Фактическая дата возврата';
$string['returndatebeforeissue'] = 'Дата возврата должна совпадать с датой выдачи или быть позже.';
$string['returndatehint'] = 'Если оставить поле пустым, при сохранении будет использована текущая дата в часовом поясе сайта.';
$string['returnloan'] = 'Вернуть книгу';
$string['savedstudentunavailable'] = 'В выдаче указан ученик {$a}. Он больше недоступен для выбора в этой группе. Выберите активного ученика.';
$string['schoollibrary:addinstance'] = 'Добавлять школьную библиотеку';
$string['schoollibrary:manageloans'] = 'Управлять выдачами книг';
$string['searchloans'] = 'Поиск по ученику или названию книги';
$string['status'] = 'Статус';
$string['statusactive'] = 'Активна';
$string['statuslost'] = 'Утеряна';
$string['statusoverdue'] = 'Просрочена';
$string['statusreturned'] = 'Возвращена';
$string['student'] = 'Ученик';
$string['studentwithid'] = '{$a->name} (ID пользователя {$a->id})';
$string['tasksendloanreminders'] = 'Отправить напоминания и уведомления о просрочке возврата книг';
