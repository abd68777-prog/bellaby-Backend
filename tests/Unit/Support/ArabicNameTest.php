<?php

namespace Tests\Unit\Support;

use App\Support\ArabicName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ArabicNameTest extends TestCase
{
    public function test_spellings_of_one_name_normalize_alike(): void
    {
        $this->assertSame('صيدليه الامل', ArabicName::normalize('  صَيْدَلِيَّة   الأمــل '));
        $this->assertSame('مصطفي ابراهيم اسيا', ArabicName::normalize('مصطفى إبراهيم آسيا'));
        $this->assertSame('al shifa', ArabicName::normalize('Al  SHIFA'));
    }

    /**
     * @return list<array{string, string, bool}>
     */
    public static function pairs(): array
    {
        return [
            ['صيدلية الشفاء', 'الشفاء', true],
            ['صيدلية الشفاء', 'صيدليه الشفا', true],
            ['الصيدلية المركزية', 'المركزية', true],
            // Sharing only the word "pharmacy" makes no two alike.
            ['صيدلية النور', 'صيدلية الأمل', false],
            ['صيدلية الشفاء', 'صيدلية الرحمة', false],
        ];
    }

    #[DataProvider('pairs')]
    public function test_similarity_tells_the_same_pharmacy_from_another(string $first, string $second, bool $alike): void
    {
        $similarity = ArabicName::similarity($first, $second);

        $this->assertSame($alike, $similarity >= 0.6, "similarity is {$similarity}");
    }
}
