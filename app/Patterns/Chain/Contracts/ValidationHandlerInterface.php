<?php

/**
 * Author: Chen Zhi Yi (2509817)
 * Module: Module 3 - Leave Application & Quota Management (Chain of Responsibility Pattern)
 * Description: Contract for chainable validation handlers evaluating leave applications and
 *              tutor class-replacement requests across academic, quota, and timetable rules.
 */

namespace App\Patterns\Chain\Contracts;

interface ValidationHandlerInterface
{
    public function setNext(ValidationHandlerInterface $handler): ValidationHandlerInterface;

    public function handle(object $context): void;
}
