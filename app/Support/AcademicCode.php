<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Support;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;

/** One formatter for display codes; database IDs still identify individual cohorts/groups. */
final class AcademicCode
{
    public static function level(string $programmeCode, int $year, int $semester): string
    {
        return $programmeCode.$year.'S'.$semester;
    }

    public static function group(string $programmeCode, int $year, int $semester, int $number): string
    {
        return self::level($programmeCode, $year, $semester).'G'.$number;
    }

    public static function forLevel(AcademicLevel $level): string
    {
        return self::level($level->programme->code, $level->year_number, $level->semester_number);
    }

    /** Use an already-loaded level when rendering many groups to avoid extra relation queries. */
    public static function groupForLevel(AcademicLevel $level, int $number): string
    {
        return self::forLevel($level).'G'.$number;
    }

    public static function forGroup(AcademicGroup $group): string
    {
        return self::groupForLevel($group->academicLevel, $group->group_number);
    }
}
