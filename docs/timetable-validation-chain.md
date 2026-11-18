<!-- Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable -->

# Reusable timetable validation chain

## Structure

```text
app/Services/Timetable/
  TimetableContext.php
  AbstractTimetableConstraint.php
  Constraints/
    ClassValidation.php
    TutorValidation.php
    VenueValidation.php
    GroupScheduleValidation.php
    LectureLimitValidation.php
    MandatoryBreakValidation.php
    DailyHoursValidation.php

app/Patterns/Chain/Pipelines/GenerateTimetablePipeline.php
```

The context carries one proposed weekly placement: class, venue, termId, day, startMinute and existingPlacements. Its derived group intervals/counts are cached only for that candidate. Construct a new context for another candidate or a changed placement list.

Each concrete validator owns its rule implementation in its own file. The common abstract class owns only linking and traversal. Generation and replacement services call these validators directly; there is no compatibility checker or Issue-method forwarding layer.

## Assemble and execute a chain

```php
use App\Services\Timetable\Constraints\ClassValidation;
use App\Services\Timetable\Constraints\TutorValidation;
use App\Services\Timetable\Constraints\VenueValidation;
use App\Services\Timetable\TimetableContext;

$context = new TimetableContext($class, $venue, $termId, $day, $startMinute, $existingPlacements);

$first = new ClassValidation();
$first->setNext(new TutorValidation())->setNext(new VenueValidation());

$issue = $first->handle($context);

if ($issue !== null) {
    // Reject this candidate and try another; no database writes have happened.
} else {
    // Accept this candidate provisionally into the generator's in-memory schedule.
}
```

Call handle on the FIRST handler. setNext returns the NEXT handler so links can be chained; appending handle to the end of that expression would start at the last handler and skip earlier checks. Build a chain with fresh instances because each component stores its next link.

GenerateTimetablePipeline composes the normal complete chain:

```text
ClassValidation
  -> TutorValidation
  -> VenueValidation
  -> GroupScheduleValidation
  -> LectureLimitValidation
  -> MandatoryBreakValidation
  -> DailyHoursValidation
```

Its validate(context) method starts handle(context) on the first component. A null result means every component accepted. A string is the first rejection reason. No exception is needed for an ordinary rejected candidate during backtracking.

## Run a component alone

```php
$validator = new VenueValidation();

// Only this validator, even if it has a next link.
$issue = $validator->validate($context);

// Venue selection does not need a complete placement context.
$issue = $validator->validateVenue($class, $venue);
```

Other focused calls include ClassValidation::validateClass(), TutorValidation::validateTime(), GroupScheduleValidation::validateOverlap(), LectureLimitValidation::validateCounts(), MandatoryBreakValidation::validateIntervals() and DailyHoursValidation::validateMinutes(). Each reuses the same code called from the full chain.

## Rules and integration

- ClassValidation: correct term and participating levels/groups, one group for tutorials/practicals, positive duration/frequency and a class that fits the uninterrupted teaching limit.
- TutorValidation: assigned tutor, configured teaching day/hours/start grid and full-duration availability. The existing convention of no availability rows meaning unrestricted availability is retained.
- VenueValidation: matching type, enough seats for distinct students and permitted access.
- GroupScheduleValidation: tutor, venue or participating-group overlap against existing placements. End-to-start adjacency is allowed.
- LectureLimitValidation: no more than two lectures per group per day.
- MandatoryBreakValidation: an hour-long gap is required before exceeding four teaching hours; shorter gaps do not reset the block.
- DailyHoursValidation: no more than six teaching hours per group per day; gaps are excluded.

TimetableGenerator::fits() constructs the context and runs GenerateTimetablePipeline. This is used during initial candidate enumeration, recursive backtracking and revalidation of preserved/locked slots. The generator injects ClassValidation, TutorValidation and VenueValidation directly for prefiltering through validateClass(), validateTime() and validateVenue(). ReplacementConflictService also injects the validators directly, retaining its date-specific holiday, closure and actual-session overlap checks.

Passing a candidate is provisional. Backtracking may undo it. Persistence still happens once all meetings have been placed, inside the original transaction. Endpoint contracts, preferences, staffing readiness, search limits and manual locks retain their existing behavior.

This is a weekly-placement context, not a dated replacement context. Date-specific holidays, actual session bookings and venue closures must remain date-aware; sharing their scalar rule helpers does not automatically replace that workflow.

## Class diagram

```mermaid
classDiagram
    class AbstractTimetableConstraint {
        <<abstract>>
        -next AbstractTimetableConstraint
        +setNext(next) AbstractTimetableConstraint
        +handle(context) stringOrNull
        +validate(context) stringOrNull
    }
    AbstractTimetableConstraint --> AbstractTimetableConstraint : next
    AbstractTimetableConstraint <|-- ClassValidation
    AbstractTimetableConstraint <|-- TutorValidation
    AbstractTimetableConstraint <|-- VenueValidation
    AbstractTimetableConstraint <|-- GroupScheduleValidation
    AbstractTimetableConstraint <|-- LectureLimitValidation
    AbstractTimetableConstraint <|-- MandatoryBreakValidation
    AbstractTimetableConstraint <|-- DailyHoursValidation
    GenerateTimetablePipeline o-- AbstractTimetableConstraint : first
    GenerateTimetablePipeline --> TimetableContext : validates
    TimetableGenerator --> GenerateTimetablePipeline
    TimetableContext --> TeachingClass
    TimetableContext --> Venue
```

## Verification

```powershell
php vendor/phpunit/phpunit/phpunit tests/Unit/GenerateTimetablePipelineTest.php tests/Feature/AcademicSetupApiTest.php
```

Tests cover short-circuiting, standalone validation versus linked handling, repeated candidate execution, shared group clashes, lecture/break/hour boundaries, direct dated replacement validation and generation through the actual API with lock preservation and rollback. Tests use in-memory SQLite; no application migrations or data are changed.


## JK dated replacement context and canonical roles

ReplacementTimetablePipeline reuses the weekly components through DatedTimetableContext, plus ReplacementDateValidation, HolidayValidation and VenueClosureValidation. The dated context excludes cancelled/unrelated-date bookings, reads actual session durations and venue overrides, and clips intervals at day boundaries. Candidate listing, submission and approval use the same service path; approval still rechecks current bookings inside its existing calendar lock.

Academic level/group codes use App\Support\AcademicCode throughout JK controllers, setup/generation services and the legacy timetable view. Cohort IDs remain separate from display codes.

JK authentication accepts active database users with canonical UserRole values; admin-only routes use admin, not faculty_admin. Signed JWT role hints do not override the database. The teammate sections of api.php and their middleware/gateways/policies are intentionally unchanged.
