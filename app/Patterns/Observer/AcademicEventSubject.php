<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Concrete Subject implementing GoF Observer Pattern for academic notification dispatch.
 */

namespace App\Patterns\Observer;

use App\Patterns\Observer\Contracts\AcademicEventObserverInterface;
use App\Patterns\Observer\Contracts\AcademicEventSubjectInterface;
use App\Patterns\Observer\Events\AcademicEvent;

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
