<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Tests\Unit\Resource;

use DavidKohr\AiImageTransparency\Resource\ExtractedZeroValues;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExtractedZeroValuesTest extends TestCase
{
    #[Test]
    public function valuesAreReturnedOnceAndPerFile(): void
    {
        $subject = new ExtractedZeroValues();
        $subject->remember(1, ['ai_status' => 0]);
        $subject->remember(2, ['ai_tool' => '']);

        self::assertSame(['ai_status' => 0], $subject->take(1));
        self::assertSame([], $subject->take(1));
        self::assertSame(['ai_tool' => ''], $subject->take(2));
    }

    #[Test]
    public function emptyValuesForgetEarlierOnes(): void
    {
        $subject = new ExtractedZeroValues();
        $subject->remember(1, ['ai_status' => 0]);
        $subject->remember(1, []);

        self::assertSame([], $subject->take(1));
    }
}
