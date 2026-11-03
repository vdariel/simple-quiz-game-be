<?php

namespace App\Enums;

enum PixabayImageType: string
{
    case All = 'all';
    case Photo = 'photo';
    case Illustration = 'illustration';
    case Vector = 'vector';
}
