<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 5 - Parent Portal & Notification Management
 * Description: Observer Pattern observer interface notified whenever an academic alert event occurs.
 */

namespace App\Patterns\Observer\Contracts;

use App\Patterns\Observer\Events\AcademicEvent;

interface AcademicEventObserverInterface
{
    public function update(AcademicEvent $event): void;
}
