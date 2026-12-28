<?php

namespace App\Enums;

/**
 * What an employee picker is for: the `purpose` of GET /users/options.
 */
enum UserPickerPurpose: string
{
    case AssignCount = 'assign_count';
    case FlagSubject = 'flag_subject';
    case InvestigationSubject = 'investigation_subject';
    case Delegate = 'delegate';
    case Manager = 'manager';
    case DepartmentMember = 'department_member';
    case RepFilter = 'rep_filter';
}
