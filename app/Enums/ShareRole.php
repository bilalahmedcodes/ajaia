<?php

namespace App\Enums;

enum ShareRole: string
{
    case Viewer = 'viewer';
    case Editor = 'editor';

    public function canEdit(): bool
    {
        return $this === self::Editor;
    }
}
