<?php

namespace App\Enums;

/**
 * The pages of the public website whose content IT writes.
 */
enum SitePageSlug: string
{
    case Home = 'home';
    case About = 'about';
}
