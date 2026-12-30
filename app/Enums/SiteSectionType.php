<?php

namespace App\Enums;

/**
 * What a section of a website page looks like. `Products` shows the page's
 * featured items.
 */
enum SiteSectionType: string
{
    case Hero = 'hero';
    case Text = 'text';
    case ImageText = 'image_text';
    case Products = 'products';
    case Cta = 'cta';
    case Stats = 'stats';
}
