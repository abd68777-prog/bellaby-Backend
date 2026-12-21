<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PhotoStatus: string
{
    use HasOptions;

    case None = 'NONE';
    case Pending = 'PENDING';
    case Uploaded = 'UPLOADED';

    public function label(): string
    {
        return match ($this) {
            self::None => 'بلا صورة',
            self::Pending => 'معلّقة',
            self::Uploaded => 'مرفوعة',
        };
    }
}
