<?php declare(strict_types=1);

namespace Yireo\ThemeOverrideChecker\Test\Unit\Differ;

use PHPUnit\Framework\TestCase;
use SebastianBergmann\Diff\Differ;
use Yireo\ThemeOverrideChecker\Differ\DifferGenerator;

class DifferGeneratorTest extends TestCase
{
    public function testCreateWithoutOptions(): void
    {
        $differ = (new DifferGenerator())->create();

        $this->assertInstanceOf(Differ::class, $differ);
        $this->assertStringContainsString("-b\n+c\n", $differ->diff("a\nb\n", "a\nc\n"));
    }

    public function testCreateUsesNoContextLinesByDefault(): void
    {
        $diff = (new DifferGenerator())->create(['fromFile' => 'old.phtml', 'toFile' => 'new.phtml'])
            ->diff("a\nb\nc\n", "a\nx\nc\n");

        $this->assertSame("--- old.phtml\n+++ new.phtml\n@@ -2 +2 @@\n-b\n+x\n", $diff);
    }

    public function testCreateWithCustomContextLines(): void
    {
        $diff = (new DifferGenerator())->create(['fromFile' => 'old', 'toFile' => 'new', 'contextLines' => 1])
            ->diff("a\nb\nc\n", "a\nx\nc\n");

        $this->assertStringContainsString(" a\n-b\n+x\n c\n", $diff);
    }

    public function testCreateReturnsEmptyDiffForEqualTexts(): void
    {
        $this->assertSame('', (new DifferGenerator())->create()->diff("a\n", "a\n"));
    }
}
