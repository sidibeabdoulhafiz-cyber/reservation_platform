<?php

namespace App\Enums;

enum UserRole: string
{
    case Client = 'client';
    case Controleur = 'controleur';
    case Conducteur = 'conducteur';
    case Admin = 'admin';
}
