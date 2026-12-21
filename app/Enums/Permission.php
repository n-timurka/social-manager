<?php

namespace App\Enums;

enum Permission: string
{
    case ViewUsers = 'view-users';
    case EditContent = 'edit-content';
}
