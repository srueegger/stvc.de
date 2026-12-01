<?php

namespace App\Enums;

enum ArticleType: string
{
    case News = 'news';
    case Focus = 'focus';
    case Review = 'review';
    case Special = 'special';
}
