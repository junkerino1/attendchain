<?php

/** Author: Ooi Jun Kang (2509855) | Module: JK - Course and Timetable */

namespace App\Services\Timetable;

/** Common contract and traversal for reusable timetable validation components. */
abstract class AbstractTimetableConstraint
{
    private ?self $next = null;

    /** Return the next handler to support A->setNext(B)->setNext(C). */
    public function setNext(self $next): self
    {
        $this->next = $next;
        return $next;
    }

    /** Stop at the first issue; otherwise forward the unchanged context. */
    final public function handle(TimetableContext $context): ?string
    {
        $issue = $this->validate($context);
        if ($issue !== null) {
            return $issue;
        }
        return $this->next?->handle($context);
    }

    /** Run only this component. Null means success; a string explains rejection. */
    abstract public function validate(TimetableContext $context): ?string;
}
