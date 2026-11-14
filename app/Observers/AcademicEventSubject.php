<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Concrete Subject implementing GoF Observer Pattern for academic notification dispatch.
 */

namespace App\Observers;

use App\Contracts\Notifications\AcademicEventObserverInterface;
use App\Contracts\Notifications\AcademicEventSubjectInterface;
use App\Events\AcademicEvent;

class AcademicEventSubject implements AcademicEventSubjectInterface
{
    /**
     * @var array<int, AcademicEventObserverInterface>
     */
    private array $observers = [];

    public function attach(AcademicEventObserverInterface $observer): void
    {
        $this->observers[spl_object_id($observer)] = $observer;
    }

    public function detach(AcademicEventObserverInterface $observer): void
    {
        unset($this->observers[spl_object_id($observer)]);
    }

    public function notify(AcademicEvent $event): void
    {
        foreach ($this->observers as $observer) {
            $observer->update($event);
        }
    }
}
