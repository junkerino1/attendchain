<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Observer Pattern subject interface managing observer attachment, detachment, and notification.
 */

namespace App\Patterns\Observer\Contracts;

use App\Patterns\Observer\Events\AcademicEvent;

interface AcademicEventSubjectInterface
{
    public function attach(AcademicEventObserverInterface $observer): void;

    public function detach(AcademicEventObserverInterface $observer): void;

    public function notify(AcademicEvent $event): void;
}
