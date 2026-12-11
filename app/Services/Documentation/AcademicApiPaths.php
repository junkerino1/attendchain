<?php

namespace App\Services\Documentation;

/** OpenAPI contracts shared by Swagger and the portal's academic forms. */
final class AcademicApiPaths
{
    public static function build(): array
    {
        $catalog = '02. Course Staffing & Venues';
        $schedule = '01. Timetable & Scheduling';
        $accounts = '11. User Management & Parent Linking';
        $text = ['type' => 'string'];
        $number = ['type' => 'integer'];
        $date = $text + ['format' => 'date'];
        $time = $text + ['description' => 'YYYY-MM-DD HH:mm:ss'];
        $strings = ['type' => 'array', 'items' => $text];
        $hours = ['type' => 'number', 'minimum' => 0, 'maximum' => 4, 'multipleOf' => 0.5];
        $state = $text + ['enum' => ['draft', 'active', 'archived']];
        $offering = [
            'term' => $text, 'academic_level' => $strings, 'lecture_hours' => $hours,
            'tutorial_hours' => $hours, 'practical_hours' => $hours,
            'lecturer' => $text + ['nullable' => true, 'description' => 'Lecturer staff number. Leave empty for zero lecture hours.'],
            'tutors' => $strings + ['description' => 'Tutor staff numbers for tutorials and practicals.'],
        ];
        $offeringFields = $offering + ['offering_code' => $text];
        $paths = [];
        $add = static function (string $method, string $path, string $title, string $tag, array $fields = [],
            array $required = [], int $status = 200, array $pathFields = []) use (&$paths): void {
            $op = [
                'summary' => $title, 'tags' => [$tag],
                'security' => str_starts_with($path, '/auth/') ? [] : [['BearerAuth' => []]],
                'responses' => [
                    $status => ['description' => $title, 'content' => ['application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/AcademicResponse'],
                    ]]],
                    '403' => ['$ref' => '#/components/responses/Forbidden'],
                    '422' => ['$ref' => '#/components/responses/ValidationError'],
                ],
            ];
            if (str_starts_with($path, '/auth/')) {
                $op['responses'][$status]['content']['application/json']['schema'] = ['allOf' => [
                    ['$ref' => '#/components/schemas/AcademicResponse'],
                    ['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/PortalSession']]],
                ]];
            }
            if ($op['security']) {
                $op['responses']['401'] = ['$ref' => '#/components/responses/Unauthorized'];
            }
            foreach ($pathFields as $name => $schema) {
                $op['parameters'][] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => $schema];
            }
            if ($method === 'get') {
                foreach ($fields as $name => $schema) {
                    $op['parameters'][] = ['name' => $name, 'in' => 'query',
                        'required' => in_array($name, $required, true), 'schema' => $schema];
                }
            } elseif ($fields) {
                $schema = ['type' => 'object', 'properties' => $fields];
                if ($required) {
                    $schema['required'] = $required;
                }
                $op['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => $schema]]];
            }
            $paths['/api'.$path][$method] = $op;
        };

        $add('post', '/auth/google', 'Sign in with Google', $accounts, ['credential' => $text], ['credential']);
        $add('post', '/auth/dev-login', 'Development sign-in', $accounts, ['email' => $text + ['format' => 'email']], ['email']);
        $add('get', '/faculty', 'List faculties', $catalog);
        $add('get', '/programme', 'List programmes', $catalog, ['faculty' => $text]);
        $add('post', '/programme', 'Create programme', $catalog,
            ['code' => $text, 'name' => $text, 'faculty_code' => $text], ['code', 'name', 'faculty_code'], 201);
        $add('post', '/programme/{programmeCode}/academic-level', 'Create academic level', $catalog,
            ['year' => $number, 'semester' => $number, 'term' => $text, 'intake_code' => $text,
                'group_count' => $number, 'course_codes' => $strings],
            ['year', 'semester', 'term', 'intake_code', 'group_count'], 201, ['programmeCode' => $text]);
        $add('get', '/academic-groups', 'List academic groups', $catalog,
            ['term' => $text, 'faculty' => $text, 'academic_group' => $text]);
        $add('post', '/academic-groups/students', 'Enrol students in a group', $catalog,
            ['academic_group_id' => $number, 'student_numbers' => $strings], ['academic_group_id', 'student_numbers']);
        $add('post', '/student/academic-group', 'Find student group', $catalog,
            ['role' => $text + ['enum' => ['student']], 'id_number' => $text, 'term' => $text], ['role', 'id_number']);
        $add('get', '/tutor', 'List tutors', $catalog);
        $add('get', '/tutor/{faculty_code}', 'List tutors by faculty', $catalog, [], [], 200, ['faculty_code' => $text]);
        $add('post', '/tutor', 'Register tutor', $catalog,
            ['staff_number' => $text, 'faculty_code' => $text, 'user_id' => $number,
                'name' => $text + ['description' => 'Required when no existing user ID is supplied.']],
            ['staff_number', 'faculty_code'], 201);
        $add('get', '/course', 'List courses', $catalog, ['faculty' => $text, 'term' => $text]);
        $add('post', '/course', 'Create course', $catalog, [
            'code' => $text, 'name' => $text, 'faculty_code' => $text,
            'offering' => ['type' => 'object', 'properties' => $offeringFields, 'required' => array_keys($offering)],
        ], ['code', 'name', 'faculty_code', 'offering'], 201);
        $add('post', '/course/offering', 'Create course offering', $catalog, ['code' => $text] + $offeringFields,
            ['code', ...array_keys($offering)], 201);
        $add('get', '/course/tutor', 'View course staffing', $catalog, ['code' => $text, 'term' => $text], ['code', 'term']);
        $add('get', '/course/eligibility', 'List eligible tutors by course', $catalog, ['course' => $text]);
        foreach (['/tutor/eligibility', '/teacher/eligibility'] as $path) {
            $add('get', $path, 'View tutor eligibility', $catalog, ['tutor' => $text]);
            $add('post', $path, 'Update tutor eligibility', $catalog,
                ['tutor_number' => $text, 'eligible_courses' => $strings], ['tutor_number', 'eligible_courses']);
        }

        $add('get', '/timetables', 'Browse timetables', $schedule,
            ['term' => $text + ['description' => 'Required with tutor or week.'], 'academic_group' => $text,
                'tutor' => $text, 'state' => $state, 'week' => $number + ['minimum' => 1, 'maximum' => 14]]);
        $add('get', '/timetables/staffing', 'Review timetable staffing', $schedule, ['term' => $text]);
        $add('post', '/timetable-slots/lock', 'Lock timetable slot', $schedule, ['slot_id' => $number], ['slot_id']);
        $add('post', '/timetables/status', 'Change timetable state', $schedule,
            ['timetable_id' => $number, 'state' => $state], ['timetable_id', 'state']);
        $add('post', '/holidays', 'Declare holiday dates', $schedule,
            ['term' => $text, 'dates' => ['type' => 'array', 'items' => $date], 'reason' => $text], ['term', 'dates', 'reason']);
        $add('get', '/class/replacement', 'Find classes requiring replacement', $schedule,
            ['term' => $text, 'tutor' => $text, 'page' => $number]);
        $add('get', '/class/replacement/{session}/candidates', 'Find replacement slots', $schedule,
            ['from' => $date, 'to' => $date], ['from', 'to'], 200, ['session' => $number]);
        $add('get', '/class/replacement/request', 'List class change requests', $schedule,
            ['status' => $text + ['enum' => ['pending', 'approved', 'rejected']],
                'type' => $text + ['enum' => ['cancellation', 'replacement']], 'tutor' => $text, 'page' => $number]);
        $add('post', '/class/replacement/request', 'Request replacement session', $schedule,
            ['class_session_id' => $number, 'starts_at' => $time, 'venue_code' => $text, 'reason' => $text],
            ['class_session_id', 'starts_at', 'venue_code', 'reason'], 201);
        $add('post', '/class/cancellation', 'Request class cancellation', $schedule,
            ['class_session_id' => $number, 'reason' => $text], ['class_session_id', 'reason'], 201);
        $add('post', '/class/replacement/decision', 'Review class change request', $schedule,
            ['id' => $number, 'decision' => $text + ['enum' => ['approved', 'rejected']],
                'reason' => $text + ['description' => 'Required for rejection.']], ['id', 'decision']);

        return $paths;
    }
}
