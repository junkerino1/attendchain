<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Student = 'student';
    case Tutor = 'tutor';
    case Parent = 'parent';
}
